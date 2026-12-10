<?php
// +----------------------------------------------------------------------
// | 提交过程证据：个人水印、粘贴/击键统计、可疑度计算
// +----------------------------------------------------------------------

namespace app\service;

use think\facade\Db;

class OjForensics
{
    // 结构版本：递增后会在下次请求时自动补列
    const SCHEMA_VERSION = 1;

    // 水印盐值：更换后所有学生水印令牌失效（旧提交仅保留历史标记）
    const SALT = 'classroom-oj-wm-v1';

    // 粘贴占比阈值
    const PASTE_RATIO = 0.6;
    const PASTE_MIN_CHARS = 30;

    // 编辑时长过短阈值（秒）
    const QUICK_SECONDS = 60;

    /**
     * 懒加载补列，用 marker 文件避免每次请求重复查询表结构
     */
    public static function ensureSchema()
    {
        $dir = runtime_path() . 'oj';
        $marker = $dir . DIRECTORY_SEPARATOR . 'forensics_v' . self::SCHEMA_VERSION . '.ready';
        if (is_file($marker)) {
            return;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $lock = @fopen($dir . DIRECTORY_SEPARATOR . 'forensics.lock', 'c');
        if ($lock) {
            @flock($lock, LOCK_EX);
        }
        try {
            if (!is_file($marker)) {
                self::migrate();
                // 仅在确认列已存在后落 marker，避免迁移异常时永久跳过
                if (self::schemaReady()) {
                    @touch($marker);
                }
            }
        } finally {
            if ($lock) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
        }
    }

    protected static function migrate()
    {
        $connection = config('database.default', 'sqlite');
        $prefix = config('database.connections.' . $connection . '.prefix', 'cs_');
        $problemTable = $prefix . 'oj_problems';
        $subTable = $prefix . 'oj_submissions';

        $problemColumns = [
            'watermark' => 'INTEGER NOT NULL DEFAULT 1',
        ];
        $subColumns = [
            'paste_count'   => 'INTEGER NOT NULL DEFAULT 0',
            'pasted_chars'  => 'INTEGER NOT NULL DEFAULT 0',
            'typed_chars'   => 'INTEGER NOT NULL DEFAULT 0',
            'edit_span'     => 'INTEGER NOT NULL DEFAULT 0',
            'edit_active'   => 'INTEGER NOT NULL DEFAULT 0',
            'watermark_ok'  => 'INTEGER NOT NULL DEFAULT 1',
            'ua'            => "TEXT DEFAULT ''",
            'session_token' => "TEXT DEFAULT ''",
        ];

        if ($connection === 'sqlite') {
            self::addSqliteColumns($problemTable, $problemColumns);
            self::addSqliteColumns($subTable, $subColumns);
            return;
        }

        foreach ([$problemTable => $problemColumns, $subTable => $subColumns] as $table => $columns) {
            $existing = [];
            foreach (Db::query('SHOW COLUMNS FROM `' . $table . '`') as $row) {
                $existing[] = $row['Field'];
            }
            foreach ($columns as $name => $def) {
                if (in_array($name, $existing, true)) {
                    continue;
                }
                $type = strpos($def, 'TEXT') === 0 ? 'VARCHAR(255) NULL' : $def;
                Db::execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $name . '` ' . $type);
            }
        }
    }

    /**
     * 校验本次迁移需要的字段是否都已存在
     */
    protected static function schemaReady()
    {
        try {
            $connection = config('database.default', 'sqlite');
            $prefix = config('database.connections.' . $connection . '.prefix', 'cs_');
            $subTable = $prefix . 'oj_submissions';
            $problemTable = $prefix . 'oj_problems';
            if ($connection === 'sqlite') {
                $subCols = array_column(Db::query('PRAGMA table_info(`' . $subTable . '`)'), 'name');
                $proCols = array_column(Db::query('PRAGMA table_info(`' . $problemTable . '`)'), 'name');
            } else {
                $subCols = array_column(Db::query('SHOW COLUMNS FROM `' . $subTable . '`'), 'Field');
                $proCols = array_column(Db::query('SHOW COLUMNS FROM `' . $problemTable . '`'), 'Field');
            }
            foreach (['paste_count', 'pasted_chars', 'typed_chars', 'edit_span', 'edit_active', 'watermark_ok', 'ua', 'session_token'] as $col) {
                if (!in_array($col, $subCols, true)) {
                    return false;
                }
            }
            return in_array('watermark', $proCols, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected static function addSqliteColumns($table, array $columns)    {
        $existing = [];
        foreach (Db::query('PRAGMA table_info(`' . $table . '`)') as $row) {
            $existing[] = $row['name'];
        }
        foreach ($columns as $name => $def) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            try {
                Db::execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $name . '` ' . $def);
            } catch (\Throwable $e) {
                // 并发补列时另一请求已添加，忽略
            }
        }
    }

    /**
     * 学生+题目的水印令牌（不含学号明文）
     */
    public static function token($studentId, $problemId)
    {
        return substr(sha1('oj-wm|' . intval($studentId) . '|' . intval($problemId) . '|' . self::SALT), 0, 8);
    }

    /**
     * 渲染模板时插入的水印注释
     */
    public static function watermarkComment($studentId, $problemId)
    {
        if (intval($studentId) <= 0) {
            return '';
        }
        return '// [W:' . self::token($studentId, $problemId) . ']';
    }

    /**
     * 提交代码是否保留个人水印
     */
    public static function hasWatermark($code, $studentId, $problemId)
    {
        if (intval($studentId) <= 0) {
            return true;
        }
        return strpos((string) $code, '[W:' . self::token($studentId, $problemId) . ']') !== false;
    }

    /**
     * 粘贴字符占全部输入字符的比例
     */
    public static function pasteRatio(array $sub)
    {
        $pasted = intval($sub['pasted_chars'] ?? 0);
        $typed = intval($sub['typed_chars'] ?? 0);
        $total = $pasted + $typed;
        if ($total <= 0) {
            return 0.0;
        }
        return $pasted / $total;
    }

    /**
     * 计算单条提交的可疑度：命中项越多越可疑
     *
     * @return array{level:int,items:array<int,array{key:string,label:string}>}
     */
    public static function evaluate(array $sub, $ipShared = false)
    {
        $items = [];

        $pasted = intval($sub['pasted_chars'] ?? 0);
        $ratio = self::pasteRatio($sub);
        if ($pasted >= self::PASTE_MIN_CHARS && $ratio >= self::PASTE_RATIO) {
            $items[] = ['key' => 'paste', 'label' => '粘贴占比 ' . round($ratio * 100) . '%'];
        }

        $span = intval($sub['edit_span'] ?? 0);
        if ($span > 0 && $span < self::QUICK_SECONDS) {
            $items[] = ['key' => 'quick', 'label' => '编辑仅 ' . $span . ' 秒'];
        }

        if (array_key_exists('watermark_ok', $sub) && intval($sub['watermark_ok']) === 0) {
            $items[] = ['key' => 'watermark', 'label' => '缺少个人水印'];
        }

        if ($ipShared) {
            $items[] = ['key' => 'ip', 'label' => '同 IP 多账号'];
        }

        return ['level' => count($items), 'items' => $items];
    }

    /**
     * 找出被多个学生共用的 IP
     *
     * @return array<string,int> ip => 学生数
     */
    public static function ipShareMap(array $ips)
    {
        $ips = array_values(array_unique(array_filter(array_map('strval', $ips))));
        if (!$ips) {
            return [];
        }
        $rows = Db::name('oj_submissions')
            ->where('is_test', 0)
            ->whereIn('ip', $ips)
            ->field('ip, COUNT(DISTINCT student_id) AS students')
            ->group('ip')
            ->select();
        $map = [];
        foreach ($rows as $row) {
            $count = intval($row['students']);
            if ($count >= 2) {
                $map[(string) $row['ip']] = $count;
            }
        }
        return $map;
    }
}

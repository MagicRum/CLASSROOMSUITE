<?php
// +----------------------------------------------------------------------
// | 公共函数库
// +----------------------------------------------------------------------

if (!function_exists('session_clear')) {
    function session_clear()
    {
        \think\facade\Session::clear();
    }
}

if (!function_exists('system_setting_file')) {
    function system_setting_file()
    {
        return runtime_path() . 'system-setting.json';
    }
}

/**
 * 门户系统名称（管理后台可改），默认「软件工程教研室」
 */
if (!function_exists('system_name')) {
    function system_name()
    {
        static $name = null;
        if ($name !== null) {
            return $name;
        }
        $name = '软件工程教研室';
        $file = system_setting_file();
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!empty($data['system_name'])) {
                $name = (string) $data['system_name'];
            }
        }
        return $name;
    }
}

if (!function_exists('system_name_save')) {
    function system_name_save($name)
    {
        return file_put_contents(
            system_setting_file(),
            json_encode(['system_name' => $name], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        ) !== false;
    }
}

if (!function_exists('ai_setting_file')) {
    function ai_setting_file()
    {
        return runtime_path() . 'ai-setting.json';
    }
}

/**
 * AI 配置：后台保存的值优先，否则回退 config/ai.php（.env）
 */
if (!function_exists('ai_config')) {
    function ai_config()
    {
        static $conf = null;
        if ($conf !== null) {
            return $conf;
        }
        $conf = [
            'enabled'  => (bool) config('ai.enabled'),
            'base_url' => (string) config('ai.base_url'),
            'api_key'  => (string) config('ai.api_key'),
            'model'    => (string) config('ai.model'),
            'timeout'  => (int) config('ai.timeout', 20),
        ];
        $file = ai_setting_file();
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data)) {
                foreach (['enabled', 'base_url', 'api_key', 'model', 'timeout'] as $k) {
                    if (array_key_exists($k, $data)) {
                        $conf[$k] = $k === 'enabled' ? (bool) $data[$k] : $data[$k];
                    }
                }
            }
        }
        $conf['timeout'] = max(3, min(120, (int) $conf['timeout']));
        return $conf;
    }
}

if (!function_exists('ai_config_save')) {
    function ai_config_save(array $conf)
    {
        return file_put_contents(
            ai_setting_file(),
            json_encode($conf, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        ) !== false;
    }
}

/**
 * 门户完整标题：系统名称 + 管理系统
 */
if (!function_exists('system_title')) {
    function system_title()
    {
        return system_name() . '管理系统';
    }
}

/**
 * 教学改革过程留痕：JSON 存储（AI 声明、章节演讲、代码审查、口试、多元评价）
 */
if (!function_exists('reform_store_file')) {
    function reform_store_file($key)
    {
        $dir = runtime_path() . 'reform' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir . preg_replace('/[^a-z0-9_]/i', '', (string) $key) . '.json';
    }
}

if (!function_exists('reform_store_read')) {
    function reform_store_read($key, array $default = [])
    {
        $file = reform_store_file($key);
        if (!is_file($file)) {
            return $default;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : $default;
    }
}

if (!function_exists('reform_store_write')) {
    function reform_store_write($key, array $data)
    {
        return file_put_contents(
            reform_store_file($key),
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        ) !== false;
    }
}

/**
 * 取指定表中最小的空闲 ID，删除后空出的编号会被优先复用
 */
if (!function_exists('next_free_id')) {
    function next_free_id(string $table): int
    {
        $ids = \think\facade\Db::name($table)->order('id', 'asc')->column('id');
        $expect = 1;
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > $expect) break;
            if ($id === $expect) $expect = $id + 1;
        }
        return $expect;
    }
}

<?php
// +----------------------------------------------------------------------
// | AI 学情分析系统（数据链核心）
// | 学习数据采集 -> 三层画像 -> 诊断/干预/复测 -> 分层推送
// +----------------------------------------------------------------------

namespace app\controller\admin;

use think\facade\Db;
use app\service\AiService;

class Study extends Base
{
    private $dims = ['测试理论理解', '用例设计', '自动化工具', '缺陷分析定位', '测试文档规范'];

    // ---------- 页面 ----------
    public function index()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/study/index', array_merge($scope, ['classId' => 0]));
        }
        $students = Db::name('students')->where('class_id', $classId)->order('student_no')->select()->toArray();
        $nos = array_column($students, 'student_no');

        $kpAgg = [];
        if ($nos) {
            $rows = Db::query('SELECT k.student_no, AVG(k.score) AS avg_kp, MIN(k.score) AS min_kp
                FROM cs_kp_score k WHERE k.student_no IN (' . $this->placeholders($nos) . ')
                GROUP BY k.student_no', $nos);
            foreach ($rows as $r) {
                $kpAgg[$r['student_no']] = $r;
            }
        }
        $weekAgg = [];
        if ($nos) {
            $rows = Db::query('SELECT student_no, AVG(study_min) AS avg_min, AVG(preview) AS preview,
                AVG(classroom) AS classroom, AVG(homework) AS homework, AVG(chapter) AS chapter,
                AVG(experiment) AS experiment FROM cs_study_weekly
                WHERE student_no IN (' . $this->placeholders($nos) . ') GROUP BY student_no', $nos);
            foreach ($rows as $r) {
                $weekAgg[$r['student_no']] = $r;
            }
        }

        $list = [];
        $sum = 0;
        $risk = 0;
        foreach ($students as $s) {
            $a = $kpAgg[$s['student_no']] ?? ['avg_kp' => 0, 'min_kp' => 0];
            $w = $weekAgg[$s['student_no']] ?? ['avg_min' => 0];
            $avg = round((float)$a['avg_kp'], 1);
            $sum += $avg;
            $level = $avg < 60 ? '高风险' : ($avg < 75 ? '需关注' : '正常');
            if ($avg < 60) {
                $risk++;
            }
            $list[] = [
                'student_no' => $s['student_no'],
                'name' => $s['name'],
                'avg' => $avg,
                'min' => round((float)$a['min_kp'], 1),
                'minutes' => round((float)$w['avg_min'], 0),
                'level' => $level,
            ];
        }
        $classAvg = count($list) ? round($sum / count($list), 1) : 0;

        // 班级知识点掌握度
        $kpAvg = Db::query('SELECT k.id, k.name, k.module, ROUND(AVG(s.score), 1) AS avg
            FROM cs_kp_score s JOIN cs_students st ON st.student_no = s.student_no
            JOIN cs_reform_kp k ON k.id = s.kp_id
            WHERE st.class_id = ? GROUP BY k.id ORDER BY k.id', [$classId]);
        $weakKps = array_values(array_filter($kpAvg, function ($k) {
            return (float)$k['avg'] < 65;
        }));

        $actions = Db::query('SELECT a.*, k.name AS kp_name FROM cs_study_action a
            LEFT JOIN cs_reform_kp k ON k.id = a.kp_id WHERE a.class_id = ? ORDER BY a.week, a.id', [$classId]);
        $pushStats = Db::query('SELECT status, COUNT(*) AS n FROM cs_study_push WHERE class_id = ? GROUP BY status', [$classId]);
        $pushes = Db::query('SELECT p.*, s.name AS student_name FROM cs_study_push p
            LEFT JOIN cs_students s ON s.student_no = p.student_no
            WHERE p.class_id = ? ORDER BY p.id DESC LIMIT 12', [$classId]);

        return view('admin/study/index', array_merge($scope, [
            'className' => $scope['className'],
            'students' => $list, 'classAvg' => $classAvg, 'risk' => $risk,
            'kpAvg' => $kpAvg, 'weakKps' => $weakKps, 'actions' => $actions,
            'pushStats' => $pushStats, 'pushes' => $pushes,
            'aiEnabled' => AiService::enabled(), 'kps' => Db::name('reform_kp')->order('id')->select()->toArray(),
        ]));
    }

    public function collect()
    {
        $scope = $this->classScope();
        $students = Db::query('SELECT s.student_no, s.name, s.class_id, c.class_name FROM cs_students s
            LEFT JOIN cs_classes c ON c.id = s.class_id WHERE s.class_id = ? ORDER BY s.student_no', [$scope['classId']]);
        $recent = Db::query('SELECT w.*, s.name FROM cs_study_weekly w
            LEFT JOIN cs_students s ON s.student_no = w.student_no
            WHERE w.class_id = ? ORDER BY w.update_time DESC, w.id DESC LIMIT 15', [$scope['classId']]);
        return view('admin/study/collect', array_merge($scope, [
            'students' => $students, 'recent' => $recent,
            'apiToken' => (string)config('ai.api_token'),
        ]));
    }

    public function profile()
    {
        $no = trim((string)input('get.student_no', ''));
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return redirect('/admin/study');
        }
        $m = $this->studentMetrics($no);
        return view('admin/study/profile', [
            'student' => $student,
            'className' => $this->className((int)$student['class_id']),
            'm' => $m,
            'radar' => $this->radar($m['radar']),
            'advice' => AiService::localStudyAdvice($m['advice']),
            'aiEnabled' => AiService::enabled(),
            'pushes' => Db::name('study_push')->where('student_no', $no)->order('id', 'desc')->select()->toArray(),
        ]);
    }

    // ---------- 数据采集 ----------
    public function saveWeekly()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $no = trim((string)input('post.student_no', ''));
        $week = (int)input('post.week', 0);
        if ($no === '' || $week < 1 || $week > 20) {
            return $this->error('学生与周次不能为空（周次 1-20）');
        }
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return $this->error('学生不存在');
        }
        $data = [
            'student_no' => $no,
            'class_id' => (int)$student['class_id'],
            'week' => $week,
            'study_min' => max(0, (float)input('post.study_min', 0)),
            'preview' => $this->pct(input('post.preview', 0)),
            'classroom' => $this->pct(input('post.classroom', 0)),
            'homework' => $this->pct(input('post.homework', 0)),
            'chapter' => $this->pct(input('post.chapter', 0)),
            'experiment' => $this->pct(input('post.experiment', 0)),
            'source' => 'manual',
            'update_time' => date('Y-m-d H:i:s'),
        ];
        $exists = Db::name('study_weekly')->where('student_no', $no)->where('week', $week)->find();
        if ($exists) {
            Db::name('study_weekly')->where('id', $exists['id'])->update($data);
        } else {
            Db::name('study_weekly')->insert($data);
        }
        return $this->success('已保存第 ' . $week . ' 周数据');
    }

    public function import()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $file = request()->file('file');
        if (!$file) {
            return $this->error('请选择 CSV 文件');
        }
        $path = $file->getPathname();
        $fh = fopen($path, 'r');
        if (!$fh) {
            return $this->error('文件读取失败');
        }
        $header = fgetcsv($fh);
        if ($header) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        }
        $map = array_flip(array_map('trim', $header ?: []));
        $required = ['student_no', 'week'];
        foreach ($required as $col) {
            if (!isset($map[$col])) {
                fclose($fh);
                return $this->error('缺少必需列：' . $col);
            }
        }
        $ok = 0;
        $fail = 0;
        $students = [];
        foreach (Db::name('students')->field('student_no,class_id')->select() as $s) {
            $students[$s['student_no']] = $s['class_id'];
        }
        Db::startTrans();
        try {
            while (($row = fgetcsv($fh)) !== false) {
                if (count($row) === 0 || trim((string)$row[0]) === '') {
                    continue;
                }
                $no = trim((string)$row[$map['student_no']]);
                $week = (int)$row[$map['week']];
                if (!isset($students[$no]) || $week < 1) {
                    $fail++;
                    continue;
                }
                $get = function ($name) use ($row, $map) {
                    return isset($map[$name], $row[$map[$name]]) ? (float)$row[$map[$name]] : 0;
                };
                $data = [
                    'student_no' => $no, 'class_id' => $students[$no], 'week' => $week,
                    'study_min' => max(0, $get('study_min')),
                    'preview' => $this->pct($get('preview')),
                    'classroom' => $this->pct($get('classroom')),
                    'homework' => $this->pct($get('homework')),
                    'chapter' => $this->pct($get('chapter')),
                    'experiment' => $this->pct($get('experiment')),
                    'source' => 'import', 'update_time' => date('Y-m-d H:i:s'),
                ];
                $exists = Db::name('study_weekly')->where('student_no', $no)->where('week', $week)->find();
                if ($exists) {
                    Db::name('study_weekly')->where('id', $exists['id'])->update($data);
                } else {
                    Db::name('study_weekly')->insert($data);
                }
                $ok++;
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            fclose($fh);
            return $this->error('导入失败：' . $e->getMessage());
        }
        fclose($fh);
        return $this->success('导入完成：成功 ' . $ok . ' 条，跳过 ' . $fail . ' 条');
    }

    public function template()
    {
        $csv = "student_no,week,study_min,preview,classroom,homework,chapter,experiment\n"
            . "2023001,1,90,72,80,75,70,78\n2023001,2,105,78,82,80,76,81\n";
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="study_weekly_template.csv"',
        ]);
    }

    /**
     * 数据推送接口（供云平台/外部系统调用）
     * POST /api/study/event   Header: X-Api-Token
     */
    public function api()
    {
        $token = (string)request()->header('x-api-token', '');
        if ($token === '' || $token !== (string)config('ai.api_token')) {
            return json(['code' => 401, 'msg' => '令牌无效']);
        }
        $raw = request()->getContent();
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $payload = input('post.');
        }
        $no = trim((string)($payload['student_no'] ?? ''));
        if ($no === '') {
            return json(['code' => 0, 'msg' => 'student_no 不能为空']);
        }
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return json(['code' => 0, 'msg' => '学生不存在']);
        }
        $week = (int)($payload['week'] ?? 0);
        $metrics = $payload['metrics'] ?? [];
        Db::name('study_event')->insert([
            'student_no' => $no,
            'type' => (string)($payload['type'] ?? 'weekly'),
            'value' => (float)($payload['value'] ?? 0),
            'week' => $week,
            'detail' => json_encode($metrics, JSON_UNESCAPED_UNICODE),
            'source' => 'api',
            'create_time' => date('Y-m-d H:i:s'),
        ]);
        if ($week >= 1 && $week <= 20 && is_array($metrics)) {
            $data = ['student_no' => $no, 'class_id' => (int)$student['class_id'], 'week' => $week,
                'source' => 'api', 'update_time' => date('Y-m-d H:i:s')];
            foreach (['study_min', 'preview', 'classroom', 'homework', 'chapter', 'experiment'] as $k) {
                if (isset($metrics[$k])) {
                    $data[$k] = $k === 'study_min' ? max(0, (float)$metrics[$k]) : $this->pct($metrics[$k]);
                }
            }
            $exists = Db::name('study_weekly')->where('student_no', $no)->where('week', $week)->find();
            if ($exists) {
                Db::name('study_weekly')->where('id', $exists['id'])->update($data);
            } else {
                Db::name('study_weekly')->insert($data);
            }
        }
        return json(['code' => 1, 'msg' => 'received']);
    }

    // ---------- 诊断 / 干预 / 推送 ----------
    public function actionSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $kpId = (int)input('post.kp_id', 0);
        $week = (int)input('post.week', 0);
        $action = trim((string)input('post.action', ''));
        if (!$classId || !$kpId || $action === '') {
            return $this->error('班级、知识点与干预措施不能为空');
        }
        $pre = $this->classKpAvg($classId, $kpId);
        Db::name('study_action')->insert([
            'class_id' => $classId, 'kp_id' => $kpId, 'week' => $week, 'action' => $action,
            'pre_rate' => $pre, 'post_rate' => 0, 'status' => '进行中',
            'create_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('干预记录已添加');
    }

    public function actionUpdate()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $post = $this->pct(input('post.post_rate', 0));
        $row = Db::name('study_action')->where('id', $id)->find();
        if (!$row) {
            return $this->error('记录不存在');
        }
        Db::name('study_action')->where('id', $id)->update(['post_rate' => $post, 'status' => '已完成']);
        return $this->success('复测结果已更新');
    }

    public function pushGenerate()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        if (!$classId) {
            return $this->error('请先选择班级');
        }
        $rows = Db::query('SELECT k.student_no, k.kp_id, k.score, kp.name AS kp_name
            FROM cs_kp_score k JOIN cs_students s ON s.student_no = k.student_no
            JOIN cs_reform_kp kp ON kp.id = k.kp_id
            WHERE s.class_id = ? AND k.score < 65 ORDER BY k.score ASC LIMIT 60', [$classId]);
        if (!$rows) {
            return $this->success('该班暂无需要推送的薄弱知识点');
        }
        $cnt = 0;
        foreach ($rows as $r) {
            $exists = Db::name('study_push')->where('student_no', $r['student_no'])
                ->where('kp_id', $r['kp_id'])->where('status', '待推送')->find();
            if ($exists) {
                continue;
            }
            if ($r['score'] < 35) {
                $level = '基础补学';
                $content = '观看《' . $r['kp_name'] . '》微课精讲，完成 3 道概念题，整理 2 条错题订正';
            } elseif ($r['score'] < 50) {
                $level = '基础巩固';
                $content = '观看《' . $r['kp_name'] . '》微课，完成 5 道基础练习并提交用例说明';
            } elseif ($r['score'] < 56) {
                $level = '概念辨析';
                $content = '完成《' . $r['kp_name'] . '》概念对比表与 6 道辨析题，口头说明取舍理由';
            } elseif ($r['score'] < 61) {
                $level = '应用强化';
                $content = '完成《' . $r['kp_name'] . '》综合案例，按模板提交测试设计、执行记录与缺陷说明';
            } else {
                $level = '迁移拓展';
                $content = '阅读《' . $r['kp_name'] . '》在 企业项目 / CI 流水线 中的实践材料，完成跨情境拓展报告';
            }
            Db::name('study_push')->insert([
                'student_no' => $r['student_no'], 'class_id' => $classId, 'kp_id' => $r['kp_id'],
                'level' => $level, 'content' => $content,
                'reason' => '该知识点掌握度 ' . $r['score'] . ' 分，处于「' . $level . '」层（低于 65 分）',
                'status' => '待推送', 'create_time' => date('Y-m-d H:i:s'),
            ]);
            $cnt++;
        }
        return $this->success('已生成 ' . $cnt . ' 条分层推送');
    }

    public function pushStatus()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $status = (string)input('post.status', '已推送');
        if (!in_array($status, ['待推送', '已推送', '已完成'], true)) {
            return $this->error('状态不合法');
        }
        Db::name('study_push')->where('id', $id)->update(['status' => $status]);
        return $this->success('状态已更新');
    }

    public function advice()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $no = trim((string)input('post.student_no', ''));
        $m = $this->studentMetrics($no);
        if (!$m['name']) {
            return $this->error('学生不存在');
        }
        if (AiService::enabled()) {
            $prompt = '学生：' . $m['name'] . '；知识点平均掌握度：' . $m['avg'] . '；薄弱知识点：'
                . implode('、', array_column($m['weak'], 'name')) . '；学习数据：'
                . json_encode($m['six'], JSON_UNESCAPED_UNICODE) . '。请用 120 字以内给出教学干预建议，语气平实，不要夸张。';
            $text = AiService::chat('你是软件测试课程的教学助手，只给可执行的教学建议。', $prompt);
            if ($text) {
                return $this->success('已生成', ['text' => $text, 'source' => 'llm']);
            }
        }
        return $this->success('已生成', [
            'text' => AiService::localStudyAdvice($m['advice']), 'source' => 'local',
        ]);
    }

    // ---------- 内部计算 ----------
    private function studentMetrics($no)
    {
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return ['name' => '', 'avg' => 0, 'weak' => [], 'six' => [], 'radar' => [0, 0, 0, 0, 0],
                'advice' => ['name' => '', 'avg' => 0, 'weak' => [], 'trend' => '平稳']];
        }
        $weeks = Db::name('study_weekly')->where('student_no', $no)->order('week')->select()->toArray();
        $six = ['study_min' => 0, 'preview' => 0, 'classroom' => 0, 'homework' => 0, 'chapter' => 0, 'experiment' => 0];
        $mins = [];
        foreach ($weeks as $w) {
            foreach ($six as $k => $_) {
                $six[$k] += (float)$w[$k];
            }
            $mins[$w['week']] = (float)$w['study_min'];
        }
        $n = max(1, count($weeks));
        foreach ($six as $k => $v) {
            $six[$k] = round($v / $n, 1);
        }
        $avgMin = $six['study_min'];
        $sd = 0;
        foreach ($weeks as $w) {
            $sd += pow((float)$w['study_min'] - $avgMin, 2);
        }
        $sd = sqrt($sd / $n);
        $invest = min(100, round($avgMin / 120 * 100, 1));
        $rhythm = $avgMin > 0 ? max(0, round(100 - $sd / $avgMin * 100, 1)) : 0;

        $kpRows = Db::query('SELECT k.id, k.name, k.module, s.score FROM cs_kp_score s
            JOIN cs_reform_kp k ON k.id = s.kp_id WHERE s.student_no = ? ORDER BY k.id', [$no]);
        $avg = 0;
        $weak = [];
        $kpMap = [];
        foreach ($kpRows as $k) {
            $avg += (float)$k['score'];
            $kpMap[(int)$k['id']] = (float)$k['score'];
            if ((float)$k['score'] < 60) {
                $weak[] = $k;
            }
        }
        $avg = count($kpRows) ? round($avg / count($kpRows), 1) : 0;

        $radar = [];
        $map = [[1], [2, 3], [6, 7], [4, 8], [5, 9]];
        foreach ($map as $ids) {
            $sum = 0;
            foreach ($ids as $id) {
                $sum += $kpMap[$id] ?? 0;
            }
            $radar[] = count($ids) ? round($sum / count($ids), 1) : 0;
        }

        $first = [];
        $last = [];
        foreach ($weeks as $w) {
            if ((int)$w['week'] <= 4) {
                $first[] = (float)$w['study_min'];
            } else {
                $last[] = (float)$w['study_min'];
            }
        }
        $f = count($first) ? array_sum($first) / count($first) : 0;
        $l = count($last) ? array_sum($last) / count($last) : 0;
        $trend = $l > $f * 1.05 ? '上升' : ($l < $f * 0.95 ? '下降' : '平稳');

        return [
            'name' => $student['name'],
            'avg' => $avg,
            'weak' => $weak,
            'kpRows' => $kpRows,
            'six' => $six,
            'invest' => $invest,
            'rhythm' => $rhythm,
            'trend' => $trend,
            'radar' => $radar,
            'advice' => ['name' => $student['name'], 'avg' => $avg, 'weak' => array_column($weak, 'name'), 'trend' => $trend],
        ];
    }

    private function classKpAvg($classId, $kpId)
    {
        $v = Db::query('SELECT AVG(s.score) AS v FROM cs_kp_score s
            JOIN cs_students st ON st.student_no = s.student_no
            WHERE st.class_id = ? AND s.kp_id = ?', [$classId, $kpId]);
        return round((float)($v[0]['v'] ?? 0), 1);
    }

    private function radar(array $vals, $size = 420)
    {
        $cx = $size / 2;
        $cy = $size / 2 + 4;
        $R = 124;
        $n = count($this->dims);
        $pt = function ($i, $frac) use ($cx, $cy, $R, $n) {
            $ang = M_PI / 2 + 2 * M_PI * $i / $n;
            return [$cx - $R * $frac * cos($ang), $cy - $R * $frac * sin($ang)];
        };
        $svg = '<svg viewBox="0 0 ' . $size . ' ' . $size . '" style="width:100%;max-width:440px;height:auto;display:block;margin:0 auto;">';
        foreach ([0.25, 0.5, 0.75, 1.0] as $f) {
            $pts = [];
            for ($i = 0; $i < $n; $i++) {
                list($x, $y) = $pt($i, $f);
                $pts[] = sprintf('%.1f,%.1f', $x, $y);
            }
            $svg .= '<polygon class="rd-grid" points="' . implode(' ', $pts) . '"/>';
        }
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, 1);
            $svg .= sprintf('<line class="rd-axis" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>', $cx, $cy, $x, $y);
        }
        $pts = [];
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, max(0, min(100, $vals[$i])) / 100);
            $pts[] = sprintf('%.1f,%.1f', $x, $y);
        }
        $svg .= '<polygon class="rd-area" points="' . implode(' ', $pts) . '"/>';
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, 1.15);
            $anchor = $x > $cx + 8 ? 'start' : ($x < $cx - 8 ? 'end' : 'middle');
            $svg .= sprintf('<text class="rd-label" x="%.1f" y="%.1f" text-anchor="%s">%s</text>',
                $x, $y + 4, $anchor, htmlspecialchars($this->dims[$i]));
            list($vx, $vy) = $pt($i, max(0, min(100, $vals[$i])) / 100);
            $svg .= sprintf('<text class="rd-val" x="%.1f" y="%.1f" text-anchor="middle">%s</text>',
                $vx, $vy - 7, $vals[$i]);
        }
        return $svg . '</svg>';
    }

    private function pct($v)
    {
        return round(max(0, min(100, (float)$v)), 1);
    }

    private function placeholders(array $arr)
    {
        return implode(',', array_fill(0, count($arr), '?'));
    }

    private function className($id)
    {
        $row = Db::name('classes')->where('id', $id)->find();
        return $row ? $row['class_name'] : '';
    }
}

<?php
// +----------------------------------------------------------------------
// | 教学改革配套模块：四链协同 · 三环闭环
// | 数据来自 cs_reform_* 表，由 database/reform-sqlite.sql 初始化
// +----------------------------------------------------------------------

namespace app\controller\admin;

use think\facade\Db;

class Reform extends Base
{
    // ---------- 统计 ----------
    private function cohortStats($name)
    {
        $rows = Db::name('reform_student')->where('cohort', $name)
            ->field('total,anchor')->select()->toArray();
        $n = count($rows);
        if ($n === 0) {
            return ['n' => 0, 'mean' => 0, 'sd' => 0, 'pass' => 0, 'excellent' => 0,
                    'anchor' => 0, 'bands' => [], 'bandPct' => [], 'bandCnt' => []];
        }
        $sum = 0;
        $anchorSum = 0;
        $bands = ['b1' => 0, 'b2' => 0, 'b3' => 0, 'b4' => 0, 'b5' => 0];
        foreach ($rows as $r) {
            $v = (float)$r['total'];
            $sum += $v;
            $anchorSum += (float)$r['anchor'];
            if ($v < 60) {
                $bands['b1']++;
            } elseif ($v < 70) {
                $bands['b2']++;
            } elseif ($v < 80) {
                $bands['b3']++;
            } elseif ($v < 90) {
                $bands['b4']++;
            } else {
                $bands['b5']++;
            }
        }
        $mean = $sum / $n;
        $var = 0;
        foreach ($rows as $r) {
            $var += pow((float)$r['total'] - $mean, 2);
        }
        $sd = sqrt($var / $n);
        $pass = 0;
        foreach ($rows as $r) {
            if ((float)$r['total'] >= 60) {
                $pass++;
            }
        }
        $bandPct = [];
        foreach ($bands as $k => $c) {
            $bandPct[$k] = round(100 * $c / $n, 1);
        }
        return [
            'n' => $n,
            'mean' => round($mean, 1),
            'sd' => round($sd, 1),
            'pass' => round(100 * $pass / $n, 1),
            'excellent' => round(100 * $bands['b5'] / $n, 1),
            'anchor' => round(100 * ($anchorSum / $n) / 15, 1),
            'bands' => array_keys($bands),
            'bandPct' => $bandPct,
            'bandCnt' => $bands,
        ];
    }

    private function bandRows(array $s1, array $s2)
    {
        $labels = ['<60', '60-69', '70-79', '80-89', '90-100'];
        $keys = ['b1', 'b2', 'b3', 'b4', 'b5'];
        $out = [];
        foreach ($keys as $i => $k) {
            $p1 = $s1['bandPct'][$k];
            $p2 = $s2['bandPct'][$k];
            $out[] = [
                'label' => $labels[$i],
                'p1' => $p1,
                'p2' => $p2,
                'h1' => round($p1 / 50 * 150, 1),
                'h2' => round($p2 / 50 * 150, 1),
            ];
        }
        return $out;
    }

    private function kappa(array $pairs, $k = 4)
    {
        $n = count($pairs);
        if ($n === 0) {
            return [0, 0];
        }
        $mat = array_fill(0, $k, array_fill(0, $k, 0));
        foreach ($pairs as $p) {
            $mat[(int)$p['r1'] - 1][(int)$p['r2'] - 1]++;
        }
        $po = 0;
        for ($i = 0; $i < $k; $i++) {
            $po += $mat[$i][$i];
        }
        $po /= $n;
        $pa = [];
        $pb = [];
        for ($i = 0; $i < $k; $i++) {
            $rowSum = 0;
            $colSum = 0;
            for ($j = 0; $j < $k; $j++) {
                $rowSum += $mat[$i][$j];
                $colSum += $mat[$j][$i];
            }
            $pa[$i] = $rowSum / $n;
            $pb[$i] = $colSum / $n;
        }
        $pe = 0;
        for ($i = 0; $i < $k; $i++) {
            $pe += $pa[$i] * $pb[$i];
        }
        return [$pe < 1 ? ($po - $pe) / (1 - $pe) : 0, $po];
    }

    private function radar(array $dims, array $s1, array $s2, $l1, $l2, $size = 430)
    {
        $cx = $size / 2;
        $cy = $size / 2 + 6;
        $R = 132;
        $n = count($dims);
        $pt = function ($i, $frac) use ($cx, $cy, $R, $n) {
            $ang = M_PI / 2 + 2 * M_PI * $i / $n;
            return [$cx + $R * $frac * cos($ang) * -1, $cy - $R * $frac * sin($ang)];
        };
        $svg = '<svg viewBox="0 0 ' . $size . ' ' . $size . '" style="width:100%;max-width:470px;height:auto;display:block;margin:0 auto;">';
        foreach ([0.25, 0.5, 0.75, 1.0] as $f) {
            $pts = [];
            for ($i = 0; $i < $n; $i++) {
                list($x, $y) = $pt($i, $f);
                $pts[] = sprintf('%.1f,%.1f', $x, $y);
            }
            $svg .= '<polygon points="' . implode(' ', $pts) . '" fill="none" stroke="rgba(255,255,255,.12)" stroke-width="1"/>';
        }
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, 1.0);
            $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="rgba(255,255,255,.12)"/>', $cx, $cy, $x, $y);
        }
        $poly = function ($vals) use ($pt, $n) {
            $out = [];
            for ($i = 0; $i < $n; $i++) {
                list($x, $y) = $pt($i, $vals[$i] / 100);
                $out[] = sprintf('%.1f,%.1f', $x, $y);
            }
            return implode(' ', $out);
        };
        $svg .= '<polygon points="' . $poly($s1) . '" fill="rgba(158,158,158,.18)" stroke="#9E9E9E" stroke-width="1.4"/>';
        $svg .= '<polygon points="' . $poly($s2) . '" fill="rgba(168,85,247,.18)" stroke="#A855F7" stroke-width="1.8"/>';
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, 1.16);
            $anchor = 'middle';
            if ($x > $cx + 8) {
                $anchor = 'start';
            } elseif ($x < $cx - 8) {
                $anchor = 'end';
            }
            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="%s" font-size="12" fill="rgba(255,255,255,.75)">%s</text>',
                $x, $y + 4, $anchor, htmlspecialchars($dims[$i]));
            list($vx, $vy) = $pt($i, $s2[$i] / 100);
            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-size="10" fill="#C084FC">%s</text>',
                $vx, $vy - 7, $s2[$i]);
        }
        $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#9E9E9E" stroke-width="2"/>', $cx - 150, $cy + 150, $cx - 126, $cy + 150);
        $svg .= sprintf('<text x="%.1f" y="%.1f" font-size="11" fill="rgba(255,255,255,.55)">%s</text>', $cx - 120, $cy + 154, htmlspecialchars($l1));
        $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#A855F7" stroke-width="2"/>', $cx + 10, $cy + 150, $cx + 34, $cy + 150);
        $svg .= sprintf('<text x="%.1f" y="%.1f" font-size="11" fill="#C084FC">%s</text>', $cx + 40, $cy + 154, htmlspecialchars($l2));
        return $svg . '</svg>';
    }

    // ---------- 页面 ----------
    public function dashboard()
    {
        $tasks = Db::name('reform_task')->order('id')->select()->toArray();
        $surveyAvg = Db::name('reform_survey')->avg('mean');
        $spreadTotal = Db::name('reform_spread')->sum('scale');
        $s21 = $this->cohortStats('2021级');
        $s23 = $this->cohortStats('2023级');
        return view('admin/reform/dashboard', [
            's21' => $s21,
            's23' => $s23,
            'bandRows' => $this->bandRows($s21, $s23),
            'tasks' => $tasks,
            'survey' => round($surveyAvg, 2),
            'spreadTotal' => $spreadTotal,
            'kpCount' => Db::name('reform_kp')->count(),
        ]);
    }

    public function mapping()
    {
        return view('admin/reform/mapping', [
            'items' => Db::name('reform_mapping')->order('id')->select()->toArray(),
        ]);
    }

    public function content()
    {
        $kps = Db::name('reform_kp')->order('id')->select()->toArray();
        $hours = 0;
        $frontierHours = 0;
        foreach ($kps as $k) {
            $hours += (float)$k['hours'];
            if ((int)$k['frontier'] === 1) {
                $frontierHours += (float)$k['hours'];
            }
        }
        return view('admin/reform/content', [
            'kps' => $kps,
            'kpCount' => count($kps),
            'hours' => $hours,
            'frontierHours' => $frontierHours,
            'frontierPct' => round(100 * $frontierHours / max($hours, 1), 1),
            'mappingCnt' => Db::name('reform_kp_map')->count(),
            'strong' => Db::name('reform_kp_map')->where('level', '强')->count(),
            'newc' => Db::name('reform_newcontent')->order('id')->select()->toArray(),
        ]);
    }

    public function practice()
    {
        $tasks = Db::name('reform_task')->order('id')->select()->toArray();
        $totalH = 0;
        foreach ($tasks as $t) {
            $totalH += (int)$t['hours'];
        }
        return view('admin/reform/practice', [
            'tasks' => $tasks,
            'totalH' => $totalH,
            'hoursPct' => round(100 * $totalH / 54, 1),
        ]);
    }

    public function data()
    {
        $dims = ['测试理论理解', '用例设计', '自动化工具', '缺陷分析定位', '测试文档规范'];
        return view('admin/reform/data', [
            'kps' => Db::name('reform_kp')->order('id')->select()->toArray(),
            'ivs' => Db::name('reform_intervention')->order('week')->select()->toArray(),
            'radar' => $this->radar($dims, [58, 41, 35, 46, 39], [85, 79, 74, 76, 72],
                '改革前 2021级（n=91）', '改革后 2023级（n=60）'),
        ]);
    }

    public function evaluation()
    {
        $pairs = Db::name('reform_oral')->field('r1,r2')->select()->toArray();
        list($kap, $po) = $this->kappa($pairs);
        $dimAvg = [];
        foreach (['概念准确性', '方案完整性', '表达逻辑', '临场应变'] as $d) {
            $v = Db::query('SELECT AVG((r1+r2)/2.0) AS v FROM cs_reform_oral WHERE dim = ?', [$d]);
            $vv = round((float)$v[0]['v'], 2);
            $dimAvg[] = ['dim' => $d, 'v' => $vv, 'pct' => round($vv / 4 * 100, 1)];
        }
        return view('admin/reform/evaluation', [
            's21' => $this->cohortStats('2021级'),
            's23' => $this->cohortStats('2023级'),
            'bandRows' => $this->bandRows($this->cohortStats('2021级'), $this->cohortStats('2023级')),
            'items' => Db::name('reform_assessment')->select()->toArray(),
            'kappa' => round($kap, 2),
            'agree' => round($po * 100, 1),
            'dimAvg' => $dimAvg,
        ]);
    }

    public function ideology()
    {
        $kps = Db::name('reform_kp')->order('id')->select()->toArray();
        $lines = ['家国情怀', '工程伦理', '科学精神'];
        $matrix = [];
        foreach ($kps as $k) {
            $row = [];
            foreach ($lines as $li => $ln) {
                if ($k['ideology'] === $ln) {
                    $row[] = 3;
                } else {
                    $row[] = ((int)$k['id'] + $li) % 3 + 1;
                }
            }
            $matrix[] = ['kp' => $k, 'v1' => $row[0], 'v2' => $row[1], 'v3' => $row[2]];
        }
        return view('admin/reform/ideology', [
            'rows' => $matrix, 'lines' => $lines,
        ]);
    }

    public function spread()
    {
        $items = Db::name('reform_spread')->select()->toArray();
        $total = 0;
        foreach ($items as $i) {
            $total += (int)$i['scale'];
        }
        foreach ($items as &$i) {
            $i['w'] = round((int)$i['scale'] / 60 * 100, 1);
        }
        unset($i);
        return view('admin/reform/spread', ['items' => $items, 'total' => $total]);
    }

    public function survey()
    {
        $dims = Db::name('reform_survey')->select()->toArray();
        $sum = 0;
        $lowest = null;
        foreach ($dims as $idx => $d) {
            $sum += (float)$d['mean'];
            $dims[$idx]['w'] = round((float)$d['mean'] / 5 * 100, 1);
            if ($lowest === null || (float)$d['mean'] < (float)$lowest['mean']) {
                $lowest = $d;
            }
        }
        return view('admin/reform/survey', [
            'dims' => $dims,
            'avg' => count($dims) ? round($sum / count($dims), 2) : 0,
            'lowest' => $lowest,
        ]);
    }

    // ========== 过程留痕：AI 声明 / 章节演讲 / 代码审查 / 口试 / 多元评价 ==========

    private function storeAppend($key, array $row)
    {
        $rows = reform_store_read($key);
        $max = 0;
        foreach ($rows as $r) {
            $max = max($max, (int)($r['id'] ?? 0));
        }
        $row['id'] = $max + 1;
        $rows[] = $row;
        reform_store_write($key, $rows);
        return $row['id'];
    }

    public function ai()
    {
        $rows = reform_store_read('ai_declarations');
        $total = count($rows);
        $pending = 0;
        $verified = 0;
        $direct = 0;
        foreach ($rows as $r) {
            $status = (string)($r['status'] ?? '');
            if ($status === '待核验') {
                $pending++;
            } elseif ($status === '已核验') {
                $verified++;
            }
            if ((string)($r['adoption'] ?? '') === '直接采纳') {
                $direct++;
            }
        }
        return view('admin/reform/ai', [
            'rows' => array_reverse($rows),
            'total' => $total,
            'pending' => $pending,
            'verifiedPct' => $total ? round(100 * $verified / $total, 1) : 0,
            'directPct' => $total ? round(100 * $direct / $total, 1) : 0,
        ]);
    }

    public function aiSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $studentNo = trim((string)input('post.student_no', ''));
        $name = trim((string)input('post.name', ''));
        $task = trim((string)input('post.task', ''));
        if ($studentNo === '' || $name === '' || $task === '') {
            return $this->error('学号、姓名与任务不能为空');
        }
        $this->storeAppend('ai_declarations', [
            'student_no' => $studentNo,
            'name' => $name,
            'class_name' => trim((string)input('post.class_name', '24本科软工')),
            'task' => $task,
            'tool' => trim((string)input('post.tool', '')),
            'version' => trim((string)input('post.version', '')),
            'purpose' => trim((string)input('post.purpose', '')),
            'prompts' => trim((string)input('post.prompts', '')),
            'adoption' => trim((string)input('post.adoption', '修改采纳')),
            'verify_basis' => trim((string)input('post.verify_basis', '')),
            'status' => '待核验',
            'teacher_note' => '',
            'declared_at' => date('Y-m-d H:i'),
        ]);
        return $this->success('AI 使用声明已录入');
    }

    public function aiVerify()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $rows = reform_store_read('ai_declarations');
        $found = false;
        foreach ($rows as &$row) {
            if ((int)($row['id'] ?? 0) === $id) {
                $row['status'] = '已核验';
                $row['teacher_note'] = trim((string)input('post.note', (string)($row['teacher_note'] ?? '')));
                $row['verified_at'] = date('Y-m-d H:i');
                $found = true;
                break;
            }
        }
        unset($row);
        if (!$found) {
            return $this->error('记录不存在');
        }
        reform_store_write('ai_declarations', $rows);
        return $this->success('已标记核验');
    }

    public function speech()
    {
        $rows = array_reverse(reform_store_read('speeches'));
        $cnt = count($rows);
        $sum = 0;
        $high = 0;
        foreach ($rows as $r) {
            $v = (float)($r['total'] ?? 0);
            $sum += $v;
            if ($v >= 85) {
                $high++;
            }
        }
        return view('admin/reform/speech', [
            'rows' => $rows,
            'cnt' => $cnt,
            'avg' => $cnt ? round($sum / $cnt, 1) : 0,
            'highPct' => $cnt ? round(100 * $high / $cnt, 1) : 0,
        ]);
    }

    public function speechSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $chapter = trim((string)input('post.chapter', ''));
        $studentNo = trim((string)input('post.student_no', ''));
        $name = trim((string)input('post.name', ''));
        if ($chapter === '' || $studentNo === '' || $name === '') {
            return $this->error('章节、学号与姓名不能为空');
        }
        $dims = [];
        foreach (['c1', 'c2', 'c3', 'c4'] as $k) {
            $v = (int)input('post.' . $k, 0);
            if ($v < 0 || $v > 25) {
                return $this->error('四个维度均为 0—25 分');
            }
            $dims[$k] = $v;
        }
        $this->storeAppend('speeches', [
            'chapter' => $chapter,
            'student_no' => $studentNo,
            'name' => $name,
            'topic' => trim((string)input('post.topic', '')),
            'c1' => $dims['c1'], 'c2' => $dims['c2'], 'c3' => $dims['c3'], 'c4' => $dims['c4'],
            'total' => array_sum($dims),
            'comment' => trim((string)input('post.comment', '')),
            'date' => trim((string)input('post.date', date('Y-m-d'))),
        ]);
        return $this->success('演讲评分已保存');
    }

    public function review()
    {
        $rows = array_reverse(reform_store_read('code_reviews'));
        $issues = 0;
        $adopted = 0;
        $excellent = 0;
        foreach ($rows as $r) {
            $issues += (int)($r['issues'] ?? 0);
            $adopted += (int)($r['adopted'] ?? 0);
            if ((string)($r['quality'] ?? '') === '优') {
                $excellent++;
            }
        }
        return view('admin/reform/review', [
            'rows' => $rows,
            'cnt' => count($rows),
            'issues' => $issues,
            'adoptPct' => $issues ? round(100 * $adopted / $issues, 1) : 0,
            'excellent' => $excellent,
        ]);
    }

    public function reviewSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $project = trim((string)input('post.project', ''));
        $module = trim((string)input('post.module', ''));
        if ($project === '' || $module === '') {
            return $this->error('项目与模块不能为空');
        }
        $this->storeAppend('code_reviews', [
            'date' => trim((string)input('post.date', date('Y-m-d'))),
            'project' => $project,
            'module' => $module,
            'host' => trim((string)input('post.host', '')),
            'reviewers' => trim((string)input('post.reviewers', '')),
            'attendees' => max(1, (int)input('post.attendees', 1)),
            'issues' => max(0, (int)input('post.issues', 0)),
            'adopted' => max(0, (int)input('post.adopted', 0)),
            'quality' => trim((string)input('post.quality', '良')),
            'minutes' => trim((string)input('post.minutes', '')),
            'actions' => trim((string)input('post.actions', '')),
        ]);
        return $this->success('审查会议纪要已保存');
    }

    public function oral()
    {
        $rows = array_reverse(reform_store_read('oral_sessions'));
        $cnt = count($rows);
        $sum = 0;
        foreach ($rows as $r) {
            $sum += (float)($r['avg'] ?? 0);
        }
        return view('admin/reform/oral', [
            'rows' => $rows,
            'cnt' => $cnt,
            'avg' => $cnt ? round($sum / $cnt, 1) : 0,
        ]);
    }

    public function oralSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $studentNo = trim((string)input('post.student_no', ''));
        $name = trim((string)input('post.name', ''));
        $question = trim((string)input('post.question', ''));
        if ($studentNo === '' || $name === '' || $question === '') {
            return $this->error('学号、姓名与抽题不能为空');
        }
        $s1 = (float)input('post.score1', -1);
        $s2 = (float)input('post.score2', -1);
        if ($s1 < 0 || $s1 > 100 || $s2 < 0 || $s2 > 100) {
            return $this->error('双评分数需在 0—100 之间');
        }
        $this->storeAppend('oral_sessions', [
            'student_no' => $studentNo,
            'name' => $name,
            'question' => $question,
            'prep_seconds' => max(0, (int)input('post.prep_seconds', 180)),
            'answer_seconds' => max(0, (int)input('post.answer_seconds', 480)),
            'score1' => $s1,
            'score2' => $s2,
            'avg' => round(($s1 + $s2) / 2, 1),
            'note' => trim((string)input('post.note', '')),
            'date' => date('Y-m-d H:i'),
        ]);
        return $this->success('口试记录已保存');
    }

    public function multieval()
    {
        $rows = reform_store_read('multieval');
        foreach ($rows as &$r) {
            $self = (float)($r['self'] ?? 0);
            $peer = (float)($r['peer'] ?? 0);
            $teacher = (float)($r['teacher'] ?? 0);
            $system = (float)($r['system'] ?? 0);
            $r['final'] = round($teacher * 0.6 + $self * 0.15 + $peer * 0.15 + $system * 0.1, 1);
        }
        unset($r);
        return view('admin/reform/multieval', [
            'rows' => array_reverse($rows),
            'cnt' => count($rows),
        ]);
    }

    public function multievalSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $rows = reform_store_read('multieval');
        $found = false;
        foreach ($rows as &$row) {
            if ((int)($row['id'] ?? 0) === $id) {
                $teacher = (float)input('post.teacher', -1);
                $system = (float)input('post.system', -1);
                if ($teacher < 0 || $teacher > 100 || $system < 0 || $system > 100) {
                    unset($row);
                    return $this->error('教师评分与系统评分需在 0—100 之间');
                }
                $row['teacher'] = $teacher;
                $row['system'] = $system;
                $row['graded_at'] = date('Y-m-d H:i');
                $found = true;
                break;
            }
        }
        unset($row);
        if (!$found) {
            return $this->error('记录不存在');
        }
        reform_store_write('multieval', $rows);
        return $this->success('评分已更新');
    }
}

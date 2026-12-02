<?php
// +----------------------------------------------------------------------
// | 学生端：AI 学情画像
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;

class Study
{
    private $dims = ['测试理论理解', '用例设计', '自动化工具', '缺陷分析定位', '测试文档规范'];

    public function index()
    {
        $no = (string)($_SESSION['student_user']['student_no'] ?? '');
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return redirect('/student/home');
        }
        $class = Db::name('classes')->where('id', $student['class_id'])->find();

        $weeks = Db::name('study_weekly')->where('student_no', $no)->order('week')->select()->toArray();
        $six = ['study_min' => 0, 'preview' => 0, 'classroom' => 0, 'homework' => 0, 'chapter' => 0, 'experiment' => 0];
        foreach ($weeks as $w) {
            foreach ($six as $k => $_) {
                $six[$k] += (float)$w[$k];
            }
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
        foreach ([[1], [2, 3], [6, 7], [4, 8], [5, 9]] as $ids) {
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

        // 只展示教师已推送/已完成的任务，待推送的仍在教师端草稿箱
        $pushes = Db::name('study_push')->where('student_no', $no)
            ->whereIn('status', ['已推送', '已完成'])->order('id', 'desc')->select()->toArray();

        return view('student/study/index', [
            'student' => $student,
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'avg' => $avg, 'weak' => $weak, 'kpRows' => $kpRows,
            'six' => $six, 'invest' => $invest, 'rhythm' => $rhythm, 'trend' => $trend,
            'radar' => $this->radar($radar), 'radarVals' => $radar,
            'weeks' => $weeks, 'pushes' => $pushes,
        ]);
    }

    public function pushDone()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $no = (string)($_SESSION['student_user']['student_no'] ?? '');
        $id = (int)input('post.id', 0);
        $row = Db::name('study_push')->where('id', $id)->where('student_no', $no)->find();
        if (!$row) {
            return json(['code' => 0, 'msg' => '任务不存在']);
        }
        if ($row['status'] !== '已推送') {
            return json(['code' => 0, 'msg' => '该任务当前状态不能标记完成']);
        }
        Db::name('study_push')->where('id', $id)->update(['status' => '已完成']);
        return json(['code' => 1, 'msg' => '已标记完成']);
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
}

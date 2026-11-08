<?php
// +----------------------------------------------------------------------
// | 管理端：翰文杯报名管理
// | 查看算法赛报名与设计赛队伍，支持按班级/赛道筛选、导出 Excel
// +----------------------------------------------------------------------

namespace app\controller\admin;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use think\facade\Db;

class Hanwen extends Base
{
    const TRACKS = [
        'java'   => 'Java赛道',
        'cpp'    => 'C/C++赛道',
        'python' => 'Python赛道',
    ];

    public function index()
    {
        $classId = intval(input('class_id', 0));
        $track   = trim((string) input('track', ''));
        $keyword = trim((string) input('keyword', ''));

        $algoQuery = Db::name('hw_algo_regs');
        if ($classId) $algoQuery->where('class_id', $classId);
        if ($track)   $algoQuery->where('track', $track);
        if ($keyword !== '') {
            $algoQuery->where(function ($q) use ($keyword) {
                $q->whereLike('name', '%' . $keyword . '%')->whereOr('student_no', 'like', '%' . $keyword . '%');
            });
        }
        $algo = $algoQuery->order('class_id', 'asc')->order('track', 'asc')->order('id', 'asc')->select()->toArray();

        $teams = Db::name('hw_teams');
        if ($classId) $teams->where('class_id', $classId);
        if ($keyword !== '') {
            $teams->where(function ($q) use ($keyword) {
                $q->whereLike('team_name', '%' . $keyword . '%')->whereOr('leader_name', 'like', '%' . $keyword . '%');
            });
        }
        $teams = $teams->order('id', 'desc')->select()->toArray();

        $classNames = Db::name('classes')->column('class_name', 'id');
        foreach ($algo as &$a) {
            $a['class_name'] = $classNames[$a['class_id']] ?? '';
            $a['track_name'] = self::TRACKS[$a['track']] ?? $a['track'];
        }
        unset($a);
        foreach ($teams as &$t) {
            $t['class_name'] = $classNames[$t['class_id']] ?? '';
            $t['members'] = Db::name('hw_team_members')->where('team_id', $t['id'])->order('is_leader', 'desc')->order('id', 'asc')->select()->toArray();
            $t['member_count'] = count($t['members']);
        }
        unset($t);

        $trackStats = [];
        foreach (self::TRACKS as $k => $v) {
            $q = Db::name('hw_algo_regs')->where('track', $k);
            if ($classId) $q->where('class_id', $classId);
            $trackStats[$k] = ['name' => $v, 'count' => $q->count()];
        }

        // 按学生汇总赛道，便于后台逐人调整
        $algoStudents = [];
        foreach ($algo as $a) {
            $sid = intval($a['student_id']);
            if (!isset($algoStudents[$sid])) {
                $algoStudents[$sid] = [
                    'student_id' => $sid,
                    'class_name' => $a['class_name'],
                    'student_no' => $a['student_no'],
                    'name'       => $a['name'],
                    'create_time'=> $a['create_time'],
                    'tracks'     => [],
                    'track_names'=> [],
                ];
            }
            $algoStudents[$sid]['tracks'][] = $a['track'];
            $algoStudents[$sid]['track_names'][] = $a['track_name'];
        }
        foreach ($algoStudents as &$as) {
            $as['track_text'] = implode('、', $as['track_names']);
            $as['tracks_csv'] = implode(',', $as['tracks']);
        }
        unset($as);

        // 尚未加入任何队伍的候选人
        $memberIds = Db::name('hw_team_members')->column('student_id');
        $leaderIds = Db::name('hw_teams')->column('leader_id');
        $excludeIds = array_values(array_unique(array_merge($memberIds ?: [], $leaderIds ?: []))) ?: [0];
        $freeStudents = Db::name('students')
            ->whereNotIn('id', $excludeIds)
            ->order('class_id', 'asc')->order('student_no', 'asc')
            ->field('id,student_no,name,class_id')->select()->toArray();
        foreach ($freeStudents as &$fs) {
            $fs['class_name'] = $classNames[$fs['class_id']] ?? '';
        }
        unset($fs);

        return view('admin/hanwen/index', [
            'algo'          => $algo,
            'algoStudents'  => array_values($algoStudents),
            'teams'         => $teams,
            'freeStudents'  => $freeStudents,
            'classes'       => Db::name('classes')->order('class_name', 'asc')->select()->toArray(),
            'class_id'      => $classId,
            'track'         => $track,
            'keyword'       => $keyword,
            'tracks'        => self::TRACKS,
            'trackStats'    => $trackStats,
            'teamTotal'     => array_sum(array_column($teams, 'member_count')),
            'isTeacher'     => (($_SESSION['admin_user']['role'] ?? 'super') === 'teacher'),
            'notice'        => \app\controller\student\Hanwen::notice(),
        ]);
    }

    /**
     * 后台调整某学生的算法赛赛道（可增可减，留空即取消报名）
     */
    public function saveAlgoReg()
    {
        if (!request()->isPost()) return $this->error('请求方式不正确');

        $sid    = intval(input('post.student_id', 0));
        $tracks = input('post.tracks/a', []);
        $student = Db::name('students')->where('id', $sid)->find();
        if (!$student) return $this->error('学生不存在');

        $tracks = array_values(array_intersect(array_keys(self::TRACKS), is_array($tracks) ? $tracks : []));
        $existing = Db::name('hw_algo_regs')->where('student_id', $sid)->column('track');

        Db::startTrans();
        try {
            if ($tracks) {
                Db::name('hw_algo_regs')->where('student_id', $sid)->whereNotIn('track', $tracks)->delete();
            } else {
                Db::name('hw_algo_regs')->where('student_id', $sid)->delete();
            }
            foreach (array_diff($tracks, $existing) as $t) {
                Db::name('hw_algo_regs')->insert([
                    'student_id'  => $sid,
                    'student_no'  => (string) $student['student_no'],
                    'name'        => $student['name'],
                    'class_id'    => intval($student['class_id']),
                    'track'       => $t,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->error('保存失败，请刷新后重试');
        }

        return $this->success($tracks ? '赛道已更新' : '已取消该学生的算法赛报名');
    }

    /**
     * 后台把学生加入指定设计赛队伍
     */
    public function addMember()
    {
        if (!request()->isPost()) return $this->error('请求方式不正确');

        $teamId = intval(input('post.team_id', 0));
        $sid    = intval(input('post.student_id', 0));
        $team   = Db::name('hw_teams')->where('id', $teamId)->find();
        if (!$team) return $this->error('队伍不存在');
        $student = Db::name('students')->where('id', $sid)->find();
        if (!$student) return $this->error('学生不存在');
        if (Db::name('hw_team_members')->where('student_id', $sid)->find()) {
            return $this->error('该学生已在队伍中，请先将其移除');
        }
        if (Db::name('hw_teams')->where('leader_id', $sid)->find()) {
            return $this->error('该学生是某支队伍的队长，不能作为普通队员加入');
        }

        try {
            Db::name('hw_team_members')->insert([
                'team_id'    => $teamId,
                'student_id' => $sid,
                'student_no' => (string) $student['student_no'],
                'name'       => $student['name'],
                'class_id'   => intval($student['class_id']),
                'is_leader'  => 0,
                'create_time'=> date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return $this->error('加入失败，请刷新后重试');
        }
        return $this->success('成员已加入');
    }

    /**
     * 后台把成员移出队伍（队长不可直接移除）
     */
    public function removeMember()
    {
        if (!request()->isPost()) return $this->error('请求方式不正确');

        $teamId = intval(input('post.team_id', 0));
        $sid    = intval(input('post.student_id', 0));
        $member = Db::name('hw_team_members')->where('team_id', $teamId)->where('student_id', $sid)->find();
        if (!$member) return $this->error('成员不存在');
        if (intval($member['is_leader']) === 1) {
            return $this->error('队长不能直接移除，如需解散请使用“解散队伍”');
        }
        Db::name('hw_team_members')->where('id', $member['id'])->delete();
        return $this->success('成员已移除');
    }

    /**
     * 后台解散队伍（同时清空成员）
     */
    public function dissolveTeam()
    {
        if (!request()->isPost()) return $this->error('请求方式不正确');

        $teamId = intval(input('post.team_id', 0));
        if (!Db::name('hw_teams')->where('id', $teamId)->find()) {
            return $this->error('队伍不存在');
        }
        Db::startTrans();
        try {
            Db::name('hw_team_members')->where('team_id', $teamId)->delete();
            Db::name('hw_teams')->where('id', $teamId)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->error('解散失败，请刷新后重试');
        }
        return $this->success('队伍已解散');
    }

    /**
     * 保存报名须知（学生端展示内容）
     */
    public function saveNotice()
    {
        if (!request()->isPost()) {
            return $this->error('请求方式不正确');
        }
        $content = (string) input('post.notice', '');
        if (\app\controller\student\Hanwen::noticeSave($content)) {
            return $this->success('报名须知已保存');
        }
        return $this->error('保存失败，请检查 runtime 目录权限');
    }

    /**
     * 导出 Excel：算法赛报名 + 设计赛队伍 两个 sheet
     */
    public function export()
    {
        $classId = intval(input('class_id', 0));
        $track   = trim((string) input('track', ''));
        $keyword = trim((string) input('keyword', ''));
        $classNames = Db::name('classes')->column('class_name', 'id');
        $className = $classId ? ($classNames[$classId] ?? '') : '全部班级';

        $spreadsheet = new Spreadsheet();

        // sheet 1：算法赛
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('算法赛报名');
        $s1->mergeCells('A1:E1');
        $s1->setCellValue('A1', '翰文杯算法赛报名表（' . $className . '）');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $s1->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        foreach (['序号', '班级', '学号', '姓名', '赛道'] as $i => $h) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . '3';
            $s1->setCellValue($col, $h);
        }
        $s1->getStyle('A3:E3')->getFont()->setBold(true);

        $q = Db::name('hw_algo_regs');
        if ($classId) $q->where('class_id', $classId);
        if ($track)   $q->where('track', $track);
        if ($keyword !== '') {
            $q->where(function ($w) use ($keyword) {
                $w->whereLike('name', '%' . $keyword . '%')->whereOr('student_no', 'like', '%' . $keyword . '%');
            });
        }
        $rows = $q->order('class_id', 'asc')->order('track', 'asc')->order('id', 'asc')->select()->toArray();

        $r = 4;
        foreach ($rows as $i => $row) {
            $s1->setCellValue('A' . $r, $i + 1);
            $s1->setCellValue('B' . $r, $classNames[$row['class_id']] ?? '');
            $s1->setCellValueExplicit('C' . $r, (string) $row['student_no'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $s1->setCellValue('D' . $r, $row['name']);
            $s1->setCellValue('E' . $r, self::TRACKS[$row['track']] ?? $row['track']);
            $r++;
        }
        foreach (['A' => 6, 'B' => 16, 'C' => 16, 'D' => 12, 'E' => 14] as $c => $w) {
            $s1->getColumnDimension($c)->setWidth($w);
        }

        // sheet 2：设计赛队伍
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('设计赛队伍');
        $s2->mergeCells('A1:E1');
        $s2->setCellValue('A1', '翰文杯设计赛队伍名单（' . $className . '）');
        $s2->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $s2->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        foreach (['序号', '队伍名称', '班级', '学号', '姓名'] as $i => $h) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . '3';
            $s2->setCellValue($col, $h);
        }
        $s2->getStyle('A3:E3')->getFont()->setBold(true);

        $tq = Db::name('hw_teams');
        if ($classId) $tq->where('class_id', $classId);
        if ($keyword !== '') {
            $tq->where(function ($w) use ($keyword) {
                $w->whereLike('team_name', '%' . $keyword . '%')->whereOr('leader_name', 'like', '%' . $keyword . '%');
            });
        }
        $teams = $tq->order('id', 'asc')->select()->toArray();

        $r = 4;
        foreach ($teams as $i => $t) {
            $members = Db::name('hw_team_members')->where('team_id', $t['id'])->order('is_leader', 'desc')->order('id', 'asc')->select()->toArray();
            $first = true;
            foreach ($members as $m) {
                $s2->setCellValue('A' . $r, $first ? $i + 1 : '');
                $s2->setCellValue('B' . $r, $first ? $t['team_name'] : '');
                $s2->setCellValue('C' . $r, $classNames[$m['class_id']] ?? '');
                $s2->setCellValueExplicit('D' . $r, (string) $m['student_no'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $s2->setCellValue('E' . $r, $m['name'] . ($m['is_leader'] ? '（队长）' : ''));
                $first = false;
                $r++;
            }
            if (!$members) {
                $s2->setCellValue('A' . $r, $i + 1);
                $s2->setCellValue('B' . $r, $t['team_name']);
                $r++;
            }
        }
        foreach (['A' => 6, 'B' => 22, 'C' => 16, 'D' => 16, 'E' => 16] as $c => $w) {
            $s2->getColumnDimension($c)->setWidth($w);
        }

        $fileName = '翰文杯报名-' . $className . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="hanwen-signup.xlsx"; filename*=UTF-8\'\'' . rawurlencode($fileName));

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}

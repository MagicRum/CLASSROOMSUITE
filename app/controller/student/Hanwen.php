<?php
// +----------------------------------------------------------------------
// | 学生端：翰文杯报名系统
// | 算法赛（三赛道可选） + 设计赛（小队制，队长唯一）
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;

class Hanwen
{
    /** 允许的算法赛赛道 */
    const TRACKS = [
        'java'   => 'Java赛道',
        'cpp'    => 'C/C++赛道',
        'python' => 'Python赛道',
    ];

    /**
     * 报名大厅
     */
    public function index()
    {
        $stu = $_SESSION['student_user'] ?? [];
        $sid = intval($stu['id'] ?? 0);

        // 当前进入的比赛：算法赛 / 设计赛，未选择时为 null
        $event = trim((string) input('get.event', ''));
        if (!in_array($event, ['algo', 'design'], true)) {
            $event = '';
        }

        $classInfo = Db::name('classes')->where('id', intval($stu['class_id'] ?? 0))->find();

        // 我的算法赛报名
        $myTracks = Db::name('hw_algo_regs')->where('student_id', $sid)->column('track');

        // 我的设计赛队伍
        $member = Db::name('hw_team_members')->where('student_id', $sid)->find();
        $myTeam = null;
        $members = [];
        if ($member) {
            $myTeam = Db::name('hw_teams')->where('id', $member['team_id'])->find();
            if ($myTeam && intval($myTeam['leader_id']) === $sid) {
                $member['is_leader'] = 1;
            }
            $members = Db::name('hw_team_members')->where('team_id', $member['team_id'])->order('is_leader', 'desc')->order('id', 'asc')->select()->toArray();
        }

        // 全部队伍（供加入）
        $teams = Db::name('hw_teams')->order('id', 'desc')->select()->toArray();
        $classNames = Db::name('classes')->column('class_name', 'id');
        $classList = Db::name('classes')->field('id,class_name')->order('id', 'asc')->select()->toArray();
        foreach ($teams as &$t) {
            $t['member_count'] = Db::name('hw_team_members')->where('team_id', $t['id'])->count();
            $t['class_name'] = $classNames[$t['class_id']] ?? '';
        }
        unset($t);

        return view('student/hanwen/index', [
            'student'    => $stu,
            'class_name' => $classInfo['class_name'] ?? '',
            'tracks'     => self::TRACKS,
            'myTracks'   => $myTracks,
            'member'     => $member,
            'myTeam'     => $myTeam,
            'members'    => $members,
            'teams'      => $teams,
            'classList'  => $classList,
            'event'      => $event,
            'notice'     => self::notice(),
            'myTrackCount' => count($myTracks),
        ]);
    }

    /**
     * 报名须知（后台可编辑，存放于 runtime/hanwen_notice.txt）
     */
    public static function notice()
    {
        $file = runtime_path() . 'hanwen_notice.txt';
        if (is_file($file)) {
            return (string) file_get_contents($file);
        }
        return "一、报名对象：全院在籍学生，以本人教务账号报名，姓名、学号、班级不得虚填。\n"
            . "二、比赛项目：算法赛（Java / C/C++ / Python 三个赛道，可多选）、设计赛（小队参赛，队长唯一，队员人数不限）。\n"
            . "三、报名方式：在报名大厅选择比赛项目后填写/确认信息，提交即报名成功。\n"
            . "四、设计赛：创建队伍即成为队长，队员可自行加入同一支队伍；一个账号只能在一支队伍中。\n"
            . "五、报名截止后不得更改赛道或队伍，确有特殊情况请联系任课教师。\n"
            . "六、参赛须遵守比赛纪律，冒名顶替、抄袭他人作品者取消比赛资格。";
    }

    /**
     * 保存报名须知（管理员）
     */
    public static function noticeSave($content)
    {
        return file_put_contents(runtime_path() . 'hanwen_notice.txt', $content) !== false;
    }

    /**
     * 保存算法赛报名（已报名的赛道不可取消，只允许追加）
     */
    public function saveAlgo()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $stu = $_SESSION['student_user'] ?? [];
        $sid = intval($stu['id'] ?? 0);
        if (!$sid) {
            return json(['code' => 0, 'msg' => '登录已失效，请重新登录']);
        }

        $tracks = input('post.tracks/a', []);
        $tracks = array_values(array_intersect(array_keys(self::TRACKS), array_map('strval', $tracks)));

        // 报名确认后不可取消：已报名赛道强制保留，仅允许追加新赛道
        $existing = Db::name('hw_algo_regs')->where('student_id', $sid)->column('track');
        $added = array_values(array_diff($tracks, $existing));
        $allTracks = array_values(array_unique(array_merge($existing, $tracks)));

        Db::startTrans();
        try {
            foreach ($added as $tr) {
                Db::name('hw_algo_regs')->insert([
                    'student_id'  => $sid,
                    'student_no'  => (string) ($stu['student_no'] ?? ''),
                    'name'        => (string) ($stu['name'] ?? ''),
                    'class_id'    => intval($stu['class_id'] ?? 0),
                    'track'       => $tr,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['code' => 0, 'msg' => '保存失败，请刷新后重试']);
        }

        $names = array_map(function ($t) {
            return self::TRACKS[$t] ?? $t;
        }, $added);

        return json([
            'code' => 1,
            'msg'  => $added ? '已报名：' . implode('、', $names) : '已提交的赛道不可取消，本次未新增赛道',
            'data' => ['tracks' => $allTracks, 'added' => $added],
        ]);
    }

    /**
     * 创建队伍（创建者即队长）
     */
    public function createTeam()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $stu = $_SESSION['student_user'] ?? [];
        $sid = intval($stu['id'] ?? 0);
        if (!$sid) {
            return json(['code' => 0, 'msg' => '登录已失效，请重新登录']);
        }

        if (Db::name('hw_team_members')->where('student_id', $sid)->find()) {
            return json(['code' => 0, 'msg' => '你已在设计赛队伍中，请先退出原队伍']);
        }
        if (Db::name('hw_teams')->where('leader_id', $sid)->find()) {
            return json(['code' => 0, 'msg' => '你已创建过队伍，无需重复创建']);
        }

        $teamName = trim((string) input('post.team_name', ''));
        if ($teamName === '') {
            return json(['code' => 0, 'msg' => '请填写队伍名称']);
        }
        if (mb_strlen($teamName) > 30) {
            return json(['code' => 0, 'msg' => '队伍名称不能超过30个字']);
        }
        if (Db::name('hw_teams')->where('team_name', $teamName)->find()) {
            return json(['code' => 0, 'msg' => '该队伍名称已被使用，请换一个']);
        }

        Db::startTrans();
        try {
            $teamId = Db::name('hw_teams')->insertGetId([
                'team_name'   => $teamName,
                'leader_id'   => $sid,
                'leader_no'   => (string) ($stu['student_no'] ?? ''),
                'leader_name' => (string) ($stu['name'] ?? ''),
                'class_id'    => intval($stu['class_id'] ?? 0),
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            Db::name('hw_team_members')->insert([
                'team_id'     => $teamId,
                'student_id'  => $sid,
                'student_no'  => (string) ($stu['student_no'] ?? ''),
                'name'        => (string) ($stu['name'] ?? ''),
                'class_id'    => intval($stu['class_id'] ?? 0),
                'is_leader'   => 1,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['code' => 0, 'msg' => '创建失败，请刷新后重试']);
        }

        return json(['code' => 1, 'msg' => '队伍「' . $teamName . '」创建成功，你是队长']);
    }

    /**
     * 加入队伍
     */
    public function joinTeam()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $stu = $_SESSION['student_user'] ?? [];
        $sid = intval($stu['id'] ?? 0);
        if (!$sid) {
            return json(['code' => 0, 'msg' => '登录已失效，请重新登录']);
        }
        if (Db::name('hw_team_members')->where('student_id', $sid)->find()) {
            return json(['code' => 0, 'msg' => '你已在设计赛队伍中，不可重复加入']);
        }
        if (Db::name('hw_teams')->where('leader_id', $sid)->find()) {
            return json(['code' => 0, 'msg' => '你已创建队伍，不能再加入其他队伍']);
        }

        $teamId = intval(input('post.team_id', 0));
        $team = Db::name('hw_teams')->where('id', $teamId)->find();
        if (!$team) {
            return json(['code' => 0, 'msg' => '队伍不存在']);
        }
        if (intval($team['leader_id']) === $sid) {
            return json(['code' => 0, 'msg' => '这是你创建的队伍，你已是队长，无需加入']);
        }

        try {
            Db::name('hw_team_members')->insert([
                'team_id'     => $teamId,
                'student_id'  => $sid,
                'student_no'  => (string) ($stu['student_no'] ?? ''),
                'name'        => (string) ($stu['name'] ?? ''),
                'class_id'    => intval($stu['class_id'] ?? 0),
                'is_leader'   => 0,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '加入失败，请刷新后重试']);
        }

        return json(['code' => 1, 'msg' => '已加入队伍「' . $team['team_name'] . '」']);
    }

    /**
     * 退出队伍（队长退出即解散）
     */
    public function leaveTeam()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $sid = intval($_SESSION['student_user']['id'] ?? 0);
        $member = Db::name('hw_team_members')->where('student_id', $sid)->find();
        if (!$member) {
            return json(['code' => 0, 'msg' => '你还没有加入设计赛队伍']);
        }

        $team = Db::name('hw_teams')->where('id', $member['team_id'])->find();
        if (intval($member['is_leader']) === 1 || ($team && intval($team['leader_id']) === $sid)) {
            Db::startTrans();
            try {
                Db::name('hw_team_members')->where('team_id', $member['team_id'])->delete();
                Db::name('hw_teams')->where('id', $member['team_id'])->delete();
                Db::commit();
            } catch (\Throwable $e) {
                Db::rollback();
                return json(['code' => 0, 'msg' => '解散失败，请刷新后重试']);
            }
            return json(['code' => 1, 'msg' => '队伍已解散']);
        }

        Db::name('hw_team_members')->where('id', $member['id'])->delete();
        return json(['code' => 1, 'msg' => '已退出队伍']);
    }

    /**
     * 队长移除队员
     */
    public function removeMember()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $sid = intval($_SESSION['student_user']['id'] ?? 0);
        $member = Db::name('hw_team_members')->where('student_id', $sid)->find();
        if (!$member) {
            return json(['code' => 0, 'msg' => '请先创建或加入队伍']);
        }
        $team = Db::name('hw_teams')->where('id', $member['team_id'])->find();
        if (!$team || intval($team['leader_id']) !== $sid) {
            return json(['code' => 0, 'msg' => '仅队长可以移除队员']);
        }

        $memberId = intval(input('post.member_id', 0));
        $target = Db::name('hw_team_members')->where('id', $memberId)->find();
        if (!$target || intval($target['team_id']) !== intval($team['id'])) {
            return json(['code' => 0, 'msg' => '该成员不在你的队伍中']);
        }
        if (intval($target['student_id']) === $sid) {
            return json(['code' => 0, 'msg' => '队长不能被移除，如需解散请使用“退出队伍”']);
        }

        Db::name('hw_team_members')->where('id', $memberId)->delete();
        return json(['code' => 1, 'msg' => '已移除队员']);
    }

    /**
     * 队长按姓名 + 学号 + 班级添加队员
     */
    public function addMember()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $sid = intval($_SESSION['student_user']['id'] ?? 0);
        $member = Db::name('hw_team_members')->where('student_id', $sid)->find();
        if (!$member) {
            return json(['code' => 0, 'msg' => '请先创建或加入队伍']);
        }
        $team = Db::name('hw_teams')->where('id', $member['team_id'])->find();
        if (!$team || intval($team['leader_id']) !== $sid) {
            return json(['code' => 0, 'msg' => '仅队长可以添加队员']);
        }

        $name = trim((string) input('post.name', ''));
        $studentNo = trim((string) input('post.student_no', ''));
        $classId = intval(input('post.class_id', 0));
        if ($name === '' || $studentNo === '' || $classId <= 0) {
            return json(['code' => 0, 'msg' => '请完整填写姓名、学号和班级']);
        }

        $target = Db::name('students')->where('student_no', $studentNo)->find();
        if (!$target) {
            return json(['code' => 0, 'msg' => '未找到学号「' . $studentNo . '」对应的学生']);
        }
        if ($target['name'] !== $name || intval($target['class_id']) !== $classId) {
            return json(['code' => 0, 'msg' => '姓名或班级与学号不匹配，请核对']);
        }
        if (intval($target['id']) === $sid) {
            return json(['code' => 0, 'msg' => '你本人已经是队长，无需添加']);
        }
        if (Db::name('hw_team_members')->where('student_id', $target['id'])->find()) {
            return json(['code' => 0, 'msg' => '该学生已在队伍中']);
        }
        if (Db::name('hw_teams')->where('leader_id', $target['id'])->find()) {
            return json(['code' => 0, 'msg' => '该学生是其他队伍的队长，不能作为队员加入']);
        }

        try {
            Db::name('hw_team_members')->insert([
                'team_id'     => $team['id'],
                'student_id'  => $target['id'],
                'student_no'  => $target['student_no'],
                'name'        => $target['name'],
                'class_id'    => $target['class_id'],
                'is_leader'   => 0,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '添加失败，请刷新后重试']);
        }

        return json(['code' => 1, 'msg' => '已添加队员「' . $target['name'] . '」']);
    }

    /**
     * 队长修改队名
     */
    public function renameTeam()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $sid = intval($_SESSION['student_user']['id'] ?? 0);
        $member = Db::name('hw_team_members')->where('student_id', $sid)->find();
        if (!$member) {
            return json(['code' => 0, 'msg' => '请先创建或加入队伍']);
        }
        $team = Db::name('hw_teams')->where('id', $member['team_id'])->find();
        if (!$team || intval($team['leader_id']) !== $sid) {
            return json(['code' => 0, 'msg' => '仅队长可以修改队名']);
        }

        $teamName = trim((string) input('post.team_name', ''));
        if ($teamName === '') {
            return json(['code' => 0, 'msg' => '请输入队伍名称']);
        }
        if (mb_strlen($teamName) > 30) {
            return json(['code' => 0, 'msg' => '队伍名称不能超过 30 个字']);
        }
        if ($teamName === $team['team_name']) {
            return json(['code' => 1, 'msg' => '队名未变化']);
        }
        if (Db::name('hw_teams')->where('team_name', $teamName)->where('id', '<>', $team['id'])->find()) {
            return json(['code' => 0, 'msg' => '该队名已被使用，请换一个']);
        }

        Db::name('hw_teams')->where('id', $team['id'])->update(['team_name' => $teamName]);
        return json(['code' => 1, 'msg' => '队名已修改为「' . $teamName . '」']);
    }
}

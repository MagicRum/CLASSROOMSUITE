<?php
// +----------------------------------------------------------------------
// | 学生端：过程留痕（AI 使用声明 / 自评与互评）
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;

class Reform
{
    private function student()
    {
        return $_SESSION['student_user'] ?? [];
    }

    public function index()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $mine = [];
        foreach (reform_store_read('ai_declarations') as $r) {
            if ((string)($r['student_no'] ?? '') === $no) {
                $mine[] = $r;
            }
        }
        $mine = array_reverse($mine);
        $eval = null;
        foreach (reform_store_read('multieval') as $r) {
            if ((string)($r['student_no'] ?? '') === $no) {
                $eval = $r;
                break;
            }
        }
        $class = Db::name('classes')->where('id', (int)($stu['class_id'] ?? 0))->find();
        return view('student/reform/index', [
            'mine' => $mine,
            'eval' => $eval,
            'className' => $class['class_name'] ?? '',
        ]);
    }

    public function aiSubmit()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $stuNo = (string)($stu['student_no'] ?? '');
        if ($stuNo === '') {
            return json(['code' => 0, 'msg' => '登录状态已失效']);
        }
        $task = trim((string)input('post.task', ''));
        $purpose = trim((string)input('post.purpose', ''));
        $verify = trim((string)input('post.verify_basis', ''));
        if ($task === '' || $purpose === '' || $verify === '') {
            return json(['code' => 0, 'msg' => '任务、用途与验证依据不能为空']);
        }
        $class = Db::name('classes')->where('id', (int)($stu['class_id'] ?? 0))->find();
        $rows = reform_store_read('ai_declarations');
        $max = 0;
        foreach ($rows as $r) {
            $max = max($max, (int)($r['id'] ?? 0));
        }
        $rows[] = [
            'id' => $max + 1,
            'student_no' => $stuNo,
            'name' => (string)($stu['name'] ?? ''),
            'class_name' => $class['class_name'] ?? '',
            'task' => $task,
            'tool' => trim((string)input('post.tool', '')),
            'version' => trim((string)input('post.version', '')),
            'purpose' => $purpose,
            'prompts' => trim((string)input('post.prompts', '')),
            'adoption' => trim((string)input('post.adoption', '修改采纳')),
            'verify_basis' => $verify,
            'status' => '待核验',
            'teacher_note' => '',
            'declared_at' => date('Y-m-d H:i'),
        ];
        reform_store_write('ai_declarations', $rows);
        return json(['code' => 1, 'msg' => 'AI 使用声明已提交，等待教师核验']);
    }

    public function evalSubmit()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $stuNo = (string)($stu['student_no'] ?? '');
        if ($stuNo === '') {
            return json(['code' => 0, 'msg' => '登录状态已失效']);
        }
        $self = (float)input('post.self', -1);
        $peer = (float)input('post.peer', -1);
        $peerName = trim((string)input('post.peer_name', ''));
        if ($self < 0 || $self > 100 || $peer < 0 || $peer > 100) {
            return json(['code' => 0, 'msg' => '自评与互评分数需在 0—100 之间']);
        }
        if ($peerName === '') {
            return json(['code' => 0, 'msg' => '请填写互评对象']);
        }
        $rows = reform_store_read('multieval');
        $done = false;
        foreach ($rows as &$row) {
            if ((string)($row['student_no'] ?? '') === $stuNo) {
                $row['self'] = $self;
                $row['peer'] = $peer;
                $row['peer_name'] = $peerName;
                $row['note'] = trim((string)input('post.note', ''));
                $row['submitted_at'] = date('Y-m-d H:i');
                $done = true;
                break;
            }
        }
        unset($row);
        if (!$done) {
            $max = 0;
            foreach ($rows as $r) {
                $max = max($max, (int)($r['id'] ?? 0));
            }
            $rows[] = [
                'id' => $max + 1,
                'student_no' => $stuNo,
                'name' => (string)($stu['name'] ?? ''),
                'self' => $self,
                'peer' => $peer,
                'peer_name' => $peerName,
                'teacher' => 0,
                'system' => 0,
                'note' => trim((string)input('post.note', '')),
                'submitted_at' => date('Y-m-d H:i'),
            ];
        }
        reform_store_write('multieval', $rows);
        return json(['code' => 1, 'msg' => '自评与互评已提交']);
    }
}

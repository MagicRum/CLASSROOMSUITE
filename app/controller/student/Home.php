<?php
// +----------------------------------------------------------------------
// | 学生端：我的首页（三模块入口）
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;

class Home
{
    public function index()
    {
        $stu = $_SESSION['student_user'] ?? [];
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();

        $kp = Db::query('SELECT ROUND(AVG(score),1) AS avg, COUNT(*) AS n FROM cs_kp_score WHERE student_no = ?', [$no]);
        $avg = (float)($kp[0]['avg'] ?? 0);
        $tasks = (int)Db::name('score_task')->where('student_no', $no)->count();
        $pending = (int)Db::name('score_task')->where('student_no', $no)->where('status', '待复核')->count();
        $assignments = (int)Db::name('cloud_assignment')->where('class_id', $classId)->count();
        $submitted = (int)Db::name('cloud_submission')->where('student_no', $no)->count();

        return view('student/home/index', [
            'student' => $stu,
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'avg' => $avg,
            'taskCount' => $tasks, 'pendingTasks' => $pending,
            'assignmentCount' => $assignments, 'submittedCount' => $submitted,
        ]);
    }
}

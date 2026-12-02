<?php
// +----------------------------------------------------------------------
// | 学生端：我的评分
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;

class Score
{
    public function index()
    {
        $no = (string)($_SESSION['student_user']['student_no'] ?? '');
        $tasks = Db::name('score_task')->where('student_no', $no)->order('id', 'desc')->select()->toArray();
        $reviewed = 0;
        $avg = 0;
        $n = 0;
        foreach ($tasks as $t) {
            if ($t['status'] === '已复核') {
                $reviewed++;
            }
            if ($t['final_score'] !== null && $t['final_score'] !== '') {
                $avg += (float)$t['final_score'];
                $n++;
            }
        }
        return view('student/score/index', [
            'student' => $_SESSION['student_user'] ?? [],
            'tasks' => $tasks,
            'reviewed' => $reviewed,
            'avg' => $n ? round($avg / $n, 1) : 0,
        ]);
    }

    public function detail()
    {
        $no = (string)($_SESSION['student_user']['student_no'] ?? '');
        $id = (int)input('get.id', 0);
        $task = Db::name('score_task')->where('id', $id)->where('student_no', $no)->find();
        if (!$task) {
            return redirect('/student/score');
        }
        $items = Db::name('score_item')->where('task_id', $id)->order('id')->select()->toArray();
        return view('student/score/detail', [
            'task' => $task,
            'items' => $items,
        ]);
    }
}

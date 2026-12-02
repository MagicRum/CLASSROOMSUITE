<?php
// +----------------------------------------------------------------------
// | 自动化评分系统
// | 规则初评 + 教师复核 + 评分留痕 + 人机一致率
// +----------------------------------------------------------------------

namespace app\controller\admin;

use think\facade\Db;
use app\service\AiService;
use app\service\ScoreEngine;

class Score extends Base
{
    public function index()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        $type = (string)input('get.type', '');
        $status = (string)input('get.status', '');
        $where = 't.class_id = ?';
        $bind = [$classId];
        if (in_array($type, ['report', 'code'], true)) {
            $where .= ' AND t.type = ?';
            $bind[] = $type;
        }
        if (in_array($status, ['待复核', '已复核'], true)) {
            $where .= ' AND t.status = ?';
            $bind[] = $status;
        }
        $tasks = Db::query('SELECT t.*, s.name AS student_name FROM cs_score_task t
            LEFT JOIN cs_students s ON s.student_no = t.student_no
            WHERE ' . $where . ' ORDER BY t.id DESC LIMIT 80', $bind);

        $total = (int)Db::name('score_task')->where('class_id', $classId)->count();
        $reviewed = (int)Db::name('score_task')->where('class_id', $classId)->where('status', '已复核')->count();
        $consistent = (int)Db::name('score_task')->where('class_id', $classId)->where('consistent', 1)->count();
        $avgAuto = (float)Db::name('score_task')->where('class_id', $classId)->avg('auto_score');

        return view('admin/score/index', array_merge($scope, [
            'tasks' => $tasks,
            'type' => $type, 'status' => $status,
            'total' => $total, 'reviewed' => $reviewed,
            'rate' => $reviewed ? round($consistent / $reviewed * 100, 1) : 0,
            'avgAuto' => round($avgAuto, 1),
            'aiEnabled' => AiService::enabled(),
        ]));
    }

    public function create()
    {
        $scope = $this->classScope();
        $students = Db::query('SELECT s.student_no, s.name, s.class_id, c.class_name FROM cs_students s
            LEFT JOIN cs_classes c ON c.id = s.class_id WHERE s.class_id = ? ORDER BY s.student_no', [$scope['classId']]);
        return view('admin/score/create', array_merge($scope, ['students' => $students]));
    }

    public function save()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $type = input('post.type', 'report') === 'code' ? 'code' : 'report';
        $no = trim((string)input('post.student_no', ''));
        $content = trim((string)input('post.content', ''));
        $title = trim((string)input('post.title', ''));
        if ($no === '' || $content === '') {
            return $this->error('请选择学生并粘贴待评内容');
        }
        $student = Db::name('students')->where('student_no', $no)->find();
        if (!$student) {
            return $this->error('学生不存在');
        }
        if ($title === '') {
            $title = ($type === 'code' ? '代码作业' : '测试报告') . ' - ' . $student['name'];
        }
        $res = $type === 'code' ? ScoreEngine::evaluateCode($content) : ScoreEngine::evaluateReport($content);
        Db::startTrans();
        try {
            $taskId = Db::name('score_task')->insertGetId([
                'title' => $title, 'type' => $type, 'student_no' => $no,
                'class_id' => (int)$student['class_id'],
                'file_name' => trim((string)input('post.file_name', '')),
                'content' => $content, 'auto_score' => $res['total'],
                'status' => '待复核', 'create_time' => date('Y-m-d H:i:s'),
            ]);
            foreach ($res['items'] as $it) {
                Db::name('score_item')->insert([
                    'task_id' => $taskId, 'item' => $it['item'],
                    'max_score' => $it['max_score'], 'score' => $it['score'], 'detail' => $it['detail'],
                ]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->error('保存失败：' . $e->getMessage());
        }
        return $this->success('初评完成，得分 ' . $res['total'], null, '/admin/score/detail?id=' . $taskId);
    }

    public function detail()
    {
        $id = (int)input('get.id', 0);
        $task = Db::name('score_task')->where('id', $id)->find();
        if (!$task) {
            return redirect('/admin/score');
        }
        $student = Db::name('students')->where('student_no', $task['student_no'])->find();
        $items = Db::name('score_item')->where('task_id', $id)->order('id')->select()->toArray();
        return view('admin/score/detail', [
            'task' => $task, 'items' => $items,
            'student' => $student,
            'advice' => AiService::localScoreNote($items, (float)$task['auto_score']),
            'aiEnabled' => AiService::enabled(),
        ]);
    }

    public function review()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $teacher = (float)input('post.teacher_score', -1);
        if ($teacher < 0 || $teacher > 100) {
            return $this->error('教师评分需在 0-100 之间');
        }
        $task = Db::name('score_task')->where('id', $id)->find();
        if (!$task) {
            return $this->error('任务不存在');
        }
        $consistent = ScoreEngine::consistent($task['auto_score'], $teacher);
        $note = trim((string)input('post.review_note', ''));
        Db::name('score_task')->where('id', $id)->update([
            'teacher_score' => round($teacher, 1),
            'final_score' => round($teacher, 1),
            'consistent' => $consistent,
            'reviewer' => $_SESSION['admin_user']['real_name'] ?? '管理员',
            'review_note' => $note,
            'status' => '已复核',
            'review_time' => date('Y-m-d H:i:s'),
        ]);
        // 学生端提交的作业：把复核成绩回写到云平台提交记录
        if (preg_match('/^cloud_submission:(\d+)$/', (string)$task['file_name'], $m)) {
            Db::name('cloud_submission')->where('id', (int)$m[1])->update([
                'score' => round($teacher, 1),
                'comment' => $note,
                'grade_time' => date('Y-m-d H:i:s'),
            ]);
        }
        return $this->success('复核完成，人机' . ($consistent ? '一致' : '存在分歧（已留痕）'));
    }

    public function advice()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $task = Db::name('score_task')->where('id', $id)->find();
        if (!$task) {
            return $this->error('任务不存在');
        }
        $items = Db::name('score_item')->where('task_id', $id)->select()->toArray();
        if (AiService::enabled()) {
            $prompt = '以下是一份' . ($task['type'] === 'code' ? '代码作业' : '测试报告')
                . '的规则初评结果：总分 ' . $task['auto_score'] . '，明细：'
                . json_encode($items, JSON_UNESCAPED_UNICODE) . '。请用 120 字以内说明主要失分点和改进建议，语气平实。';
            $text = AiService::chat('你是软件测试课程的评分助手，只做初筛说明，不替代教师。', $prompt);
            if ($text) {
                return $this->success('已生成', ['text' => $text, 'source' => 'llm']);
            }
        }
        return $this->success('已生成', [
            'text' => AiService::localScoreNote($items, (float)$task['auto_score']), 'source' => 'local',
        ]);
    }

    public function delete()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        Db::name('score_item')->where('task_id', $id)->delete();
        Db::name('score_task')->where('id', $id)->delete();
        return $this->success('已删除');
    }
}

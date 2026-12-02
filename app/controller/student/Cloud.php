<?php
// +----------------------------------------------------------------------
// | 学生端：课程教学云平台
// +----------------------------------------------------------------------

namespace app\controller\student;

use think\facade\Db;
use app\service\ScoreEngine;

class Cloud
{
    private function student()
    {
        return $_SESSION['student_user'] ?? [];
    }

    // 学生端行为写入云平台日志，教师端“最近动态”即时可见
    private function log($studentNo, $action, $target, $minutes = 0)
    {
        Db::name('cloud_log')->insert([
            'student_no' => $studentNo,
            'action' => $action,
            'target' => $target,
            'minutes' => $minutes,
            'create_time' => date('Y-m-d H:i:s'),
        ]);
    }

    public function index()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();

        $resources = Db::name('cloud_resource')->where('class_id', $classId)->order('week')->select()->toArray();
        $quizzes = Db::name('cloud_quiz')->where('class_id', $classId)->order('week')->select()->toArray();
        $assignments = Db::name('cloud_assignment')->where('class_id', $classId)->order('week')->select()->toArray();
        $sessions = Db::name('cloud_session')->where('class_id', $classId)->order('id', 'desc')->select()->toArray();

        $quizSubs = [];
        foreach (Db::name('cloud_quiz_submit')->where('student_no', $no)->select()->toArray() as $r) {
            $quizSubs[(int)$r['quiz_id']] = $r;
        }
        $subs = [];
        foreach (Db::name('cloud_submission')->where('student_no', $no)->select()->toArray() as $r) {
            $subs[(int)$r['assignment_id']] = $r;
        }
        $resp = [];
        foreach (Db::name('cloud_response')->where('student_no', $no)->select()->toArray() as $r) {
            $resp[(int)$r['session_id']] = $r;
        }

        return view('student/cloud/index', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'resources' => $resources, 'quizzes' => $quizzes, 'assignments' => $assignments,
            'sessions' => $sessions, 'quizSubs' => $quizSubs, 'subs' => $subs, 'resp' => $resp,
        ]);
    }

    public function pre()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $resources = Db::name('cloud_resource')->where('class_id', $classId)->order('week')->select()->toArray();
        $quizzes = Db::name('cloud_quiz')->where('class_id', $classId)->order('week')->select()->toArray();
        $quizSubs = [];
        foreach (Db::name('cloud_quiz_submit')->where('student_no', $no)->select()->toArray() as $r) {
            $quizSubs[(int)$r['quiz_id']] = $r;
        }
        return view('student/cloud/pre', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'resources' => $resources, 'quizzes' => $quizzes, 'quizSubs' => $quizSubs,
        ]);
    }

    public function classRoom()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $sessions = Db::name('cloud_session')->where('class_id', $classId)->order('id', 'desc')->select()->toArray();
        $resp = [];
        foreach (Db::name('cloud_response')->where('student_no', $no)->select()->toArray() as $r) {
            $resp[(int)$r['session_id']] = $r;
        }
        return view('student/cloud/class', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'sessions' => $sessions, 'resp' => $resp,
        ]);
    }

    public function post()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $assignments = Db::name('cloud_assignment')->where('class_id', $classId)->order('week')->select()->toArray();
        $subs = [];
        foreach (Db::name('cloud_submission')->where('student_no', $no)->select()->toArray() as $r) {
            $subs[(int)$r['assignment_id']] = $r;
        }
        return view('student/cloud/post', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'assignments' => $assignments, 'subs' => $subs,
        ]);
    }

    public function quizzes()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $quizzes = Db::name('cloud_quiz')->where('class_id', $classId)->order('week')->select()->toArray();
        $subs = [];
        foreach (Db::name('cloud_quiz_submit')->where('student_no', $no)->select()->toArray() as $r) {
            $subs[(int)$r['quiz_id']] = $r;
        }
        $done = 0;
        $sum = 0;
        foreach ($quizzes as $q) {
            if (isset($subs[(int)$q['id']])) {
                $done++;
                $sum += (float)$subs[(int)$q['id']]['score'];
            }
        }
        return view('student/cloud/quizzes', [
            'className' => $class['class_name'] ?? '',
            'quizzes' => $quizzes, 'subs' => $subs,
            'done' => $done, 'pending' => count($quizzes) - $done,
            'avg' => $done ? round($sum / $done, 1) : 0,
        ]);
    }

    public function quiz()
    {
        $stu = $this->student();
        $id = (int)input('get.id', 0);
        $quiz = Db::name('cloud_quiz')->where('id', $id)->find();
        if (!$quiz || (int)$quiz['class_id'] !== (int)($stu['class_id'] ?? 0)) {
            return redirect('/student/cloud');
        }
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$quiz['question_ids']))));
        $questions = [];
        if ($ids) {
            // 仅展示单选题
            $rows = Db::name('questions')->whereIn('id', $ids)->where('question_type', 1)->select()->toArray();
            $map = [];
            foreach ($rows as $r) {
                $map[(int)$r['id']] = $r;
            }
            foreach ($ids as $qid) {
                if (isset($map[$qid])) {
                    $questions[] = $map[$qid];
                }
            }
        }
        $submit = Db::name('cloud_quiz_submit')->where('quiz_id', $id)
            ->where('student_no', (string)($stu['student_no'] ?? ''))->find();
        $answers = $submit ? json_decode((string)$submit['answers'], true) : [];
        $deadline = trim((string)($quiz['deadline'] ?? ''));
        return view('student/cloud/quiz', [
            'quiz' => $quiz, 'questions' => $questions, 'submit' => $submit,
            'answers' => is_array($answers) ? $answers : [],
            'expired' => $deadline !== '' && strtotime($deadline) !== false && time() > strtotime($deadline),
        ]);
    }

    public function quizSubmit()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $id = (int)input('post.quiz_id', 0);
        $quiz = Db::name('cloud_quiz')->where('id', $id)->find();
        if (!$quiz || (int)$quiz['class_id'] !== (int)($stu['class_id'] ?? 0)) {
            return json(['code' => 0, 'msg' => '测验不存在']);
        }
        $deadline = trim((string)($quiz['deadline'] ?? ''));
        if ($deadline !== '' && strtotime($deadline) !== false && time() > strtotime($deadline)) {
            return json(['code' => 0, 'msg' => '该测验已截止，不能再提交']);
        }
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$quiz['question_ids']))));
        // 判分只针对单选题，其他题型不参与
        $rows = $ids ? Db::name('questions')->whereIn('id', $ids)->where('question_type', 1)->select()->toArray() : [];
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['id']] = $r;
        }
        $ids = array_values(array_filter($ids, function ($qid) use ($map) {
            return isset($map[$qid]);
        }));
        if (!$ids) {
            return json(['code' => 0, 'msg' => '该测验暂无可用题目']);
        }
        $inputAnswers = input('post.answers/a', []);
        $answers = [];
        $correct = 0;
        foreach ($ids as $qid) {
            $a = strtoupper(trim((string)($inputAnswers[$qid] ?? $inputAnswers[(string)$qid] ?? '')));
            if ($a === '') {
                return json(['code' => 0, 'msg' => '还有题目未作答']);
            }
            $answers[$qid] = $a;
            if (isset($map[$qid]) && $a === strtoupper((string)$map[$qid]['correct_answer'])) {
                $correct++;
            }
        }
        $score = $ids ? round($correct / count($ids) * 100, 1) : 0;
        $exists = Db::name('cloud_quiz_submit')->where('quiz_id', $id)->where('student_no', $no)->find();
        $data = [
            'quiz_id' => $id, 'student_no' => $no,
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'score' => $score, 'submit_time' => date('Y-m-d H:i:s'),
        ];
        if ($exists) {
            Db::name('cloud_quiz_submit')->where('id', $exists['id'])->update($data);
        } else {
            Db::name('cloud_quiz_submit')->insert($data);
        }
        $this->log($no, '提交预习测验', '第' . $quiz['week'] . '周测验：' . $quiz['title'], 20);
        return json(['code' => 1, 'msg' => '已提交，得分 ' . $score, 'url' => '/student/cloud']);
    }

    public function answer()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $id = (int)input('post.session_id', 0);
        $answer = strtoupper(trim((string)input('post.answer', '')));
        $session = Db::name('cloud_session')->where('id', $id)->find();
        if (!$session || (int)$session['class_id'] !== (int)($stu['class_id'] ?? 0)) {
            return json(['code' => 0, 'msg' => '课堂不存在']);
        }
        if ($session['status'] !== '进行中') {
            return json(['code' => 0, 'msg' => '该课堂已结束']);
        }
        if (!in_array($answer, ['A', 'B', 'C', 'D'], true)) {
            return json(['code' => 0, 'msg' => '请选择答案']);
        }
        $exists = Db::name('cloud_response')->where('session_id', $id)->where('student_no', $no)->find();
        $data = [
            'session_id' => $id, 'student_no' => $no, 'answer' => $answer,
            'is_correct' => $answer === strtoupper((string)$session['answer']) ? 1 : 0,
            'response_ms' => 0, 'create_time' => date('Y-m-d H:i:s'),
        ];
        if ($exists) {
            Db::name('cloud_response')->where('id', $exists['id'])->update($data);
        } else {
            Db::name('cloud_response')->insert($data);
        }
        $this->log($no, '课堂答题', $session['title'], 5);
        return json(['code' => 1, 'msg' => '已提交']);
    }

    public function submitAssignment()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $id = (int)input('post.assignment_id', 0);
        $content = trim((string)input('post.content', ''));
        $assignment = Db::name('cloud_assignment')->where('id', $id)->find();
        if (!$assignment || (int)$assignment['class_id'] !== (int)($stu['class_id'] ?? 0)) {
            return json(['code' => 0, 'msg' => '作业不存在']);
        }
        $deadline = trim((string)($assignment['deadline'] ?? ''));
        if ($deadline !== '' && strtotime($deadline) !== false && time() > strtotime($deadline)) {
            return json(['code' => 0, 'msg' => '该作业已截止，不能再提交']);
        }
        if ($content === '') {
            return json(['code' => 0, 'msg' => '提交内容不能为空']);
        }
        $exists = Db::name('cloud_submission')->where('assignment_id', $id)->where('student_no', $no)->find();
        if ($exists && $exists['score'] !== null && $exists['score'] !== '') {
            return json(['code' => 0, 'msg' => '该作业已批改，不能再次提交']);
        }
        $data = [
            'assignment_id' => $id, 'student_no' => $no, 'content' => $content,
            'submit_time' => date('Y-m-d H:i:s'),
        ];
        if ($exists) {
            $subId = (int)$exists['id'];
            Db::name('cloud_submission')->where('id', $subId)->update($data);
        } else {
            $subId = (int)Db::name('cloud_submission')->insertGetId($data);
        }
        $this->log($no, '提交作业', $assignment['title'], 30);

        // 学生提交后自动生成评分任务，教师可在「自动化评分」直接复核
        try {
            $this->pushScoreTask($no, (int)($stu['class_id'] ?? 0), $assignment, $content, $subId);
        } catch (\Throwable $e) {
            // 评分任务生成失败不影响作业提交
        }
        return json(['code' => 1, 'msg' => '作业已提交，已进入教师评分队列']);
    }

    /**
     * 将学生提交同步为评分任务（规则初评 + 待教师复核）
     */
    private function pushScoreTask($studentNo, $classId, array $assignment, $content, $submissionId)
    {
        $mark = 'cloud_submission:' . (int)$submissionId;
        $res = ScoreEngine::evaluateReport($content);
        $data = [
            'title'     => '学生提交 · ' . $assignment['title'],
            'type'      => 'report',
            'student_no' => $studentNo,
            'class_id'  => $classId,
            'file_name' => $mark,
            'content'   => $content,
            'auto_score' => $res['total'],
            'teacher_score' => null,
            'final_score' => null,
            'consistent' => null,
            'reviewer' => null,
            'review_note' => null,
            'review_time' => null,
            'status'    => '待复核',
            'create_time' => date('Y-m-d H:i:s'),
        ];
        $task = Db::name('score_task')->where('file_name', $mark)
            ->where('student_no', $studentNo)->find();
        if ($task) {
            $taskId = (int)$task['id'];
            Db::name('score_task')->where('id', $taskId)->update($data);
            Db::name('score_item')->where('task_id', $taskId)->delete();
        } else {
            $taskId = (int)Db::name('score_task')->insertGetId($data);
        }
        foreach ($res['items'] as $it) {
            Db::name('score_item')->insert([
                'task_id'   => $taskId,
                'item'      => $it['item'],
                'max_score' => $it['max_score'],
                'score'     => $it['score'],
                'detail'    => $it['detail'],
            ]);
        }
    }

    // ---------- 讨论 ----------
    public function discuss()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $topics = [];
        foreach (reform_store_read('cloud_discussions') as $t) {
            if ((int)($t['class_id'] ?? 0) !== $classId) {
                continue;
            }
            $t['replied'] = false;
            foreach (($t['replies'] ?? []) as $r) {
                if (($r['student_no'] ?? '') === $no) {
                    $t['replied'] = true;
                    break;
                }
            }
            $topics[] = $t;
        }
        return view('student/cloud/discuss', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'topics' => array_reverse($topics),
        ]);
    }

    public function discussReply()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $name = (string)($stu['name'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $id = (int)input('post.id', 0);
        $content = trim((string)input('post.content', ''));
        if ($content === '') {
            return json(['code' => 0, 'msg' => '回复内容不能为空']);
        }
        $rows = reform_store_read('cloud_discussions');
        $title = '';
        $ok = false;
        foreach ($rows as &$t) {
            if ((int)($t['id'] ?? 0) === $id && (int)($t['class_id'] ?? 0) === $classId) {
                $t['replies'] = $t['replies'] ?? [];
                foreach ($t['replies'] as $r) {
                    if (($r['student_no'] ?? '') === $no) {
                        return json(['code' => 0, 'msg' => '你已参与该讨论']);
                    }
                }
                $t['replies'][] = [
                    'student_no' => $no, 'name' => $name,
                    'content' => $content, 'created_at' => date('Y-m-d H:i'),
                ];
                $title = (string)($t['title'] ?? '');
                $ok = true;
                break;
            }
        }
        unset($t);
        if (!$ok) {
            return json(['code' => 0, 'msg' => '讨论不存在']);
        }
        reform_store_write('cloud_discussions', $rows);
        $this->log($no, '参与讨论', '讨论：' . $title, 10);
        return json(['code' => 1, 'msg' => '回复已发布']);
    }

    // ---------- 签到 ----------
    public function checkin()
    {
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $class = Db::name('classes')->where('id', $classId)->find();
        $items = [];
        foreach (reform_store_read('cloud_checkins') as $c) {
            if ((int)($c['class_id'] ?? 0) !== $classId) {
                continue;
            }
            $end = strtotime((string)$c['start']) + (int)$c['duration_min'] * 60;
            $c['active'] = $end > time();
            $c['signed'] = false;
            foreach (($c['records'] ?? []) as $r) {
                if (($r['student_no'] ?? '') === $no) {
                    $c['signed'] = true;
                    break;
                }
            }
            $c['signed_count'] = count($c['records'] ?? []);
            $items[] = $c;
        }
        return view('student/cloud/checkin', [
            'className' => $class['class_name'] ?? '',
            'classRemark' => $class['remark'] ?? '',
            'items' => array_reverse($items),
        ]);
    }

    public function checkinSign()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $stu = $this->student();
        $no = (string)($stu['student_no'] ?? '');
        $name = (string)($stu['name'] ?? '');
        $classId = (int)($stu['class_id'] ?? 0);
        $id = (int)input('post.id', 0);
        $rows = reform_store_read('cloud_checkins');
        $title = '';
        $ok = false;
        foreach ($rows as &$c) {
            if ((int)($c['id'] ?? 0) === $id && (int)($c['class_id'] ?? 0) === $classId) {
                $end = strtotime((string)$c['start']) + (int)$c['duration_min'] * 60;
                if ($end <= time()) {
                    return json(['code' => 0, 'msg' => '该签到已结束']);
                }
                $c['records'] = $c['records'] ?? [];
                foreach ($c['records'] as $r) {
                    if (($r['student_no'] ?? '') === $no) {
                        return json(['code' => 0, 'msg' => '你已签到']);
                    }
                }
                $c['records'][] = [
                    'student_no' => $no, 'name' => $name,
                    'time' => date('Y-m-d H:i:s'),
                ];
                $title = (string)($c['title'] ?? '');
                $ok = true;
                break;
            }
        }
        unset($c);
        if (!$ok) {
            return json(['code' => 0, 'msg' => '签到不存在']);
        }
        reform_store_write('cloud_checkins', $rows);
        $this->log($no, '课堂签到', '签到：' . $title, 0);
        return json(['code' => 1, 'msg' => '签到成功']);
    }

    /**
     * 课堂互动实时状态：学生端轮询，老师发起后无需手动刷新
     */
    public function live()
    {
        $stu = $this->student();
        $classId = (int)($stu['class_id'] ?? 0);
        $rows = Db::name('cloud_session')->where('class_id', $classId)
            ->where('status', '进行中')->field('id,title')->order('id', 'desc')->select()->toArray();
        return json(['code' => 1, 'active' => $rows]);
    }
}

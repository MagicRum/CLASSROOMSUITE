<?php
// +----------------------------------------------------------------------
// | 课程教学云平台
// | 课前：资源发布 / 预习测验；课中：课堂答题；课后：作业与实验报告
// | 过程性考核按 40% 权重汇总
// +----------------------------------------------------------------------

namespace app\controller\admin;

use think\facade\Db;

class Cloud extends Base
{
    public function index()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/index', array_merge($scope, ['classId' => 0]));
        }
        $resources = Db::name('cloud_resource')->where('class_id', $classId)->order('week')->select()->toArray();
        $quizzes = Db::query('SELECT q.*, (SELECT COUNT(*) FROM cs_cloud_quiz_submit s WHERE s.quiz_id = q.id) AS submits,
            (SELECT ROUND(AVG(s.score),1) FROM cs_cloud_quiz_submit s WHERE s.quiz_id = q.id) AS avg_score
            FROM cs_cloud_quiz q WHERE q.class_id = ? ORDER BY q.week', [$classId]);
        $assignments = Db::query('SELECT a.*,
            (SELECT COUNT(*) FROM cs_cloud_submission s WHERE s.assignment_id = a.id) AS submits,
            (SELECT COUNT(*) FROM cs_cloud_submission s WHERE s.assignment_id = a.id AND s.score IS NULL) AS pending,
            (SELECT ROUND(AVG(s.score),1) FROM cs_cloud_submission s WHERE s.assignment_id = a.id AND s.score IS NOT NULL) AS avg_score
            FROM cs_cloud_assignment a WHERE a.class_id = ? ORDER BY a.week', [$classId]);
        $sessions = Db::query('SELECT s.*, (SELECT COUNT(*) FROM cs_cloud_response r WHERE r.session_id = s.id) AS responses,
            (SELECT ROUND(AVG(r.is_correct)*100,1) FROM cs_cloud_response r WHERE r.session_id = s.id) AS acc
            FROM cs_cloud_session s WHERE s.class_id = ? ORDER BY s.id DESC', [$classId]);
        $logs = Db::query('SELECT l.*, s.name FROM cs_cloud_log l
            LEFT JOIN cs_students s ON s.student_no = l.student_no
            WHERE s.class_id = ? ORDER BY l.id DESC LIMIT 10', [$classId]);
        // 预习测验仅支持单选题，避免多选/判断等题型混入导致作答与判分异常
        $questions = Db::name('questions')->field('id,title,question_type')
            ->where('question_type', 1)->order('id')->select()->toArray();

        // 讨论 / 签到 / 待批改：与课程教学云平台各环节页面共用同一份数据
        $discussionCount = 0;
        $replyCount = 0;
        foreach (reform_store_read('cloud_discussions') as $t) {
            if ((int)($t['class_id'] ?? 0) === (int)$classId) {
                $discussionCount++;
                $replyCount += count($t['replies'] ?? []);
            }
        }
        $checkinCount = 0;
        $checkinActive = 0;
        $signCount = 0;
        foreach (reform_store_read('cloud_checkins') as $c) {
            if ((int)($c['class_id'] ?? 0) !== (int)$classId) {
                continue;
            }
            $checkinCount++;
            if (strtotime((string)$c['start']) + (int)$c['duration_min'] * 60 > time()) {
                $checkinActive++;
            }
            $signCount += count($c['records'] ?? []);
        }
        $pendingGrade = (int)Db::query('SELECT COUNT(*) AS n FROM cs_cloud_submission s
            JOIN cs_cloud_assignment a ON a.id = s.assignment_id
            WHERE a.class_id = ? AND s.score IS NULL', [$classId])[0]['n'];

        $tierSummary = $this->tierSummary($classId);

        return view('admin/cloud/index', array_merge($scope, [
            'resources' => $resources, 'quizzes' => $quizzes,
            'assignments' => $assignments, 'sessions' => $sessions, 'logs' => $logs,
            'questions' => $questions,
            'discussionCount' => $discussionCount, 'replyCount' => $replyCount,
            'checkinCount' => $checkinCount, 'checkinActive' => $checkinActive,
            'signCount' => $signCount, 'pendingGrade' => $pendingGrade,
            'tier' => $tierSummary,
        ]));
    }

    public function pre()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/pre', array_merge($scope, [
                'classId' => 0, 'resources' => [],
            ]));
        }
        $resources = Db::name('cloud_resource')->where('class_id', $classId)->order('week')->select()->toArray();
        return view('admin/cloud/pre', array_merge($scope, [
            'resources' => $resources,
        ]));
    }

    public function quiz()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/quiz', array_merge($scope, [
                'classId' => 0, 'quizzes' => [], 'questions' => [],
            ]));
        }
        $quizzes = Db::query('SELECT q.*, (SELECT COUNT(*) FROM cs_cloud_quiz_submit s WHERE s.quiz_id = q.id) AS submits,
            (SELECT ROUND(AVG(s.score),1) FROM cs_cloud_quiz_submit s WHERE s.quiz_id = q.id) AS avg_score
            FROM cs_cloud_quiz q WHERE q.class_id = ? ORDER BY q.week', [$classId]);
        $questions = Db::name('questions')->field('id,title,question_type')
            ->where('question_type', 1)->order('id')->select()->toArray();
        return view('admin/cloud/quiz', array_merge($scope, [
            'quizzes' => $quizzes, 'questions' => $questions,
        ]));
    }

    public function classroom()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/classroom', array_merge($scope, ['classId' => 0, 'sessions' => []]));
        }
        $sessions = Db::query('SELECT s.*, (SELECT COUNT(*) FROM cs_cloud_response r WHERE r.session_id = s.id) AS responses,
            (SELECT ROUND(AVG(r.is_correct)*100,1) FROM cs_cloud_response r WHERE r.session_id = s.id) AS acc
            FROM cs_cloud_session s WHERE s.class_id = ? ORDER BY s.id DESC', [$classId]);
        return view('admin/cloud/classroom', array_merge($scope, ['sessions' => $sessions]));
    }

    public function post()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/post', array_merge($scope, [
                'classId' => 0, 'assignments' => [],
                'tier' => ['A' => 0, 'B' => 0, 'C' => 0, 'confirmed' => 0],
            ]));
        }
        $assignments = Db::query('SELECT a.*,
            (SELECT COUNT(*) FROM cs_cloud_submission s WHERE s.assignment_id = a.id) AS submits,
            (SELECT COUNT(*) FROM cs_cloud_submission s WHERE s.assignment_id = a.id AND s.score IS NULL) AS pending,
            (SELECT ROUND(AVG(s.score),1) FROM cs_cloud_submission s WHERE s.assignment_id = a.id AND s.score IS NOT NULL) AS avg_score
            FROM cs_cloud_assignment a WHERE a.class_id = ? ORDER BY a.week', [$classId]);
        $tier = $this->tierSummary($classId);
        return view('admin/cloud/post', array_merge($scope, [
            'assignments' => $assignments, 'tier' => $tier,
        ]));
    }

    public function resourceSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $title = trim((string)input('post.title', ''));
        if (!$classId || $title === '') {
            return $this->error('班级与资源标题不能为空');
        }
        Db::name('cloud_resource')->insert([
            'class_id' => $classId, 'week' => max(1, (int)input('post.week', 1)),
            'title' => $title, 'type' => (string)input('post.type', '文档'),
            'url' => trim((string)input('post.url', '')),
            'content' => trim((string)input('post.content', '')),
            'publish_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('资源已发布');
    }

    public function resourceDelete()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        Db::name('cloud_resource')->where('id', (int)input('post.id', 0))->delete();
        return $this->success('已删除');
    }

    public function quizSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $title = trim((string)input('post.title', ''));
        $ids = input('post.question_ids/a', []);
        if (is_string($ids)) {
            $ids = array_filter(explode(',', $ids));
        }
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$classId || $title === '' || !$ids) {
            return $this->error('班级、标题与题目不能为空');
        }
        // 只保留单选题，其他题型一律剔除
        $singleIds = array_map('intval', Db::name('questions')->whereIn('id', $ids)
            ->where('question_type', 1)->column('id'));
        $ids = array_values(array_filter($ids, function ($qid) use ($singleIds) {
            return in_array($qid, $singleIds, true);
        }));
        if (!$ids) {
            return $this->error('预习测验仅支持单选题，请重新选择题目');
        }
        Db::name('cloud_quiz')->insert([
            'class_id' => $classId, 'week' => max(1, (int)input('post.week', 1)),
            'title' => $title, 'question_ids' => implode(',', $ids),
            'deadline' => $this->normalizeDeadline(input('post.deadline', '')),
            'create_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('预习测验已发布');
    }

    public function quizDelete()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        Db::name('cloud_quiz_submit')->where('quiz_id', $id)->delete();
        Db::name('cloud_quiz')->where('id', $id)->delete();
        return $this->success('已删除');
    }

    public function assignmentSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $title = trim((string)input('post.title', ''));
        if (!$classId || $title === '') {
            return $this->error('班级与作业标题不能为空');
        }
        Db::name('cloud_assignment')->insert([
            'class_id' => $classId, 'week' => max(1, (int)input('post.week', 1)),
            'title' => $title, 'type' => input('post.type', '作业') === '实验报告' ? '实验报告' : '作业',
            'content' => trim((string)input('post.content', '')),
            'deadline' => $this->normalizeDeadline(input('post.deadline', '')),
            'create_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('作业已发布');
    }

    public function discuss()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        $topics = [];
        foreach (reform_store_read('cloud_discussions') as $t) {
            if ((int)($t['class_id'] ?? 0) === (int)$classId) {
                $topics[] = $t;
            }
        }
        return view('admin/cloud/discuss', array_merge($scope, [
            'topics' => array_reverse($topics),
        ]));
    }

    public function discussSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $title = trim((string)input('post.title', ''));
        $content = trim((string)input('post.content', ''));
        if (!$classId || $title === '') {
            return $this->error('班级与讨论主题不能为空');
        }
        $rows = reform_store_read('cloud_discussions');
        $max = 0;
        foreach ($rows as $x) {
            $max = max($max, (int)($x['id'] ?? 0));
        }
        $rows[] = [
            'id' => $max + 1,
            'class_id' => $classId,
            'title' => $title,
            'content' => $content,
            'week' => max(1, (int)input('post.week', 1)),
            'created_at' => date('Y-m-d H:i'),
            'replies' => [],
        ];
        reform_store_write('cloud_discussions', $rows);
        return $this->success('讨论主题已发布');
    }

    public function checkin()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        $items = [];
        foreach (reform_store_read('cloud_checkins') as $c) {
            if ((int)($c['class_id'] ?? 0) === (int)$classId) {
                $end = strtotime((string)$c['start']) + (int)$c['duration_min'] * 60;
                $c['active'] = $end > time();
                $c['signed'] = count($c['records'] ?? []);
                $items[] = $c;
            }
        }
        return view('admin/cloud/checkin', array_merge($scope, [
            'items' => array_reverse($items),
        ]));
    }

    public function checkinSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $title = trim((string)input('post.title', ''));
        $duration = (int)input('post.duration_min', 10);
        if (!$classId || $title === '') {
            return $this->error('班级与签到标题不能为空');
        }
        if ($duration < 1 || $duration > 120) {
            return $this->error('签到时长需在 1—120 分钟');
        }
        $rows = reform_store_read('cloud_checkins');
        $max = 0;
        foreach ($rows as $x) {
            $max = max($max, (int)($x['id'] ?? 0));
        }
        $rows[] = [
            'id' => $max + 1,
            'class_id' => $classId,
            'title' => $title,
            'start' => date('Y-m-d H:i:s'),
            'duration_min' => $duration,
            'records' => [],
        ];
        reform_store_write('cloud_checkins', $rows);
        return $this->success('签到已发起');
    }

    public function upload()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $file = request()->file('file');
        if (!$file) {
            return $this->error('请选择文件');
        }
        $ext = strtolower((string)$file->getOriginalExtension());
        $allow = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'md', 'zip', 'rar', 'png', 'jpg', 'jpeg', 'gif'];
        if (!in_array($ext, $allow, true)) {
            return $this->error('不支持的文件类型');
        }
        if ($file->getSize() > 20 * 1024 * 1024) {
            return $this->error('文件不能超过 20MB');
        }
        $name = date('YmdHis') . '_' . mt_rand(1000, 9999) . '.' . $ext;
        try {
            $file->move(public_path() . 'uploads' . DIRECTORY_SEPARATOR, $name);
        } catch (\Throwable $e) {
            return $this->error('上传失败：' . $e->getMessage());
        }
        return $this->success('上传成功', [
            'url' => '/uploads/' . $name,
        ]);
    }

    public function assignmentDelete()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        Db::name('cloud_submission')->where('assignment_id', $id)->delete();
        Db::name('cloud_assignment')->where('id', $id)->delete();
        return $this->success('已删除');
    }

    private function normalizeDeadline($raw)
    {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return '';
        }
        $ts = strtotime(str_replace('T', ' ', $raw));
        return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }

    // ---------- 课中答题 ----------
    public function session()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        $sessions = Db::query('SELECT s.*, (SELECT COUNT(*) FROM cs_cloud_response r WHERE r.session_id = s.id) AS responses,
            (SELECT ROUND(AVG(r.is_correct)*100,1) FROM cs_cloud_response r WHERE r.session_id = s.id) AS acc
            FROM cs_cloud_session s WHERE s.class_id = ? ORDER BY s.id DESC', [$classId]);
        $activeId = (int)input('get.session_id', $sessions ? (int)$sessions[0]['id'] : 0);
        $active = null;
        $stats = [];
        $responses = [];
        if ($activeId) {
            $active = Db::name('cloud_session')->where('id', $activeId)->find();
            if ($active) {
                $stats = Db::query('SELECT answer, COUNT(*) AS n FROM cs_cloud_response
                    WHERE session_id = ? GROUP BY answer ORDER BY answer', [$activeId]);
                $responses = Db::query('SELECT r.*, s.name FROM cs_cloud_response r
                    LEFT JOIN cs_students s ON s.student_no = r.student_no
                    WHERE r.session_id = ? ORDER BY r.id DESC LIMIT 20', [$activeId]);
            }
        }
        return view('admin/cloud/session', array_merge($scope, [
            'sessions' => $sessions, 'active' => $active, 'stats' => $stats,
            'responses' => $responses,
        ]));
    }

    public function sessionSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $question = trim((string)input('post.question', ''));
        if (!$classId || $question === '') {
            return $this->error('班级与题目不能为空');
        }
        $id = Db::name('cloud_session')->insertGetId([
            'class_id' => $classId, 'week' => max(1, (int)input('post.week', 1)),
            'title' => trim((string)input('post.title', '课堂互动')),
            'question' => $question,
            'options' => trim((string)input('post.options', 'A|B|C|D')),
            'answer' => strtoupper(trim((string)input('post.answer', 'A'))),
            'status' => '进行中', 'start_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('课堂已发起', null, '/admin/cloud/session?class_id=' . $classId . '&session_id=' . $id);
    }

    public function sessionEnd()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        Db::name('cloud_session')->where('id', (int)input('post.id', 0))->update(['status' => '已结束']);
        return $this->success('课堂已结束');
    }

    // ---------- 作业批改 ----------
    public function assignmentDetail()
    {
        $id = (int)input('get.id', 0);
        $assignment = Db::name('cloud_assignment')->where('id', $id)->find();
        if (!$assignment) {
            return redirect('/admin/cloud');
        }
        $submissions = Db::query('SELECT sub.*, s.name FROM cs_cloud_submission sub
            LEFT JOIN cs_students s ON s.student_no = sub.student_no
            WHERE sub.assignment_id = ? ORDER BY sub.id', [$id]);
        $graded = 0;
        $sum = 0;
        foreach ($submissions as $s) {
            if ($s['score'] !== null && $s['score'] !== '') {
                $graded++;
                $sum += (float)$s['score'];
            }
        }
        return view('admin/cloud/assignment', [
            'assignment' => $assignment,
            'submissions' => $submissions,
            'total' => count($submissions), 'graded' => $graded,
            'avg' => $graded ? round($sum / $graded, 1) : 0,
        ]);
    }

    public function submissionGrade()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $score = (float)input('post.score', -1);
        if ($score < 0 || $score > 100) {
            return $this->error('分数需在 0-100 之间');
        }
        Db::name('cloud_submission')->where('id', $id)->update([
            'score' => round($score, 1),
            'comment' => trim((string)input('post.comment', '')),
            'grade_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('已批改');
    }

    // ---------- 分层作业：AI 初筛 + 教师复核 + 三档任务 ----------
    public function tier()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        if (!$classId) {
            return view('admin/cloud/tier', array_merge($scope, [
                'classId' => 0, 'stats' => [], 'tasks' => [],
                'counts' => ['A' => 0, 'B' => 0, 'C' => 0], 'confirmed' => 0, 'recent' => [],
            ]));
        }
        $screen = $this->computeTierStats($classId);
        $tierStore = reform_store_read('cloud_tier');
        $classTier = $tierStore[(string)$classId] ?? [];
        $tasks = $classTier['tasks'] ?? [];
        $defaults = [
            'A' => ['title' => '下节课当面答辩：说明你的作业思路',
                'content' => '下节课请不看提交稿，当面讲解本次作业的解题思路与关键判断，重点说明为什么这样设计用例；教师会随机追问，确认是自己完成而非照抄 AI。'],
            'B' => ['title' => '更换条件的变式题',
                'content' => '在原作业需求基础上更换输入条件与业务规则，重新设计测试用例，并说明新方案与原方案的差异，验证是否真正理解而非机械套用。'],
            'C' => ['title' => '企业脱敏模块研究',
                'content' => '完成企业提供的脱敏测试模块分析：梳理被测模块接口、设计测试用例、执行并输出缺陷报告与回归结论，形成可复用的测试资产。'],
        ];
        foreach ($defaults as $k => $v) {
            if (!isset($tasks[$k])) {
                $tasks[$k] = $v;
            }
        }
        $recent = Db::query('SELECT s.student_no, st.name, a.title, s.score, s.comment, s.submit_time
            FROM cs_cloud_submission s JOIN cs_cloud_assignment a ON a.id = s.assignment_id
            LEFT JOIN cs_students st ON st.student_no = s.student_no
            WHERE a.class_id = ? ORDER BY s.id DESC LIMIT 12', [$classId]);

        return view('admin/cloud/tier', array_merge($scope, [
            'stats' => $screen['stats'], 'tasks' => $tasks,
            'counts' => $screen['counts'], 'confirmed' => $screen['confirmed'], 'recent' => $recent,
        ]));
    }

    public function tierSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $no = trim((string)input('post.student_no', ''));
        $tier = strtoupper(trim((string)input('post.tier', '')));
        $note = trim((string)input('post.note', ''));
        if (!$classId || $no === '' || !in_array($tier, ['A', 'B', 'C'], true)) {
            return $this->error('参数不正确');
        }
        $store = reform_store_read('cloud_tier');
        $cid = (string)$classId;
        if (!isset($store[$cid])) {
            $store[$cid] = ['students' => [], 'tasks' => []];
        }
        $store[$cid]['students'][$no] = [
            'tier' => $tier, 'note' => $note, 'confirmed' => true,
            'updated_at' => date('Y-m-d H:i'),
        ];
        reform_store_write('cloud_tier', $store);
        return $this->success('已复核');
    }

    public function tierReset()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $store = reform_store_read('cloud_tier');
        $cid = (string)$classId;
        if (isset($store[$cid])) {
            $store[$cid]['students'] = [];
        }
        reform_store_write('cloud_tier', $store);
        return $this->success('已清除教师复核，按 AI 初筛重新展示');
    }

    public function tierTaskSave()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $classId = (int)input('post.class_id', 0);
        $tier = strtoupper(trim((string)input('post.tier', '')));
        $title = trim((string)input('post.title', ''));
        $content = trim((string)input('post.content', ''));
        $publish = (int)input('post.publish', 0);
        if (!$classId || !in_array($tier, ['A', 'B', 'C'], true) || $title === '') {
            return $this->error('请填写档位与任务标题');
        }
        $store = reform_store_read('cloud_tier');
        $cid = (string)$classId;
        if (!isset($store[$cid])) {
            $store[$cid] = ['students' => [], 'tasks' => []];
        }
        $store[$cid]['tasks'][$tier] = [
            'title' => $title, 'content' => $content, 'updated_at' => date('Y-m-d H:i'),
        ];
        if ($publish) {
            $assignmentId = Db::name('cloud_assignment')->insertGetId([
                'class_id' => $classId,
                'week' => max(1, (int)input('post.week', 10)),
                'title' => '【' . $tier . '档】' . $title,
                'type' => '作业',
                'content' => $content,
                'deadline' => $this->normalizeDeadline(input('post.deadline', '')),
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            $store[$cid]['tasks'][$tier]['assignment_id'] = $assignmentId;
            $store[$cid]['tasks'][$tier]['issued_at'] = date('Y-m-d H:i');
        }
        reform_store_write('cloud_tier', $store);
        return $this->success($publish ? '分层作业已发布' : '任务已保存');
    }

    private function tierSummary($classId)
    {
        $classId = (int)$classId;
        if (!$classId) {
            return ['A' => 0, 'B' => 0, 'C' => 0, 'confirmed' => 0];
        }
        $screen = $this->computeTierStats($classId);
        return $screen['counts'] + ['confirmed' => $screen['confirmed']];
    }

    private function computeTierStats($classId)
    {
        $classId = (int)$classId;
        $students = Db::query('SELECT student_no, name FROM cs_students WHERE class_id = ? ORDER BY student_no', [$classId]);
        $history = Db::query('SELECT s.student_no, COUNT(*) AS sub_count,
            SUM(CASE WHEN s.score IS NOT NULL THEN 1 ELSE 0 END) AS graded,
            ROUND(AVG(s.score),1) AS avg,
            ROUND(MAX(s.score),1) AS best, ROUND(MIN(s.score),1) AS worst
            FROM cs_cloud_submission s JOIN cs_cloud_assignment a ON a.id = s.assignment_id
            WHERE a.class_id = ? GROUP BY s.student_no', [$classId]);
        $hist = [];
        foreach ($history as $h) {
            $hist[$h['student_no']] = $h;
        }
        $subs = Db::query('SELECT s.student_no, s.score, a.week
            FROM cs_cloud_submission s JOIN cs_cloud_assignment a ON a.id = s.assignment_id
            WHERE a.class_id = ? AND s.score IS NOT NULL ORDER BY a.week', [$classId]);
        $series = [];
        foreach ($subs as $s) {
            $series[$s['student_no']][] = (float)$s['score'];
        }
        $flags = [];
        foreach (reform_store_read('cloud_submission_flags') as $f) {
            if ((int)($f['class_id'] ?? 0) === $classId) {
                $flags[$f['student_no']][] = $f;
            }
        }
        $tierStore = reform_store_read('cloud_tier');
        $overrides = ($tierStore[(string)$classId] ?? [])['students'] ?? [];

        $stats = [];
        $counts = ['A' => 0, 'B' => 0, 'C' => 0];
        $confirmed = 0;
        foreach ($students as $st) {
            $no = $st['student_no'];
            $h = $hist[$no] ?? ['sub_count' => 0, 'graded' => 0, 'avg' => null, 'best' => null, 'worst' => null];
            $arr = $series[$no] ?? [];
            $trend = '—';
            if (count($arr) >= 2) {
                $half = (int)floor(count($arr) / 2);
                $first = array_slice($arr, 0, $half);
                $last = array_slice($arr, $half);
                $fa = $first ? array_sum($first) / count($first) : 0;
                $la = $last ? array_sum($last) / count($last) : 0;
                if ($la > $fa + 2) {
                    $trend = '↑';
                } elseif ($la < $fa - 2) {
                    $trend = '↓';
                } else {
                    $trend = '→';
                }
            }
            $latest = $arr ? end($arr) : null;
            $copy = false; $mech = false; $solid = false; $reasons = [];
            foreach (($flags[$no] ?? []) as $f) {
                $flag = (string)($f['flag'] ?? '');
                if ($flag === 'copy') {
                    $copy = true; $reasons[] = (string)($f['reason'] ?? '疑似照抄 AI');
                } elseif ($flag === 'mechanical') {
                    $mech = true; $reasons[] = (string)($f['reason'] ?? '机械套用');
                } elseif ($flag === 'solid') {
                    $solid = true; $reasons[] = (string)($f['reason'] ?? '掌握扎实');
                }
            }
            $avg = $h['avg'] !== null ? (float)$h['avg'] : null;
            $aiTier = $this->suggestTier($avg, $copy, $mech, $solid);
            $aiReason = $this->tierReason($aiTier, $avg, $reasons);
            $ov = $overrides[$no] ?? [];
            $teacherTier = (string)($ov['tier'] ?? '');
            $showTier = $teacherTier ?: $aiTier;
            $counts[$showTier] = ($counts[$showTier] ?? 0) + 1;
            if (!empty($ov['confirmed'])) {
                $confirmed++;
            }
            $stats[] = [
                'student_no' => $no, 'name' => $st['name'],
                'sub_count' => (int)$h['sub_count'], 'graded' => (int)$h['graded'],
                'avg' => $h['avg'], 'best' => $h['best'], 'worst' => $h['worst'],
                'latest' => $latest, 'trend' => $trend,
                'flags' => $reasons,
                'ai_tier' => $aiTier, 'ai_reason' => $aiReason,
                'teacher_tier' => $teacherTier, 'teacher_note' => (string)($ov['note'] ?? ''),
                'tier' => $showTier,
            ];
        }
        return ['stats' => $stats, 'counts' => $counts, 'confirmed' => $confirmed];
    }

    private function suggestTier($avg, $copy, $mech, $solid)
    {
        if ($copy) {
            return 'A';
        }
        if ($avg !== null && $avg < 60) {
            return 'A';
        }
        if ($mech) {
            return 'B';
        }
        if ($solid) {
            return 'C';
        }
        if ($avg !== null && $avg < 85) {
            return 'B';
        }
        return 'C';
    }

    private function tierReason($tier, $avg, $reasons)
    {
        $a = $avg !== null ? ('平均分 ' . $avg) : '暂无批改成绩';
        if ($tier === 'A') {
            return $a . '，' . ($reasons ? implode('、', $reasons) : '建议当堂答辩确认');
        }
        if ($tier === 'B') {
            return $a . '，' . ($reasons ? implode('、', $reasons) : '建议更换条件巩固');
        }
        return $a . '，' . ($reasons ? implode('、', $reasons) : '历次稳定');
    }

    // ---------- 过程性成绩（40%） ----------
    public function grade()
    {
        $scope = $this->classScope();
        $classId = $scope['classId'];
        $students = Db::query('SELECT s.student_no, s.name FROM cs_students s
            WHERE s.class_id = ? ORDER BY s.student_no', [$classId]);
        $week = [];
        foreach (Db::query('SELECT student_no, AVG(preview) AS preview, AVG(classroom) AS classroom,
            AVG(homework) AS homework, AVG(chapter) AS chapter, AVG(experiment) AS experiment,
            AVG(study_min) AS minutes FROM cs_study_weekly WHERE class_id = ? GROUP BY student_no', [$classId]) as $r) {
            $week[$r['student_no']] = $r;
        }
        $quiz = [];
        foreach (Db::query('SELECT sub.student_no, AVG(sub.score) AS v FROM cs_cloud_quiz_submit sub
            JOIN cs_cloud_quiz q ON q.id = sub.quiz_id WHERE q.class_id = ? GROUP BY sub.student_no', [$classId]) as $r) {
            $quiz[$r['student_no']] = (float)$r['v'];
        }
        $resp = [];
        foreach (Db::query('SELECT r.student_no, AVG(r.is_correct) * 100 AS v FROM cs_cloud_response r
            JOIN cs_cloud_session s ON s.id = r.session_id WHERE s.class_id = ? GROUP BY r.student_no', [$classId]) as $r) {
            $resp[$r['student_no']] = (float)$r['v'];
        }
        // 已批改的云平台作业/实验分，优先计入课后成绩，使教师批改与学生提交真正联动
        $subScore = [];
        foreach (Db::query('SELECT sub.student_no, AVG(sub.score) AS v FROM cs_cloud_submission sub
            JOIN cs_cloud_assignment a ON a.id = sub.assignment_id
            WHERE a.class_id = ? AND sub.score IS NOT NULL GROUP BY sub.student_no', [$classId]) as $r) {
            $subScore[$r['student_no']] = (float)$r['v'];
        }
        $list = [];
        foreach ($students as $s) {
            $w = $week[$s['student_no']] ?? [];
            $pre = (float)($w['preview'] ?? 0);
            $quizV = $quiz[$s['student_no']] ?? $pre;
            $preScore = round(($pre + $quizV) / 2, 1);
            $classV = (float)($w['classroom'] ?? 0);
            $respV = $resp[$s['student_no']] ?? $classV;
            $midScore = round(($classV + $respV) / 2, 1);
            $postScore = isset($subScore[$s['student_no']])
                ? round($subScore[$s['student_no']], 1)
                : round(((float)($w['homework'] ?? 0) + (float)($w['experiment'] ?? 0)) / 2, 1);
            $chapter = (float)($w['chapter'] ?? 0);
            $process = round(0.10 * $preScore + 0.20 * $midScore + 0.30 * $postScore + 0.40 * $chapter, 1);
            $list[] = [
                'student_no' => $s['student_no'], 'name' => $s['name'],
                'pre' => $preScore, 'mid' => $midScore, 'post' => $postScore, 'chapter' => round($chapter, 1),
                'process' => $process, 'weighted' => round($process * 0.4, 1),
                'minutes' => round((float)($w['minutes'] ?? 0), 0),
            ];
        }
        $sum = 0;
        foreach ($list as $l) {
            $sum += $l['process'];
        }
        return view('admin/cloud/grade', array_merge($scope, [
            'list' => $list, 'avg' => $list ? round($sum / count($list), 1) : 0,
        ]));
    }
}

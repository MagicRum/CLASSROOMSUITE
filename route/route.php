<?php
// +----------------------------------------------------------------------
// | 路由配置
// | 单应用模式下，路由目标格式: 子目录.控制器/方法
// | 例如: admin.Login/index  → app\controller\admin\Login::index()
// +----------------------------------------------------------------------

use think\facade\Route;

// 默认首页（系统门户）
Route::rule('/', 'Index/index');
// 纸质报告验证码公开核验
Route::rule('verify', 'Index/verify');
// 抽题系统首页（登录 / 注册入口）
Route::rule('draw', 'Index/draw');

// ============== 管理员端 - 公开路由（无需登录） ==============
// 注意：更具体的路由必须放在前面，否则会被短路由贪婪匹配
Route::rule('admin/login/doLogin', 'admin.Login/doLogin');
Route::rule('admin/login', 'admin.Login/index');
Route::rule('admin/logout', 'admin.Login/logout');

// ============== 学情数据推送接口（令牌校验，无需登录） ==============
Route::rule('api/study/event', 'admin.Study/api');

// ============== 学生端 - 公开路由（无需登录） ==============
Route::rule('student/register/doRegister', 'student.Register/doRegister');
Route::rule('student/register', 'student.Register/index');
Route::rule('student/login/doLogin', 'student.Login/doLogin');
Route::rule('student/login', 'student.Login/index');
Route::rule('student/logout', 'student.Login/logout');

// ============== 学生端 - 受保护路由 ==============
Route::group('student', function () {
    // 三模块学生端
    Route::rule('home', 'student.Home/index');
    Route::rule('study/pushDone', 'student.Study/pushDone');
    Route::rule('study', 'student.Study/index');
    Route::rule('score/detail', 'student.Score/detail');
    Route::rule('score', 'student.Score/index');
    Route::rule('quiz', 'student.Cloud/quizzes');
    Route::rule('cloud/quiz', 'student.Cloud/quiz');
    Route::rule('cloud/quizSubmit', 'student.Cloud/quizSubmit');
    Route::rule('cloud/answer', 'student.Cloud/answer');
    Route::rule('cloud/submitAssignment', 'student.Cloud/submitAssignment');
    Route::rule('cloud/live', 'student.Cloud/live');
    Route::rule('cloud/discuss/reply', 'student.Cloud/discussReply');
    Route::rule('cloud/discuss', 'student.Cloud/discuss');
    Route::rule('cloud/checkin/sign', 'student.Cloud/checkinSign');
    Route::rule('cloud/checkin', 'student.Cloud/checkin');
    Route::rule('cloud/pre', 'student.Cloud/pre');
    Route::rule('cloud/class', 'student.Cloud/classRoom');
    Route::rule('cloud/post', 'student.Cloud/post');
    Route::rule('cloud', 'student.Cloud/index');

    Route::rule('draw/go', 'student.Exam/draw');
    Route::rule('draw', 'student.Exam/index');
    Route::rule('records/detail', 'student.Exam/detail');
    Route::rule('records', 'student.Exam/records');

    // 过程留痕：AI 使用声明 / 自评与互评
    Route::rule('reform/aiSubmit', 'student.Reform/aiSubmit');
    Route::rule('reform/evalSubmit', 'student.Reform/evalSubmit');
    Route::rule('reform', 'student.Reform/index');
})->middleware(\app\middleware\StudentAuth::class);

// ============== 在线判题 - 学生端 ==============
Route::group('oj', function () {
    Route::rule('status', 'student.Oj/status');
    Route::rule('submit', 'student.Oj/submit');
    Route::rule('run', 'student.Oj/run');
    Route::rule('check', 'student.Oj/check');
    Route::rule('problem', 'student.Oj/problem');
    Route::rule('records', 'student.Oj/records');
})->middleware(\app\middleware\StudentAuth::class);
// 索引路由放最后，避免贪婪匹配拦截具体动作
Route::rule('oj', 'student.Oj/index')->middleware(\app\middleware\StudentAuth::class);

// ============== 课堂练习 - 学生端 ==============
Route::rule('practice/problem', 'student.Oj/problem')->middleware(\app\middleware\StudentAuth::class);
Route::rule('practice', 'student.Oj/index')->middleware(\app\middleware\StudentAuth::class);

// ============== 翰文杯报名 - 学生端 ==============
Route::group('hanwen', function () {
    Route::rule('saveAlgo', 'student.Hanwen/saveAlgo');
    Route::rule('createTeam', 'student.Hanwen/createTeam');
    Route::rule('joinTeam', 'student.Hanwen/joinTeam');
    Route::rule('leaveTeam', 'student.Hanwen/leaveTeam');
    Route::rule('removeMember', 'student.Hanwen/removeMember');
    Route::rule('addMember', 'student.Hanwen/addMember');
    Route::rule('renameTeam', 'student.Hanwen/renameTeam');
})->middleware(\app\middleware\StudentAuth::class);
Route::rule('hanwen', 'student.Hanwen/index')->middleware(\app\middleware\StudentAuth::class);

// ============== 管理员端 - 受保护路由 ==============
// 注意：具体动作路由必须放在索引路由(xxx)前面，否则被贪婪匹配
Route::group('admin', function () {
    Route::rule('dashboard', 'admin.Dashboard/index');

    // AI 学情分析系统
    Route::rule('study/collect', 'admin.Study/collect');
    Route::rule('study/profile', 'admin.Study/profile');
    Route::rule('study/saveWeekly', 'admin.Study/saveWeekly');
    Route::rule('study/import', 'admin.Study/import');
    Route::rule('study/template', 'admin.Study/template');
    Route::rule('study/actionSave', 'admin.Study/actionSave');
    Route::rule('study/actionUpdate', 'admin.Study/actionUpdate');
    Route::rule('study/pushGenerate', 'admin.Study/pushGenerate');
    Route::rule('study/pushStatus', 'admin.Study/pushStatus');
    Route::rule('study/advice', 'admin.Study/advice');
    Route::rule('study', 'admin.Study/index');

    // 自动化评分系统
    Route::rule('score/create', 'admin.Score/create');
    Route::rule('score/save', 'admin.Score/save');
    Route::rule('score/detail', 'admin.Score/detail');
    Route::rule('score/review', 'admin.Score/review');
    Route::rule('score/advice', 'admin.Score/advice');
    Route::rule('score/delete', 'admin.Score/delete');
    Route::rule('score', 'admin.Score/index');

    // 课程教学云平台
    Route::rule('cloud/resourceSave', 'admin.Cloud/resourceSave');
    Route::rule('cloud/resourceDelete', 'admin.Cloud/resourceDelete');
    Route::rule('cloud/quizSave', 'admin.Cloud/quizSave');
    Route::rule('cloud/quizDelete', 'admin.Cloud/quizDelete');
    Route::rule('cloud/quiz', 'admin.Cloud/quiz');
    Route::rule('cloud/assignmentSave', 'admin.Cloud/assignmentSave');
    Route::rule('cloud/assignmentDelete', 'admin.Cloud/assignmentDelete');
    Route::rule('cloud/assignment', 'admin.Cloud/assignmentDetail');
    Route::rule('cloud/submissionGrade', 'admin.Cloud/submissionGrade');
    Route::rule('cloud/sessionSave', 'admin.Cloud/sessionSave');
    Route::rule('cloud/sessionEnd', 'admin.Cloud/sessionEnd');
    Route::rule('cloud/session', 'admin.Cloud/session');
    Route::rule('cloud/grade', 'admin.Cloud/grade');
    Route::rule('cloud/upload', 'admin.Cloud/upload');
    Route::rule('cloud/discuss/save', 'admin.Cloud/discussSave');
    Route::rule('cloud/discuss', 'admin.Cloud/discuss');
    Route::rule('cloud/checkin/save', 'admin.Cloud/checkinSave');
    Route::rule('cloud/checkin', 'admin.Cloud/checkin');
    Route::rule('cloud/tier/save', 'admin.Cloud/tierSave');
    Route::rule('cloud/tier/task', 'admin.Cloud/tierTaskSave');
    Route::rule('cloud/tier/reset', 'admin.Cloud/tierReset');
    Route::rule('cloud/tier', 'admin.Cloud/tier');
    Route::rule('cloud/pre', 'admin.Cloud/pre');
    Route::rule('cloud/classroom', 'admin.Cloud/classroom');
    Route::rule('cloud/post', 'admin.Cloud/post');
    Route::rule('cloud', 'admin.Cloud/index');

    // 账号与密码
    Route::rule('account/save', 'admin.Account/save');
    Route::rule('account/delete', 'admin.Account/delete');
    Route::rule('account/reset', 'admin.Account/reset');
    Route::rule('account/password', 'admin.Account/password');
    Route::rule('account', 'admin.Account/index');

    // 教学配套模块
    Route::rule('reform/content', 'admin.Reform/content');
    Route::rule('reform/practice', 'admin.Reform/practice');
    Route::rule('reform/data', 'admin.Reform/data');
    Route::rule('reform/evaluation', 'admin.Reform/evaluation');
    Route::rule('reform/ideology', 'admin.Reform/ideology');
    // 过程留痕：AI 声明、章节演讲、代码审查、口试、多元评价
    Route::rule('reform/ai/verify', 'admin.Reform/aiVerify');
    Route::rule('reform/ai/save', 'admin.Reform/aiSave');
    Route::rule('reform/ai', 'admin.Reform/ai');
    Route::rule('reform/speech/save', 'admin.Reform/speechSave');
    Route::rule('reform/speech', 'admin.Reform/speech');
    Route::rule('reform/review/save', 'admin.Reform/reviewSave');
    Route::rule('reform/review', 'admin.Reform/review');
    Route::rule('reform/oral/save', 'admin.Reform/oralSave');
    Route::rule('reform/oral', 'admin.Reform/oral');
    Route::rule('reform/multieval/save', 'admin.Reform/multievalSave');
    Route::rule('reform/multieval', 'admin.Reform/multieval');
    Route::rule('reform', 'admin.Reform/content');

    // 在线判题
    Route::rule('oj/upload', 'admin.OjProblem/upload');
    Route::rule('oj/pretest/run', 'admin.OjSubmit/pretestRun');
    Route::rule('oj/pretest', 'admin.OjSubmit/pretest');
    Route::rule('oj/submission/status', 'admin.OjSubmit/status');
    Route::rule('oj/submission/detail', 'admin.OjSubmit/detail');
    Route::rule('oj/submission', 'admin.OjSubmit/index');
    Route::rule('oj/export', 'admin.OjSubmit/export');
    Route::rule('oj/stats', 'admin.OjSubmit/stats');
    Route::rule('oj/problem/toggle', 'admin.OjProblem/toggle');
    Route::rule('oj/problem/copy', 'admin.OjProblem/copy');
    Route::rule('oj/problem/delete', 'admin.OjProblem/delete');
    Route::rule('oj/problem/save', 'admin.OjProblem/save');
    Route::rule('oj/problem/edit', 'admin.OjProblem/edit');
    Route::rule('oj/problem', 'admin.OjProblem/index');
    Route::rule('oj/case/save', 'admin.OjCase/save');
    Route::rule('oj/case/delete', 'admin.OjCase/delete');
    Route::rule('oj/case/toggle', 'admin.OjCase/toggle');
    Route::rule('oj/case/upload', 'admin.OjCase/upload');
    Route::rule('oj/category/save', 'admin.OjCategory/save');
    Route::rule('oj/category/delete', 'admin.OjCategory/delete');
    Route::rule('oj/category', 'admin.OjCategory/index');
    Route::rule('oj', 'admin.OjProblem/index');

    Route::rule('setting/aiTest', 'admin.Setting/aiTest');
    Route::rule('setting/aiSave', 'admin.Setting/aiSave');
    Route::rule('setting/ai', 'admin.Setting/ai');

    // 首页公告
    Route::rule('announcement/save', 'admin.Announcement/save');
    Route::rule('announcement/delete', 'admin.Announcement/delete');
    Route::rule('announcement/toggle', 'admin.Announcement/toggle');

    // 翰文杯报名
    Route::rule('hanwen/saveAlgoReg', 'admin.Hanwen/saveAlgoReg');
    Route::rule('hanwen/team/add', 'admin.Hanwen/addMember');
    Route::rule('hanwen/team/remove', 'admin.Hanwen/removeMember');
    Route::rule('hanwen/team/dissolve', 'admin.Hanwen/dissolveTeam');
    Route::rule('hanwen/saveNotice', 'admin.Hanwen/saveNotice');
    Route::rule('hanwen/export', 'admin.Hanwen/export');
    Route::rule('hanwen', 'admin.Hanwen/index');

    Route::rule('account/save', 'admin.Account/save');
    Route::rule('account/reset', 'admin.Account/reset');
    Route::rule('account/delete', 'admin.Account/delete');
    Route::rule('account', 'admin.Account/index');

    Route::rule('password/save', 'admin.Password/save');
    Route::rule('password', 'admin.Password/index');
    Route::rule('setting/save', 'admin.Setting/save');
    Route::rule('setting', 'admin.Setting/index');

    Route::rule('student/edit', 'admin.Student/edit');
    Route::rule('student/save', 'admin.Student/save');
    Route::rule('student/delete', 'admin.Student/delete');
    Route::rule('student/batchDelete', 'admin.Student/batchDelete');
    Route::rule('student/import', 'admin.Student/import');
    Route::rule('student/template', 'admin.Student/template');
    Route::rule('student', 'admin.Student/index');

    Route::rule('question/edit', 'admin.Question/edit');
    Route::rule('question/save', 'admin.Question/save');
    Route::rule('question/delete', 'admin.Question/delete');
    Route::rule('question/importPreview', 'admin.Question/importPreview');
    Route::rule('question/confirmImport', 'admin.Question/confirmImport');
    Route::rule('question/import', 'admin.Question/import');
    Route::rule('question/template', 'admin.Question/template');
    Route::rule('question', 'admin.Question/index');

    Route::rule('group/random', 'admin.Group/random');
    Route::rule('group/create', 'admin.Group/create');
    Route::rule('group/delete', 'admin.Group/delete');
    Route::rule('group/export', 'admin.Group/export');
    Route::rule('group', 'admin.Group/index');

    Route::rule('draw/go', 'admin.Draw/go');
    Route::rule('draw', 'admin.Draw/index');

    Route::rule('clazz/save', 'admin.Clazz/save');
    Route::rule('clazz/delete', 'admin.Clazz/delete');
    Route::rule('clazz', 'admin.Clazz/index');

    Route::rule('exam/detail', 'admin.Exam/detail');
    Route::rule('exam/delete', 'admin.Exam/delete');
    Route::rule('exam/batchDelete', 'admin.Exam/batchDelete');
    Route::rule('exam', 'admin.Exam/index');
})->middleware(\app\middleware\AdminAuth::class);

// 兜底：直接访问 /admin 时进入控制台（未登录由 AdminAuth 引导到登录页）
Route::rule('admin', function () {
    return redirect('/admin/dashboard');
})->middleware(\app\middleware\AdminAuth::class);

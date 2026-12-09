<?php
namespace app\controller;

use think\facade\Db;

class Index
{
    /**
     * 门户首页：系统名称 + 公告 + 各子系统入口
     */
    public function index()
    {
        $isAdmin = !empty($_SESSION['admin_id']);
        $isSuper = $isAdmin && (($_SESSION['admin_user']['role'] ?? 'super') === 'super');
        $now = date('Y-m-d H:i:s');

        $query = Db::name('announcements');
        if (!$isSuper) {
            $query->where('is_active', 1)
                ->where(function ($q) use ($now) {
                    $q->where('start_time', '')->whereOr('start_time', '<=', $now);
                })
                ->where(function ($q) use ($now) {
                    $q->where('end_time', '')->whereOr('end_time', '>=', $now);
                });
        }
        $list = $query->order('sort_order', 'desc')->order('id', 'desc')->select()->toArray();

        foreach ($list as &$item) {
            $item['is_active'] = intval($item['is_active']);
            $item['time_text'] = $item['create_time'] !== '' ? substr($item['create_time'], 0, 10) . ' 发布' : '';
            $item['period_text'] = '';
            if ($item['start_time'] !== '' || $item['end_time'] !== '') {
                $start = $item['start_time'] !== '' ? substr($item['start_time'], 0, 16) : '不限';
                $end = $item['end_time'] !== '' ? substr($item['end_time'], 0, 16) : '长期';
                $item['period_text'] = '有效期 ' . $start . ' 至 ' . $end;
            }
        }
        unset($item);

        $sqlistId = intval(Db::name('oj_problems')
            ->where('title', '顺序表的基本操作')
            ->where('is_public', 1)
            ->value('id'));

        $isStudent = !empty($_SESSION['student_id']);
        $account = null;
        if ($isStudent) {
            $su = $_SESSION['student_user'] ?? [];
            $className = Db::name('classes')->where('id', intval($su['class_id'] ?? 0))->value('class_name');
            $account = [
                'type'   => 'student',
                'label'  => '学生',
                'name'   => (string) ($su['name'] ?? ''),
                'meta'   => trim((string) ($su['student_no'] ?? '') . ($className ? ' · ' . $className : '')),
                'home'   => '/student/draw',
                'logout' => '/student/logout',
            ];
        } elseif ($isAdmin) {
            $au = $_SESSION['admin_user'] ?? [];
            $account = [
                'type'   => 'admin',
                'label'  => $isSuper ? '超级管理员' : '教师',
                'name'   => (string) (($au['real_name'] ?? '') !== '' ? $au['real_name'] : ($au['username'] ?? '')),
                'meta'   => '账号 ' . (string) ($au['username'] ?? ''),
                'home'   => $isSuper ? '/admin/dashboard' : '/admin/hanwen',
                'logout' => '/admin/logout',
            ];
        }

        return view('index/index', [
            'systemTitle'   => system_title(),
            'isAdmin'       => $isAdmin,
            'isSuper'       => $isSuper,
            'isStudent'     => $isStudent,
            'isLogged'      => $isAdmin || $isStudent,
            'account'       => $account,
            'classList'     => Db::name('classes')->field('id,class_name')->order('id', 'asc')->select()->toArray(),
            'announcements' => $list,
            'sqlistId'      => $sqlistId,
            'annJson'       => json_encode($list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]);
    }

    /**
     * 纸质报告中的做题通过验证码核验（教师无需登录学生账号）
     */
    public function verify()
    {
        $rawCode = input('code', null);
        $submitted = $rawCode !== null;
        $code = strtoupper(preg_replace('/\s+/', '', (string) $rawCode));
        $result = null;
        $error = '';

        // 允许核验时省略分组横线，统一转换为 OJ-XXXX-XXXX-XXXX
        if (preg_match('/^OJ([A-HJ-NP-Z2-9]{12})$/', $code, $matches)) {
            $body = $matches[1];
            $code = 'OJ-' . substr($body, 0, 4) . '-' . substr($body, 4, 4) . '-' . substr($body, 8, 4);
        }

        if ($submitted) {
            if (!preg_match('/^OJ-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code)) {
                $error = '验证码格式不正确，请核对后重试';
            } else {
                $result = Db::name('oj_pass')->alias('v')
                    ->join('oj_problems p', 'p.id = v.problem_id', 'left')
                    ->where('v.verify_code', $code)
                    ->field('v.student_no, v.student_name, v.verify_code, v.score, v.passed_time, p.title AS problem_title')
                    ->find();
                if (!$result) {
                    $error = '未查询到该验证码，请确认抄写无误';
                }
            }
        }

        return view('index/verify', [
            'systemTitle' => system_title(),
            'code'        => $code,
            'submitted'   => $submitted,
            'result'      => $result,
            'error'       => $error,
        ]);
    }

    /**
     * 原抽题系统登录页：登录已统一到门户首页
     */
    public function draw()
    {
        if (!empty($_SESSION['admin_id']) && empty($_SESSION['student_id'])) {
            $role = $_SESSION['admin_user']['role'] ?? 'super';
            return redirect($role === 'teacher' ? '/admin/hanwen' : '/admin/draw');
        }
        if (!empty($_SESSION['student_id'])) {
            return redirect('/student/draw');
        }
        return redirect('/');
    }
}

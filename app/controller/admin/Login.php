<?php
namespace app\controller\admin;

use app\model\Admin;

class Login
{
    public function index()
    {
        $from = input('get.from', '');
        $from = in_array($from, ['oj', 'study', 'score', 'cloud'], true) ? $from : '';
        if (!empty($_SESSION['admin_id'])) {
            $target = $from === 'oj' ? '/admin/oj/problem' : ($from ? '/admin/' . $from : '/admin/dashboard');
            return redirect($target);
        }
        return view('admin/login/index', ['from' => $from]);
    }

    public function doLogin()
    {
        $username = trim(input('post.username', ''));
        $password = input('post.password', '');
        $from     = input('post.from', '');
        $from     = in_array($from, ['oj', 'study', 'score', 'cloud'], true) ? $from : '';

        if (!$username || !$password) {
            return json(['code' => 0, 'msg' => '用户名和密码不能为空']);
        }

        $admin = Admin::where('username', $username)->find();
        if (!$admin || !$admin->checkPassword($password)) {
            return json(['code' => 0, 'msg' => '用户名或密码错误']);
        }

        $role = ($admin->role ?? 'super') === 'teacher' ? 'teacher' : 'super';

        $_SESSION['admin_id'] = $admin->id;
        $_SESSION['admin_user'] = [
            'id' => $admin->id,
            'username' => $admin->username,
            'real_name' => $admin->real_name,
            'role' => $role,
        ];

        $admin->save([
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);

        $url = $role === 'teacher' ? '/admin/hanwen' : ($from === 'oj' ? '/admin/oj/problem' : ($from ? '/admin/' . $from : '/admin/dashboard'));
        return json(['code' => 1, 'msg' => '登录成功', 'url' => $url]);
    }

    public function logout()
    {
        $_SESSION = [];
        session_destroy();
        return redirect('/');
    }
}

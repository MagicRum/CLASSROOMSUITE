<?php
namespace app\controller\admin;

use app\model\Admin;

class Account
{
    /**
     * 账号管理（仅超级管理员）
     */
    public function index()
    {
        $guard = $this->guard();
        if ($guard) {
            return $guard;
        }

        return view('admin/account/index', [
            'list' => Admin::order('id', 'asc')->select(),
            'selfId' => intval($_SESSION['admin_id'] ?? 0),
        ]);
    }

    /**
     * 新增普通教师账号
     */
    public function save()
    {
        $guard = $this->guard();
        if ($guard) {
            return $guard;
        }
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $username = trim((string) input('post.username', ''));
        $realName = trim((string) input('post.real_name', ''));
        $password = (string) input('post.password', '');

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            return json(['code' => 0, 'msg' => '账号需为 3-20 位字母、数字或下划线']);
        }
        if ($realName === '') {
            return json(['code' => 0, 'msg' => '请填写教师姓名']);
        }
        if (strlen($password) < 6) {
            return json(['code' => 0, 'msg' => '初始密码至少 6 位']);
        }
        if (Admin::where('username', $username)->count() > 0) {
            return json(['code' => 0, 'msg' => '该账号已存在']);
        }

        Admin::create([
            'username'  => $username,
            'password'  => $password,
            'real_name' => $realName,
            'role'      => 'teacher',
        ]);

        return json(['code' => 1, 'msg' => '教师账号已创建']);
    }

    /**
     * 重置普通教师密码
     */
    public function reset()
    {
        $guard = $this->guard();
        if ($guard) {
            return $guard;
        }
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $id = intval(input('post.id', 0));
        $password = (string) input('post.password', '');
        if (strlen($password) < 6) {
            return json(['code' => 0, 'msg' => '新密码至少 6 位']);
        }

        $admin = Admin::find($id);
        if (!$admin || ($admin->role ?? 'super') !== 'teacher') {
            return json(['code' => 0, 'msg' => '只能重置普通教师账号的密码']);
        }

        $admin->password = $password;
        $admin->save();

        return json(['code' => 1, 'msg' => '密码已重置']);
    }

    /**
     * 删除普通教师账号
     */
    public function delete()
    {
        $guard = $this->guard();
        if ($guard) {
            return $guard;
        }
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $id = intval(input('post.id', 0));
        if ($id === intval($_SESSION['admin_id'] ?? 0)) {
            return json(['code' => 0, 'msg' => '不能删除当前登录账号']);
        }

        $admin = Admin::find($id);
        if (!$admin || ($admin->role ?? 'super') !== 'teacher') {
            return json(['code' => 0, 'msg' => '只能删除普通教师账号']);
        }

        $admin->delete();
        return json(['code' => 1, 'msg' => '账号已删除']);
    }

    private function guard()
    {
        if (($_SESSION['admin_user']['role'] ?? 'super') !== 'super') {
            return json(['code' => 403, 'msg' => '仅超级管理员可管理账号']);
        }
        return null;
    }
}

<?php
// +----------------------------------------------------------------------
// | 账号权限与密码管理
// +----------------------------------------------------------------------

namespace app\controller\admin;

use think\facade\Db;

class Account extends Base
{
    public function index()
    {
        $admins = Db::name('admins')->order('id')->select()->toArray();
        return view('admin/account/index', [
            'admins' => $admins,
            'currentId' => (int)($_SESSION['admin_id'] ?? 0),
        ]);
    }

    public function save()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $username = trim((string)input('post.username', ''));
        $realName = trim((string)input('post.real_name', ''));
        $password = (string)input('post.password', '');
        if ($username === '' || strlen($password) < 6) {
            return $this->error('用户名不能为空，密码不少于 6 位');
        }
        if (Db::name('admins')->where('username', $username)->find()) {
            return $this->error('用户名已存在');
        }
        Db::name('admins')->insert([
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'real_name' => $realName ?: $username,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('账号已创建');
    }

    public function reset()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        $password = (string)input('post.password', '');
        if (strlen($password) < 6) {
            return $this->error('密码不少于 6 位');
        }
        if (!Db::name('admins')->where('id', $id)->find()) {
            return $this->error('账号不存在');
        }
        Db::name('admins')->where('id', $id)->update([
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('密码已重置');
    }

    public function delete()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $id = (int)input('post.id', 0);
        if ($id === (int)($_SESSION['admin_id'] ?? 0)) {
            return $this->error('不能删除当前登录账号');
        }
        if ((int)Db::name('admins')->count() <= 1) {
            return $this->error('至少保留一个管理员账号');
        }
        Db::name('admins')->where('id', $id)->delete();
        return $this->success('账号已删除');
    }

    public function password()
    {
        if ($r = $this->requirePost()) {
            return $r;
        }
        $old = (string)input('post.old_password', '');
        $new = (string)input('post.new_password', '');
        $confirm = (string)input('post.confirm_password', '');
        if (strlen($new) < 6) {
            return $this->error('新密码不少于 6 位');
        }
        if ($new !== $confirm) {
            return $this->error('两次输入的新密码不一致');
        }
        $admin = Db::name('admins')->where('id', (int)($_SESSION['admin_id'] ?? 0))->find();
        if (!$admin || !password_verify($old, $admin['password'])) {
            return $this->error('原密码不正确');
        }
        Db::name('admins')->where('id', $admin['id'])->update([
            'password' => password_hash($new, PASSWORD_DEFAULT),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        return $this->success('密码已修改，请重新登录', null, '/admin/logout');
    }
}

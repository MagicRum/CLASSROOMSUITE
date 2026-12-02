<?php
namespace app\controller\admin;

use app\model\Admin;

class Password
{
    public function index()
    {
        return view('admin/password/index', [
            'admin' => $_SESSION['admin_user'] ?? [],
        ]);
    }

    public function save()
    {
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }

        $old     = input('post.old_password', '');
        $new     = input('post.new_password', '');
        $confirm = input('post.confirm_password', '');

        if ($old === '' || $new === '' || $confirm === '') {
            return json(['code' => 0, 'msg' => '请完整填写原密码和新密码']);
        }
        if (strlen($new) < 6) {
            return json(['code' => 0, 'msg' => '新密码至少 6 位']);
        }
        if ($new !== $confirm) {
            return json(['code' => 0, 'msg' => '两次输入的新密码不一致']);
        }

        $admin = Admin::find(intval($_SESSION['admin_id'] ?? 0));
        if (!$admin) {
            return json(['code' => 0, 'msg' => '登录状态已失效，请重新登录']);
        }
        if (!$admin->checkPassword($old)) {
            return json(['code' => 0, 'msg' => '原密码不正确']);
        }

        $admin->password = $new;
        $admin->save();

        return json(['code' => 1, 'msg' => '密码已修改，请重新登录']);
    }
}

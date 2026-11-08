<?php
// +----------------------------------------------------------------------
// | 管理员认证中间件
// +----------------------------------------------------------------------

namespace app\middleware;

use Closure;
use think\Request;

class AdminAuth
{
    public function handle(Request $request, Closure $next)
    {
        $adminId = $_SESSION['admin_id'] ?? null;
        if (!$adminId) {
            // AJAX 请求返回 JSON，否则跳转登录
            if ($request->isAjax() || $request->isJson()) {
                return json(['code' => 401, 'msg' => '未登录，请先登录']);
            }
            // 登录统一在门户首页
            return redirect('/');
        }
        $role = $_SESSION['admin_user']['role'] ?? 'super';
        if ($role === 'teacher') {
            // 普通教师只允许浏览报名详情与修改本人密码
            $path = strtolower(trim($request->pathinfo(), '/'));
            $allowed = ['admin/logout', 'admin/password', 'admin/password/save', 'admin/hanwen'];
            if (!in_array($path, $allowed, true)) {
                if ($request->isAjax() || $request->isJson()) {
                    return json(['code' => 403, 'msg' => '当前账号仅可浏览报名详情']);
                }
                return redirect('/admin/hanwen');
            }
        }
        return $next($request);
    }
}

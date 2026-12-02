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
            // 普通教师可访问：登出、改密、翰文杯报名
            $allowed = ['admin/logout', 'admin/password', 'admin/password/save', 'admin/hanwen'];
            if (in_array($path, $allowed, true)) {
                return $next($request);
            }
            if ($request->isAjax() || $request->isJson()) {
                return json(['code' => 403, 'msg' => '当前账号无权限访问该模块']);
            }
            $isOj = strpos($path, 'admin/oj') === 0;
            if ($isOj) {
                return redirect('/admin/login?from=oj');
            }
            foreach (['study', 'score', 'cloud'] as $module) {
                if (strpos($path, 'admin/' . $module) === 0) {
                    return redirect('/admin/login?from=' . $module);
                }
            }
            return redirect('/admin/hanwen');
        }
        return $next($request);
    }
}

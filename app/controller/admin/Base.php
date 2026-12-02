<?php
namespace app\controller\admin;

use think\facade\Db;

class Base
{
    protected $admin;

    public function __construct()
    {
        $this->admin = $_SESSION['admin_user'] ?? null;
    }

    /**
     * 班级口径：当前班为主，往年班折叠为“历史记录”
     * 返回 classes(当前班)、history(历史班)、classId、isHistory、className、classRemark
     */
    protected function classScope()
    {
        $all = Db::name('classes')->order('id')->select()->toArray();
        $current = [];
        $history = [];
        foreach ($all as $c) {
            if (!empty($c['is_current'])) {
                $current[] = $c;
            } else {
                $history[] = $c;
            }
        }
        $classId = (int)input('get.class_id', 0);
        $valid = array_map('intval', array_column($all, 'id'));
        if (!in_array($classId, $valid, true)) {
            $classId = $current ? (int)$current[0]['id'] : ($all ? (int)$all[0]['id'] : 0);
        }
        $row = null;
        foreach ($all as $c) {
            if ((int)$c['id'] === $classId) {
                $row = $c;
                break;
            }
        }
        return [
            'classes' => $current,
            'history' => array_values(array_reverse($history)),
            'classId' => $classId,
            'isHistory' => $row ? empty($row['is_current']) : false,
            'className' => $row['class_name'] ?? '',
            'classRemark' => $row['remark'] ?? '',
        ];
    }

    /**
     * 操作成功（统一返回 JSON，前端 ajax 使用）
     */
    protected function success($msg = '操作成功', $data = null, $url = null)
    {
        return json([
            'code' => 1,
            'msg'  => $msg,
            'data' => $data,
            'url'  => $url,
        ]);
    }

    /**
     * 仅允许 POST 访问，降低 CSRF 与误触发风险
     */
    protected function requirePost()
    {
        if (!request()->isPost()) {
            return $this->error('请求方式不正确');
        }
        return null;
    }

    /**
     * 操作失败
     */
    protected function error($msg = '操作失败', $data = null)
    {
        return json([
            'code' => 0,
            'msg'  => $msg,
            'data' => $data,
        ]);
    }
}

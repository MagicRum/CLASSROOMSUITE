<?php
namespace app\controller\admin;

use think\facade\Db;

class Announcement
{
    /**
     * 新增或更新公告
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

        $id = intval(input('post.id', 0));
        $title = trim((string) input('post.title', ''));
        $content = trim((string) input('post.content', ''));
        if ($title === '') {
            return json(['code' => 0, 'msg' => '请填写公告标题']);
        }
        if (mb_strlen($title) > 120) {
            return json(['code' => 0, 'msg' => '公告标题不能超过 120 字']);
        }
        if (trim(strip_tags($content)) === '' && strpos($content, '<img') === false) {
            return json(['code' => 0, 'msg' => '请填写公告内容']);
        }

        $data = [
            'title'      => $title,
            'content'    => $content,
            'sort_order' => intval(input('post.sort_order', 0)),
            'start_time' => $this->normalizeTime(input('post.start_time', '')),
            'end_time'   => $this->normalizeTime(input('post.end_time', '')),
            'is_active'  => intval(input('post.is_active', 1)) === 1 ? 1 : 0,
            'update_time' => date('Y-m-d H:i:s'),
        ];

        if ($data['start_time'] !== '' && $data['end_time'] !== '' && $data['start_time'] > $data['end_time']) {
            return json(['code' => 0, 'msg' => '生效时间不能晚于失效时间']);
        }

        if ($id > 0) {
            if (!Db::name('announcements')->where('id', $id)->find()) {
                return json(['code' => 0, 'msg' => '公告不存在']);
            }
            Db::name('announcements')->where('id', $id)->update($data);
            return json(['code' => 1, 'msg' => '公告已更新']);
        }

        $data['create_time'] = date('Y-m-d H:i:s');
        Db::name('announcements')->insert($data);
        return json(['code' => 1, 'msg' => '公告已发布']);
    }

    /**
     * 删除公告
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
        if ($id <= 0 || !Db::name('announcements')->where('id', $id)->find()) {
            return json(['code' => 0, 'msg' => '公告不存在']);
        }
        Db::name('announcements')->where('id', $id)->delete();
        return json(['code' => 1, 'msg' => '公告已删除']);
    }

    /**
     * 上架 / 下架
     */
    public function toggle()
    {
        $guard = $this->guard();
        if ($guard) {
            return $guard;
        }
        if (!request()->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式不正确']);
        }
        $id = intval(input('post.id', 0));
        $row = Db::name('announcements')->where('id', $id)->find();
        if (!$row) {
            return json(['code' => 0, 'msg' => '公告不存在']);
        }
        $next = intval($row['is_active']) === 1 ? 0 : 1;
        Db::name('announcements')->where('id', $id)->update([
            'is_active'   => $next,
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        return json(['code' => 1, 'msg' => $next === 1 ? '公告已上架' : '公告已下架']);
    }

    /**
     * 仅超级管理员可操作
     */
    private function guard()
    {
        if (($_SESSION['admin_user']['role'] ?? 'super') !== 'super') {
            return json(['code' => 403, 'msg' => '仅超级管理员可管理公告']);
        }
        return null;
    }

    /**
     * datetime-local（2026-11-06T10:30）转标准时间，允许留空
     */
    private function normalizeTime($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $value = str_replace('T', ' ', $value);
        if (strlen($value) === 16) {
            $value .= ':00';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return '';
        }
        return $value;
    }
}

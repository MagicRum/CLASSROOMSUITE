<?php
// +----------------------------------------------------------------------
// | 系统设置（门户名称等）
// +----------------------------------------------------------------------

namespace app\controller\admin;

use app\service\AiService;

class Setting extends Base
{
    public function index()
    {
        return view('admin/setting/index', [
            'systemName' => system_name(),
        ]);
    }

    public function save()
    {
        $name = trim((string) input('post.system_name', ''));
        if ($name === '') {
            return $this->error('系统名称不能为空');
        }
        if (mb_strlen($name, 'UTF-8') > 20) {
            return $this->error('系统名称不能超过 20 个字');
        }
        if (!system_name_save($name)) {
            return $this->error('保存失败，请检查 runtime 目录的写入权限');
        }
        return $this->success('保存成功');
    }

    /**
     * AI 设置页
     */
    public function ai()
    {
        $c = AiService::config();
        $key = (string) $c['api_key'];
        $masked = '';
        if ($key !== '') {
            $masked = strlen($key) > 10
                ? substr($key, 0, 4) . '••••••' . substr($key, -4)
                : '••••••';
        }
        return view('admin/setting/ai', [
            'conf'      => $c,
            'hasKey'    => $key !== '',
            'keyMasked' => $masked,
            'aiReady'   => AiService::enabled(),
        ]);
    }

    /**
     * 保存 AI 配置
     */
    public function aiSave()
    {
        $ifPost = $this->requirePost();
        if ($ifPost) {
            return $ifPost;
        }
        $cur     = AiService::config();
        $base    = rtrim(trim((string) input('post.base_url', '')), '/');
        $model   = trim((string) input('post.model', ''));
        $key     = trim((string) input('post.api_key', ''));
        $timeout = (int) input('post.timeout', 20);
        $enabled = input('post.enabled', '0') === '1';

        if ($base === '' || !preg_match('#^https?://[^\s]+$#i', $base)) {
            return $this->error('Base URL 格式不正确，需以 http:// 或 https:// 开头');
        }
        if ($model === '') {
            return $this->error('模型名称不能为空');
        }
        $timeout = max(3, min(120, $timeout));
        // 留空表示沿用已保存的 Key
        if ($key === '') {
            $key = (string) $cur['api_key'];
        }
        $ok = ai_config_save([
            'enabled'  => $enabled,
            'base_url' => $base,
            'api_key'  => $key,
            'model'    => $model,
            'timeout'  => $timeout,
        ]);
        if (!$ok) {
            return $this->error('保存失败，请检查 runtime 目录的写入权限');
        }
        return $this->success('保存成功');
    }

    /**
     * 测试 AI 连接（可带表单中的临时值，未填则用已保存配置）
     */
    public function aiTest()
    {
        $ifPost = $this->requirePost();
        if ($ifPost) {
            return $ifPost;
        }
        $override = [
            'base_url' => trim((string) input('post.base_url', '')),
            'api_key'  => trim((string) input('post.api_key', '')),
            'model'    => trim((string) input('post.model', '')),
        ];
        $res = AiService::testConnection($override);
        return $res['ok']
            ? $this->success($res['msg'], ['reply' => $res['text']])
            : $this->error($res['msg']);
    }
}

<?php
// +----------------------------------------------------------------------
// | 可选大模型服务
// | 未配置 API Key 时自动降级为本地规则建议，不影响系统使用
// +----------------------------------------------------------------------

namespace app\service;

class AiService
{
    /**
     * 当前生效配置（后台设置 > .env）
     */
    public static function config()
    {
        return ai_config();
    }

    public static function enabled()
    {
        $c = self::config();
        return !empty($c['enabled']) && trim((string) $c['api_key']) !== '';
    }

    /**
     * 调用 OpenAI 兼容接口；失败返回 null，由调用方降级
     */
    public static function chat($system, $user, $maxTokens = 600)
    {
        if (!self::enabled()) {
            return null;
        }
        $res = self::request(self::config(), [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], $maxTokens);
        return $res['ok'] ? $res['text'] : null;
    }

    /**
     * 测试连接：返回 ['ok'=>bool,'msg'=>string,'text'=>string]
     */
    public static function testConnection(array $override = [])
    {
        $c = array_merge(self::config(), array_filter($override, function ($v) {
            return $v !== null && $v !== '';
        }));
        if (trim((string) $c['api_key']) === '') {
            return ['ok' => false, 'msg' => '请先填写 API Key', 'text' => ''];
        }
        if (trim((string) $c['base_url']) === '') {
            return ['ok' => false, 'msg' => '请先填写 Base URL', 'text' => ''];
        }
        $res = self::request($c, [
            ['role' => 'user', 'content' => '请回复"连接成功"四个字。'],
        ], 32);
        if ($res['ok']) {
            return ['ok' => true, 'msg' => '连接成功，模型可用', 'text' => $res['text']];
        }
        return ['ok' => false, 'msg' => $res['error'], 'text' => ''];
    }

    /**
     * 底层请求，统一返回 ['ok'=>bool,'text'=>string,'error'=>string]
     */
    private static function request(array $c, array $messages, $maxTokens)
    {
        $url = rtrim((string) $c['base_url'], '/') . '/chat/completions';
        $payload = [
            'model'       => (string) $c['model'],
            'messages'    => $messages,
            'temperature' => 0.4,
            'max_tokens'  => (int) $maxTokens,
        ];
        $ch = curl_init($url);
        $caFile = self::caFile();
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $c['api_key'],
            ],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => (int) $c['timeout'],
        ]);
        if ($caFile !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $caFile);
        }
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            return ['ok' => false, 'text' => '', 'error' => '网络请求失败：' . ($err ?: '未知错误')];
        }
        $data = json_decode($resp, true);
        if ($code < 200 || $code >= 300) {
            $msg = $data['error']['message'] ?? $data['message'] ?? mb_substr((string) $resp, 0, 160);
            return ['ok' => false, 'text' => '', 'error' => '接口返回 ' . $code . '：' . $msg];
        }
        $text = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return ['ok' => false, 'text' => '', 'error' => '接口返回内容为空，请检查模型名称是否正确'];
        }
        return ['ok' => true, 'text' => trim($text), 'error' => ''];
    }

    /**
     * CA 证书：优先 php.ini 配置，其次使用随项目附带的 cacert.pem
     */
    private static function caFile()
    {
        $ini = (string) ini_get('curl.cainfo');
        if ($ini !== '' && is_file($ini)) {
            return $ini;
        }
        $local = root_path() . 'tools/php/extras/ssl/cacert.pem';
        return is_file($local) ? $local : '';
    }

    /**
     * 学情诊断建议（本地规则）
     */
    public static function localStudyAdvice(array $p)
    {
        $name = $p['name'] ?? '该生';
        $avg = $p['avg'] ?? 0;
        $weak = $p['weak'] ?? [];
        $trend = $p['trend'] ?? '平稳';
        $weakTxt = $weak ? ('；薄弱知识点为' . implode('、', $weak)) : '；暂无明显薄弱点';

        $level = $avg >= 80 ? '整体掌握较好' : ($avg >= 65 ? '基础尚可、存在短板' : '基础薄弱、需要重点跟进');
        $advice = $name . '当前知识点平均掌握度 ' . $avg . ' 分，' . $level . $weakTxt . '；近 8 周投入呈' . $trend . '趋势。建议：';
        if ($avg < 65) {
            $advice .= '先补前置概念，安排 1 次一对一答疑；';
        }
        if ($weak) {
            $advice .= '针对' . $weak[0] . '布置基础巩固练习，要求提交用例设计说明；';
        }
        if ($trend === '下降') {
            $advice .= '关注近期学习投入下滑，及时与辅导员沟通；';
        }
        $advice .= '两周后用同一知识点小测复测，对比掌握度变化。';
        return $advice;
    }

    /**
     * 评分说明（本地规则）
     */
    public static function localScoreNote(array $items, $score)
    {
        $lost = [];
        foreach ($items as $i) {
            $gap = (float)$i['max_score'] - (float)$i['score'];
            if ($gap > 0) {
                $lost[] = $i['item'] . '扣 ' . $gap . ' 分';
            }
        }
        $level = $score >= 85 ? '质量较高' : ($score >= 70 ? '基本达标' : '需要返工');
        $note = '系统初评 ' . $score . ' 分，' . $level . '。';
        if ($lost) {
            $note .= '主要失分点：' . implode('；', $lost) . '。';
        } else {
            $note .= '各检查项均达到满分要求。';
        }
        $note .= '该结果仅作为初筛，最终成绩以教师复核为准。';
        return $note;
    }
}

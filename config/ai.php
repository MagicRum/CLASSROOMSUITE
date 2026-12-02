<?php
// +----------------------------------------------------------------------
// | AI 能力配置
// | 默认走本地算法；在 .env 中配置 [ai] 段后可启用大模型增强
// |   [ai]
// |   enabled = true
// |   base_url = https://api.openai.com/v1
// |   api_key = sk-xxx
// |   model = gpt-4o-mini
// |   api_token = cs-study-2026   （学情数据推送接口令牌）
// +----------------------------------------------------------------------

return [
    'enabled'   => (bool)env('ai.enabled', false),
    'base_url'  => env('ai.base_url', 'https://api.openai.com/v1'),
    'api_key'   => env('ai.api_key', ''),
    'model'     => env('ai.model', 'gpt-4o-mini'),
    'timeout'   => (int)env('ai.timeout', 20),
    'api_token' => env('ai.api_token', 'cs-study-2026'),
];

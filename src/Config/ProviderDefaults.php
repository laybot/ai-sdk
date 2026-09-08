<?php

declare(strict_types=1);

namespace LayBot\Ai\Config;

use LayBot\Ai\Exception\ConfigurationException;

final class ProviderDefaults
{
    /**
     * Provider 只定义协议默认值。
     *
     * base_uri 可在项目、实例或单次请求中覆盖。
     */
    private const PROVIDERS = [
        'laybot' => [
            'driver' => 'laybot',
            'base_uri' => 'https://api.laybot.cn',
            'endpoints' => [
                'chat' => '/v1/chat',
            ],
            'options' => [
                'require_done_token' => true,
            ],
        ],

        'openai' => [
            'driver' => 'openai',
            'base_uri' => 'https://api.openai.com',
            'endpoints' => [
                'chat' => '/v1/chat/completions',
                'responses' => '/v1/responses',
                'files' => '/v1/files',
                'batches' => '/v1/batches',
                'embeddings' => '/v1/embeddings',
                'images' => '/v1/images/generations',
                'fine_tuning' => '/v1/fine_tuning/jobs',
            ],
            'options' => [
                'require_done_token' => true,
                'require_finish_reason' => true,
            ],
        ],

        'deepseek' => [
            'driver' => 'deepseek',
            'base_uri' => 'https://api.deepseek.com',
            'endpoints' => [
                'chat' => '/chat/completions',
            ],
            'options' => [
                'require_done_token' => true,
            ],
        ],

        'ark' => [
            'driver' => 'ark',
            'base_uri' => 'https://ark.cn-beijing.volces.com',
            'endpoints' => [
                'chat' => '/api/v3/chat/completions',
                'responses' => '/api/v3/responses',
                'files' => '/api/v3/files',
            ],
            'options' => [
                'require_done_token' => true,
                'require_finish_reason' => true,
            ],
        ],

        'qwen' => [
            'driver' => 'qwen',
            'base_uri' =>
                'https://dashscope.aliyuncs.com/compatible-mode',
            'endpoints' => [
                'chat' => '/v1/chat/completions',
            ],
            'options' => [
                'require_done_token' => true,
            ],
        ],

        'xai' => [
            'driver' => 'xai',
            'base_uri' => 'https://api.x.ai',
            'endpoints' => [
                'chat' => '/v1/chat/completions',
            ],
            'options' => [
                'require_done_token' => true,
            ],
        ],

        'groq' => [
            'driver' => 'groq',
            'base_uri' => 'https://api.groq.com',
            'endpoints' => [
                'chat' => '/openai/v1/chat/completions',
            ],
            'options' => [
                'require_done_token' => true,
            ],
        ],

        'gemini' => [
            'driver' => 'gemini',
            'base_uri' =>
                'https://generativelanguage.googleapis.com',
            'endpoints' => [
                'chat' =>
                    '/v1beta/models/{model}:generateContent',
                'chat_stream' =>
                    '/v1beta/models/{model}:streamGenerateContent',
            ],
        ],

        'anthropic' => [
            'driver' => 'anthropic',
            'base_uri' => 'https://api.anthropic.com',
            'headers' => [
                'Anthropic-Version' => '2023-06-01',
            ],
            'endpoints' => [
                'chat' => '/v1/messages',
            ],
        ],

        'volc-speech' => [
            'driver' => 'volc-speech',
            'base_uri' => 'https://openspeech.bytedance.com',

            'endpoints' => [
                /*
                 * TTS。
                 */
                'tts_sse' =>
                    '/api/v3/tts/unidirectional/sse',

                'tts_chunked' =>
                    '/api/v3/tts/unidirectional',

                'tts_bidirectional' =>
                    '/api/v3/tts/bidirection',

                'tts_get_voice' =>
                    '/api/v3/tts/get_voice',

                /*
                 * AUC 文件语音识别。
                 */
                'auc_submit' =>
                    '/api/v3/auc/bigmodel/submit',

                'auc_query' =>
                    '/api/v3/auc/bigmodel/query',

                'auc_flash' =>
                    '/api/v3/auc/bigmodel/recognize/flash',

                /*
                 * SAUC 实时语音识别。
                 */
                'sauc_nostream' =>
                    '/api/v3/sauc/bigmodel_nostream',

                'sauc_async' =>
                    '/api/v3/sauc/bigmodel_async',
            ],
            'options' => [
                /*
                 * 通用SDK不绑定具体TTS套餐。
                 * 项目必须配置，或每次请求显式传入。
                 * 'tts_resource_id' => 'seed-icl-2.0',
                 * 'tts_model' => 'seed-tts-2.0-standard',
                 */
                'tts_resource_id' => null,
                'tts_model' => null,

                'auc_resource_id' => 'volc.seedasr.auc',
                'sauc_resource_id' => 'volc.seedasr.sauc.duration',
                /*
                 * 双向协议需完成正式账号验证后再升为stable。
                 */
                'tts_bidirectional_stability' => 'experimental',
                'sauc_stability' => 'experimental',
            ],
        ],

    ];

    public static function get(string $provider): array
    {
        $provider = strtolower(trim($provider));

        /*
         * Claude 是产品名称，Anthropic 是协议供应商名称。
         * 两个名称最终使用相同协议实现。
         */
        if ($provider === 'claude') {
            $defaults = self::PROVIDERS['anthropic'];
            $defaults['driver'] = 'anthropic';

            return $defaults;
        }

        if (!isset(self::PROVIDERS[$provider])) {
            throw new ConfigurationException(
                "unknown provider: {$provider}"
            );
        }

        return self::PROVIDERS[$provider];
    }


    public static function has(string $provider): bool
    {
        $provider = strtolower(trim($provider));

        return $provider === 'claude'
            || isset(self::PROVIDERS[$provider]);
    }


    private function __construct()
    {
    }
}

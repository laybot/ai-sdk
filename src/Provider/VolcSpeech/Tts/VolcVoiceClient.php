<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\DTO\Tts\VoiceResult;
use LayBot\Ai\Exception\ConfigurationException;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Support\Header;

final class VolcVoiceClient
{
    private readonly HttpRuntime $runtime;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    /**
     * 查询音色状态。
     *
     * 默认请求体：
     *
     * {
     *   "speaker_id": "S_xxx"
     * }
     *
     * 若账号协议要求其他字段，可通过 $options['request']
     * 完整覆盖或补充。
     */
    public function get(
        string $speakerId,
        array $options = []
    ): VoiceResult {
        if (trim($speakerId) === '') {
            throw new \InvalidArgumentException(
                'speaker ID is required'
            );
        }

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare([
                ...$options,
                'retry' => false,
                'idempotent' => false,
            ]);

        $request = array_replace(
            [
                'speaker_id' => $speakerId,
            ],
            is_array($options['request'] ?? null)
                ? $options['request']
                : []
        );

        $resourceId = $options['resource_id']
            ?? $effective->option(
                'tts_resource_id'
            );

        if (
            !is_string($resourceId)
            || trim($resourceId) === ''
        ) {
            throw new ConfigurationException(
                'TTS resource_id is required for get_voice'
            );
        }

        $resourceId = trim($resourceId);

        $clientRequestId = (string)(
            $options['request_id']
            ?? self::uuidV4()
        );

        $httpOptions['headers'] = Header::merge(
            (array)($httpOptions['headers'] ?? []),
            [
                'X-Api-Resource-Id' => $resourceId,
                'X-Api-Request-Id' => $clientRequestId,
            ]
        );

        try {
            $response = $http->request(
                'POST',
                (string)(
                    $options['endpoint']
                    ?? $effective->endpoint(
                    'tts_get_voice'
                )
                ),
                array_merge(
                    $httpOptions,
                    ['json' => $request]
                )
            );

            $json = $response->jsonArray();

            $code = isset($json['code'])
                ? (int)$json['code']
                : 0;

            /*
             * 部分 get_voice 响应未使用统一 code 外层，
             * 因此仅在明确返回非零 code 时判错。
             */
            if (
                array_key_exists('code', $json)
                && !in_array(
                    $code,
                    [0, 20_000_000],
                    true
                )
            ) {
                throw new ProviderException(
                    message: (string)(
                        $json['message']
                        ?? 'get_voice failed'
                    ),
                    provider: $effective->name,
                    providerCode: (string)$code,
                    requestId:
                    $response->requestId()
                    ?? $clientRequestId,
                    httpStatus: $response->status,
                );
            }

            $data = is_array($json['data'] ?? null)
                ? $json['data']
                : $json;

            $returnedSpeakerId = (string)(
                $data['speaker_id']
                ?? $data['speaker']
                ?? $speakerId
            );

            if ($returnedSpeakerId === '') {
                throw new ProtocolException(
                    'get_voice response has no speaker ID'
                );
            }

            return new VoiceResult(
                speakerId: $returnedSpeakerId,
                status: (int)($data['status'] ?? 0),
                modelType: isset($data['model_type'])
                    ? (int)$data['model_type']
                    : null,
                modelVersion: isset(
                    $data['model_version']
                )
                    ? (int)$data['model_version']
                    : null,
                language: is_string(
                    $data['language'] ?? null
                )
                    ? $data['language']
                    : null,
                createTime: isset($data['create_time'])
                    ? (int)$data['create_time']
                    : null,
                availableTrainingTimes: isset(
                    $data['available_training_times']
                )
                    ? (int)$data[
                    'available_training_times'
                    ]
                    : null,
                speakerStatus: is_array(
                    $data['speaker_status'] ?? null
                )
                    ? array_values(
                        $data['speaker_status']
                    )
                    : [],
                providerLogId:
                $response->headerLine('X-Tt-Logid')
                    ?: null,
                raw: $json,
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr(
            (ord($bytes[6]) & 0x0f) | 0x40
        );

        $bytes[8] = chr(
            (ord($bytes[8]) & 0x3f) | 0x80
        );

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20)
        );
    }
}

<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

use LayBot\Ai\Enum\RealtimeAsrEndpoint;
use LayBot\Ai\Exception\ValidationException;

final class RealtimeAsrRequest
{
    /**
     * @param array<string,mixed> $options
     * @param array<string,mixed> $user
     */
    public function __construct(
        public readonly RealtimeAsrEndpoint $endpoint,
        public readonly string $resourceId,
        public readonly AsrAudioConfig $audio,
        public readonly ?string $uid = null,
        public readonly ?string $requestId = null,
        public readonly array $options = [],
        public readonly array $user = [],
    ) {
        if (trim($this->resourceId) === '') {
            throw new ValidationException(
                'realtime ASR resource ID is required'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        $endpoint = RealtimeAsrEndpoint::fromMixed(
            $values['endpoint']
            ?? RealtimeAsrEndpoint::ASYNC
        );

        $audio = $values['audio'] ?? [];

        if ($audio instanceof AsrAudioConfig) {
            $audioConfig = $audio;
        } elseif (is_array($audio)) {
            $audioConfig = AsrAudioConfig::fromArray($audio);
        } else {
            throw new ValidationException(
                'realtime ASR audio must be an object'
            );
        }

        return new self(
            endpoint: $endpoint,
            resourceId: (string)(
                $values['resource_id']
                ?? $values['resourceId']
                ?? 'volc.seedasr.sauc.duration'
            ),
            audio: $audioConfig,
            uid: self::nullableString(
                $values['uid'] ?? null
            ),
            requestId: self::nullableString(
                $values['request_id']
                ?? $values['requestId']
                ?? null
            ),
            options: is_array($values['request'] ?? null)
                ? $values['request']
                : (
                is_array($values['options'] ?? null)
                    ? $values['options']
                    : []
                ),
            user: is_array($values['user'] ?? null)
                ? $values['user']
                : [],
        );
    }

    public function effectiveRequestId(): string
    {
        return $this->requestId ?? self::uuidV4();
    }

    public function toPayload(): array
    {
        $request = array_replace(
            [
                'model_name' => 'bigmodel',
                'enable_itn' => true,
                'enable_punc' => true,
            ],
            $this->normalizeRequestOptions($this->options)
        );

        $user = $this->user;

        if ($this->uid !== null && !isset($user['uid'])) {
            $user['uid'] = $this->uid;
        }

        $payload = [
            'audio' => $this->audio->toArray(),
            'request' => $request,
        ];

        if ($user !== []) {
            $payload['user'] = $user;
        }

        return $payload;
    }

    private function normalizeRequestOptions(
        array $options
    ): array {
        if (
            isset($options['sensitive_words_filter'])
            && is_array(
                $options['sensitive_words_filter']
            )
        ) {
            $options['sensitive_words_filter'] =
                json_encode(
                    $options['sensitive_words_filter'],
                    JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                );
        }

        if (is_array($options['corpus'] ?? null)) {
            $corpus = $options['corpus'];

            if (
                isset($corpus['context'])
                && is_array($corpus['context'])
            ) {
                $corpus['context'] = json_encode(
                    $corpus['context'],
                    JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                );
            }

            $options['corpus'] = $corpus;
        }

        return $options;
    }

    private static function nullableString(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);

        return $value === '' ? null : $value;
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

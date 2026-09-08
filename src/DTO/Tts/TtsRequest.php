<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

use LayBot\Ai\Exception\ValidationException;

final class TtsRequest
{
    public function __construct(
        public readonly string $text,
        public readonly string $speaker,
        public readonly ?string $resourceId = null,
        public readonly ?string $model = null,
        public readonly TtsAudioConfig $audio =
        new TtsAudioConfig(),
        public readonly ?string $uid = null,
        public readonly ?string $requestId = null,
        public readonly array $additions = [],
        public readonly array $requestParameters = [],
        public readonly array $user = [],
    ) {
        if (trim($this->text) === '') {
            throw new ValidationException(
                'TTS text is required'
            );
        }

        if (trim($this->speaker) === '') {
            throw new ValidationException(
                'TTS speaker is required'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        $audio = $values['audio']
            ?? $values['audio_params']
            ?? [];

        $audioConfig = $audio instanceof TtsAudioConfig
            ? $audio
            : TtsAudioConfig::fromArray(
                is_array($audio) ? $audio : []
            );

        return new self(
            text: (string)($values['text'] ?? ''),
            speaker: (string)($values['speaker'] ?? ''),
            resourceId: self::nullableString(
                $values['resource_id']
                ?? $values['resourceId']
                ?? null
            ),
            model: self::nullableString(
                $values['model'] ?? null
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
            additions: is_array(
                $values['additions'] ?? null
            )
                ? $values['additions']
                : [],
            requestParameters: is_array(
                $values['request_parameters']
                ?? $values['req_params']
                ?? null
            )
                ? (
                    $values['request_parameters']
                    ?? $values['req_params']
                )
                : [],
            user: is_array($values['user'] ?? null)
                ? $values['user']
                : [],
        );
    }

    public function withDefaults(
        ?string $resourceId,
        ?string $model
    ): self {
        $resolvedResourceId = $this->resourceId
            ?? self::nullableString($resourceId);

        $resolvedModel = $this->model
            ?? self::nullableString($model);

        if ($resolvedResourceId === null) {
            throw new ValidationException(
                'TTS resource_id is required in request '
                . 'or provider options.tts_resource_id'
            );
        }

        if ($resolvedModel === null) {
            throw new ValidationException(
                'TTS model is required in request '
                . 'or provider options.tts_model'
            );
        }

        return new self(
            text: $this->text,
            speaker: $this->speaker,
            resourceId: $resolvedResourceId,
            model: $resolvedModel,
            audio: $this->audio,
            uid: $this->uid,
            requestId: $this->requestId,
            additions: $this->additions,
            requestParameters: $this->requestParameters,
            user: $this->user,
        );
    }

    public function toPayload(): array
    {
        if (
            $this->resourceId === null
            || $this->model === null
        ) {
            throw new ValidationException(
                'TTS request has not been resolved with provider defaults'
            );
        }

        $requestParameters = array_replace(
            $this->requestParameters,
            [
                'text' => $this->text,
                'speaker' => $this->speaker,
                'audio_params' =>
                    $this->audio->toArray(),
                'model' => $this->model,
            ]
        );

        if ($this->additions !== []) {
            $requestParameters['additions'] =
                json_encode(
                    $this->additions,
                    JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_PRESERVE_ZERO_FRACTION
                );
        }

        $user = $this->user;

        if (
            $this->uid !== null
            && !isset($user['uid'])
        ) {
            $user['uid'] = $this->uid;
        }

        $payload = [
            'req_params' => $requestParameters,
        ];

        if ($user !== []) {
            $payload['user'] = $user;
        }

        return $payload;
    }

    public function effectiveRequestId(): string
    {
        return $this->requestId ?? self::uuidV4();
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

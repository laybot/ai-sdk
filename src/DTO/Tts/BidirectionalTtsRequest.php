<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

use LayBot\Ai\Exception\ValidationException;

final class BidirectionalTtsRequest
{

    /**
     * 双向流式 TTS 启动 Session 时不要求完整文本。
     * 文本后续通过 appendText() 连续发送。
     *
     * @param array<string,mixed> $additions
     * @param array<string,mixed> $requestParameters
     * @param array<string,mixed> $user
     * public readonly string $model = 'seed-tts-2.0-standard',
     */
    public function __construct(
        public readonly string $speaker,
        public readonly ?string $model = null,
        public readonly TtsAudioConfig $audio =
        new TtsAudioConfig(
            format: 'pcm',
            sampleRate: 24000,
            bitRate: null
        ),
        public readonly ?string $uid = null,
        public readonly ?string $sessionId = null,
        public readonly array $additions = [],
        public readonly array $requestParameters = [],
        public readonly array $user = [],
    ) {
        if (trim($this->speaker) === '') {
            throw new ValidationException(
                'bidirectional TTS speaker is required'
            );
        }

        if (
            $this->model !== null
            && trim($this->model) === ''
        ) {
            throw new ValidationException(
                'bidirectional TTS model cannot be empty'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        $audio = $values['audio']
            ?? $values['audio_params']
            ?? [
                'format' => 'pcm',
                'sample_rate' => 24000,
                'bit_rate' => null,
            ];

        if ($audio instanceof TtsAudioConfig) {
            $audioConfig = $audio;
        } elseif (is_array($audio)) {
            $audioConfig = TtsAudioConfig::fromArray($audio);
        } else {
            throw new ValidationException(
                'bidirectional TTS audio must be an array'
            );
        }

        return new self(
            speaker: (string)($values['speaker'] ?? ''),
            model: self::nullableString(
                $values['model'] ?? null
            ),
            audio: $audioConfig,
            uid: self::nullableString(
                $values['uid'] ?? null
            ),
            sessionId: self::nullableString(
                $values['session_id']
                ?? $values['sessionId']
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
    public function withDefaultModel(
        ?string $model
    ): self {
        $resolved = $this->model;

        if (
            $resolved === null
            || trim($resolved) === ''
        ) {
            $resolved = is_string($model)
            && trim($model) !== ''
                ? trim($model)
                : null;
        }

        if ($resolved === null) {
            throw new ValidationException(
                'bidirectional TTS model is required in request '
                . 'or provider options.tts_model'
            );
        }

        return new self(
            speaker: $this->speaker,
            model: $resolved,
            audio: $this->audio,
            uid: $this->uid,
            sessionId: $this->sessionId,
            additions: $this->additions,
            requestParameters:
            $this->requestParameters,
            user: $this->user,
        );
    }

    public function effectiveSessionId(): string
    {
        return $this->sessionId ?? self::uuidV4();
    }

    /**
     * StartSession 事件的 Payload。
     */
    public function startSessionPayload(): array
    {
        if ($this->model === null) {
            throw new ValidationException(
                'bidirectional TTS model has not been resolved'
            );
        }
        $parameters = array_replace(
            [
                'speaker' => $this->speaker,
                'model' => $this->model,
                'audio_params' => $this->audio->toArray(),
            ],
            $this->requestParameters
        );

        $parameters['speaker'] = $this->speaker;
        $parameters['model'] = $this->model;
        $parameters['audio_params'] =
            $this->audio->toArray();

        if ($this->additions !== []) {
            $parameters['additions'] = json_encode(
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
            'req_params' => $parameters,
        ];

        if ($user !== []) {
            $payload['user'] = $user;
        }

        return $payload;
    }

    /**
     * TaskRequest 事件的 Payload。
     */
    public function taskPayload(string $text): array
    {
        if ($text === '') {
            throw new ValidationException(
                'bidirectional TTS text chunk cannot be empty'
            );
        }

        return [
            'req_params' => [
                'text' => $text,
            ],
        ];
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

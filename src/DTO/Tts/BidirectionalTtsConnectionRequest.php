<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class BidirectionalTtsConnectionRequest
{
    //$resourceId='seed-icl-2.0
    public function __construct(
        public readonly ?string $resourceId = null,
        public readonly ?string $connectId = null,
        public readonly float $connectTimeout = 10.0,
        public readonly float $idleTimeout = 180.0,
        public readonly float $pingInterval = 30.0,
        public readonly float $closeTimeout = 5.0,
        public readonly int $maxMessageBytes = 16_777_216,
        public readonly int $lowWaterMark = 1_048_576,
        public readonly int $highWaterMark = 4_194_304,
        public readonly int $hardBufferLimit = 16_777_216,
    ) {
        if (
            $this->resourceId !== null
            && trim($this->resourceId) === ''
        ) {
            throw new \InvalidArgumentException(
                'TTS connection resource ID cannot be empty'
            );
        }
        if (
            $this->connectTimeout <= 0
            || $this->idleTimeout < 0
            || $this->pingInterval < 0
            || $this->closeTimeout <= 0
        ) {
            throw new \InvalidArgumentException(
                'invalid TTS connection timeout'
            );
        }

        if (
            $this->lowWaterMark < 0
            || $this->highWaterMark < 1
            || $this->lowWaterMark
            >= $this->highWaterMark
            || $this->hardBufferLimit
            < $this->highWaterMark
        ) {
            throw new \InvalidArgumentException(
                'invalid TTS connection buffer limits'
            );
        }
    }
    public function withDefaultResourceId(
        ?string $resourceId
    ): self {
        $resolved = $this->resourceId;

        if (
            $resolved === null
            || trim($resolved) === ''
        ) {
            $resolved = is_string($resourceId)
            && trim($resourceId) !== ''
                ? trim($resourceId)
                : null;
        }

        if ($resolved === null) {
            throw new \InvalidArgumentException(
                'TTS resource_id is required in request '
                . 'or provider options.tts_resource_id'
            );
        }

        return new self(
            resourceId: $resolved,
            connectId: $this->connectId,
            connectTimeout: $this->connectTimeout,
            idleTimeout: $this->idleTimeout,
            pingInterval: $this->pingInterval,
            closeTimeout: $this->closeTimeout,
            maxMessageBytes: $this->maxMessageBytes,
            lowWaterMark: $this->lowWaterMark,
            highWaterMark: $this->highWaterMark,
            hardBufferLimit:
            $this->hardBufferLimit,
        );
    }

    public static function fromArray(array $values): self
    {
        return new self(
            resourceId: self::nullableString(
                $values['resource_id']
                ?? $values['resourceId']
                ?? null
            ),
            connectId: self::nullableString(
                $values['connect_id']
                ?? $values['connectId']
                ?? null
            ),
            connectTimeout: (float)(
                $values['connect_timeout'] ?? 10
            ),
            idleTimeout: (float)(
                $values['idle_timeout'] ?? 180
            ),
            pingInterval: (float)(
                $values['ping_interval'] ?? 30
            ),
            closeTimeout: (float)(
                $values['close_timeout'] ?? 5
            ),
            maxMessageBytes: (int)(
                $values['max_message_bytes']
                ?? 16_777_216
            ),
            lowWaterMark: (int)(
                $values['low_water_mark']
                ?? 1_048_576
            ),
            highWaterMark: (int)(
                $values['high_water_mark']
                ?? 4_194_304
            ),
            hardBufferLimit: (int)(
                $values['hard_buffer_limit']
                ?? 16_777_216
            ),
        );
    }

    public function effectiveConnectId(): string
    {
        return $this->connectId ?? self::uuidV4();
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

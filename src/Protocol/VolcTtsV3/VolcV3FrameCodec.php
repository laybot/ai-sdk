<?php
declare(strict_types=1);

namespace LayBot\Ai\Protocol\VolcTtsV3;

use LayBot\Ai\Enum\VolcV3Compression;
use LayBot\Ai\Enum\VolcV3Event;
use LayBot\Ai\Enum\VolcV3MessageType;
use LayBot\Ai\Enum\VolcV3Serialization;
use LayBot\Ai\Exception\ProtocolException;

final class VolcV3FrameCodec
{
    private const VERSION = 1;
    private const HEADER_WORDS = 1;

    /**
     * 事件字段存在标志。
     */
    private const FLAG_EVENT = 0x04;

    public function __construct(
        private readonly int $maxPayloadBytes =
        16_777_216,
        private readonly int $maxInflatedBytes =
        67_108_864,
    ) {
        if (
            $this->maxPayloadBytes < 1
            || $this->maxInflatedBytes < 1
        ) {
            throw new \InvalidArgumentException(
                'Volc V3 payload limits must be positive'
            );
        }
    }

    /**
     * 编码客户端 JSON 事件。
     *
     * Session 级事件必须传入 sessionId；
     * Connection 级事件必须不传 sessionId。
     */
    public function encodeJsonEvent(
        VolcV3Event $event,
        mixed $payload = null,
        ?string $sessionId = null,
        VolcV3Compression $compression =
        VolcV3Compression::GZIP,
    ): string {
        $this->assertSessionScope(
            $event,
            $sessionId
        );

        $payload ??= (object)[];

        try {
            $json = json_encode(
                $payload,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
            );
        } catch (\JsonException $error) {
            throw new ProtocolException(
                'failed to encode Volc V3 JSON: '
                . $error->getMessage(),
                previous: $error
            );
        }

        if (strlen($json) > $this->maxInflatedBytes) {
            throw new ProtocolException(
                'Volc V3 JSON exceeds uncompressed size limit'
            );
        }

        $encodedPayload = $compression
        === VolcV3Compression::GZIP
            ? gzencode($json)
            : $json;

        if ($encodedPayload === false) {
            throw new ProtocolException(
                'failed to gzip Volc V3 payload'
            );
        }

        if (
            strlen($encodedPayload)
            > $this->maxPayloadBytes
        ) {
            throw new ProtocolException(
                'Volc V3 encoded payload exceeds limit'
            );
        }

        $header = chr(
            (self::VERSION << 4)
            | self::HEADER_WORDS
        );

        $header .= chr(
            (VolcV3MessageType::CLIENT_FULL_REQUEST->value
                << 4)
            | self::FLAG_EVENT
        );

        $header .= chr(
            (VolcV3Serialization::JSON->value << 4)
            | $compression->value
        );

        $header .= "\x00";

        $body = pack('N', $event->value);

        if ($event->sessionScoped()) {
            $sessionId = (string)$sessionId;
            $sessionLength = strlen($sessionId);

            if ($sessionLength < 1) {
                throw new ProtocolException(
                    'session-scoped Volc V3 event has no session ID'
                );
            }

            $body .= pack('N', $sessionLength)
                . $sessionId;
        }

        $body .= pack('N', strlen($encodedPayload))
            . $encodedPayload;

        return $header . $body;
    }

    public function decode(string $bytes): VolcV3Frame
    {
        if (strlen($bytes) < 4) {
            throw new ProtocolException(
                'Volc V3 frame is shorter than header'
            );
        }

        $first = ord($bytes[0]);
        $second = ord($bytes[1]);
        $third = ord($bytes[2]);

        $version = $first >> 4;
        $headerWords = $first & 0x0f;
        $headerSize = $headerWords * 4;

        if ($version !== self::VERSION) {
            throw new ProtocolException(
                "unsupported Volc V3 version: {$version}"
            );
        }

        if (
            $headerWords < 1
            || $headerSize > strlen($bytes)
        ) {
            throw new ProtocolException(
                'invalid Volc V3 header size'
            );
        }

        $messageTypeValue = $second >> 4;
        $flags = $second & 0x0f;

        $messageType = VolcV3MessageType::tryFrom(
            $messageTypeValue
        );

        if ($messageType === null) {
            throw new ProtocolException(
                sprintf(
                    'unsupported Volc V3 message type: 0x%X',
                    $messageTypeValue
                )
            );
        }

        if (
            $messageType
            === VolcV3MessageType::CLIENT_FULL_REQUEST
        ) {
            throw new ProtocolException(
                'unexpected client Volc V3 frame received from server'
            );
        }

        $serializationValue = $third >> 4;

        $compressionValue = $third & 0x0f;

        $serialization = VolcV3Serialization::tryFrom(
            $serializationValue
        );

        $compression = VolcV3Compression::tryFrom(
            $compressionValue
        );

        if ($serialization === null) {
            throw new ProtocolException(
                "unsupported Volc V3 serialization: {$serializationValue}"
            );
        }

        if ($compression === null) {
            throw new ProtocolException(
                "unsupported Volc V3 compression: {$compressionValue}"
            );
        }

        $cursor = $headerSize;
        $sequence = null;
        $event = null;
        $sessionId = null;
        $connectionId = null;
        $errorCode = null;

        if (($flags & 0x01) !== 0) {
            $sequence = $this->readInt32(
                $bytes,
                $cursor,
                'sequence'
            );

            $cursor += 4;
        }

        if (($flags & self::FLAG_EVENT) !== 0) {
            $event = $this->readInt32(
                $bytes,
                $cursor,
                'event'
            );

            $cursor += 4;

            if (in_array(
                $event,
                [
                    VolcV3Event::CONNECTION_STARTED->value,
                    VolcV3Event::CONNECTION_FAILED->value,
                    VolcV3Event::CONNECTION_FINISHED->value,
                ],
                true
            )) {
                $connectionLength = $this->readUInt32(
                    $bytes,
                    $cursor,
                    'connection ID length'
                );

                $cursor += 4;

                if (
                    $connectionLength < 1
                    || $connectionLength > 4096
                ) {
                    throw new ProtocolException(
                        'invalid Volc V3 connection ID length'
                    );
                }

                $this->requireBytes(
                    $bytes,
                    $cursor,
                    $connectionLength,
                    'connection ID'
                );

                $connectionId = substr(
                    $bytes,
                    $cursor,
                    $connectionLength
                );

                $cursor += $connectionLength;

                if (
                    preg_match('//u', $connectionId) !== 1
                ) {
                    throw new ProtocolException(
                        'Volc V3 connection ID is not valid UTF-8'
                    );
                }
            } elseif (
                VolcV3Event::isSessionScopedValue($event)
            ) {
                $sessionLength = $this->readUInt32(
                    $bytes,
                    $cursor,
                    'session ID length'
                );

                $cursor += 4;

                if (
                    $sessionLength < 1
                    || $sessionLength > 4096
                ) {
                    throw new ProtocolException(
                        'invalid Volc V3 session ID length'
                    );
                }

                $this->requireBytes(
                    $bytes,
                    $cursor,
                    $sessionLength,
                    'session ID'
                );

                $sessionId = substr(
                    $bytes,
                    $cursor,
                    $sessionLength
                );

                $cursor += $sessionLength;

                if (
                    preg_match('//u', $sessionId) !== 1
                ) {
                    throw new ProtocolException(
                        'Volc V3 session ID is not valid UTF-8'
                    );
                }
            }
        }


        if (
            $messageType
            === VolcV3MessageType::SERVER_ERROR_RESPONSE
        ) {
            $errorCode = $this->readInt32(
                $bytes,
                $cursor,
                'error code'
            );

            $cursor += 4;
        }

        $payloadSize = $this->readUInt32(
            $bytes,
            $cursor,
            'payload size'
        );

        $cursor += 4;

        if ($payloadSize > $this->maxPayloadBytes) {
            throw new ProtocolException(
                'Volc V3 payload exceeds configured limit'
            );
        }

        $this->requireBytes(
            $bytes,
            $cursor,
            $payloadSize,
            'payload'
        );

        $end = $cursor + $payloadSize;

        $totalBytes = strlen($bytes);

        if ($end !== $totalBytes) {
            throw new ProtocolException(sprintf(
                'Volc V3 frame contains trailing bytes: '
                . 'message_type=0x%X flags=0x%X event=%s '
                . 'header_size=%d payload_size=%d '
                . 'payload_offset=%d expected_end=%d '
                . 'total_bytes=%d trailing_bytes=%d '
                . 'prefix_hex=%s',
                $messageType->value,
                $flags,
                $event === null ? 'null' : (string)$event,
                $headerSize,
                $payloadSize,
                $cursor,
                $end,
                $totalBytes,
                max(0, $totalBytes - $end),
                bin2hex(substr($bytes, 0, 64))
            ));
        }

        $payload = substr(
            $bytes,
            $cursor,
            $payloadSize
        );

        if ($compression === VolcV3Compression::GZIP) {
            $inflated = gzdecode(
                $payload,
                $this->maxInflatedBytes + 1
            );

            if ($inflated === false) {
                throw new ProtocolException(
                    'failed to decompress Volc V3 payload'
                );
            }

            if (
                strlen($inflated)
                > $this->maxInflatedBytes
            ) {
                throw new ProtocolException(
                    'inflated Volc V3 payload exceeds limit'
                );
            }

            $payload = $inflated;
        }

        return new VolcV3Frame(
            version: $version,
            headerSizeBytes: $headerSize,
            messageType: $messageType,
            flags: $flags,
            serialization: $serialization,
            compression: $compression,
            sequence: $sequence,
            event: $event,
            sessionId: $sessionId,
            payload: $payload,
            errorCode: $errorCode,
            connectionId: $connectionId,
        );
    }

    private function assertSessionScope(
        VolcV3Event $event,
        ?string $sessionId
    ): void {
        if (
            $event->sessionScoped()
            && ($sessionId === null || $sessionId === '')
        ) {
            throw new ProtocolException(
                "event {$event->value} requires session ID"
            );
        }

        if (
            !$event->sessionScoped()
            && $sessionId !== null
        ) {
            throw new ProtocolException(
                "event {$event->value} must not contain session ID"
            );
        }
    }

    private function readInt32(
        string $bytes,
        int $offset,
        string $field
    ): int {
        $value = $this->readUInt32(
            $bytes,
            $offset,
            $field
        );

        return $value >= 0x80000000
            ? $value - 0x100000000
            : $value;
    }

    private function readUInt32(
        string $bytes,
        int $offset,
        string $field
    ): int {
        $this->requireBytes(
            $bytes,
            $offset,
            4,
            $field
        );

        $value = unpack(
            'Nvalue',
            substr($bytes, $offset, 4)
        );

        return (int)$value['value'];
    }

    private function requireBytes(
        string $bytes,
        int $offset,
        int $length,
        string $field
    ): void {
        if (
            $offset < 0
            || $length < 0
            || strlen($bytes) - $offset < $length
        ) {
            throw new ProtocolException(
                "incomplete Volc V3 {$field}"
            );
        }
    }
}

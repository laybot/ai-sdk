<?php
declare(strict_types=1);

namespace LayBot\Ai\Protocol\VolcAsrV3;

use LayBot\Ai\Enum\VolcAsrV3Compression;
use LayBot\Ai\Enum\VolcAsrV3MessageType;
use LayBot\Ai\Enum\VolcAsrV3Serialization;
use LayBot\Ai\Exception\ProtocolException;

final class VolcAsrV3FrameCodec
{
    private const VERSION = 1;
    private const HEADER_WORDS = 1;

    private const FLAG_POSITIVE_SEQUENCE = 0x01;
    private const FLAG_LAST = 0x02;
    private const FLAG_EVENT = 0x04;

    public function __construct(
        private readonly int $maxCompressedBytes =
        16_777_216,
        private readonly int $maxInflatedBytes =
        67_108_864,
    ) {
        if (
            $this->maxCompressedBytes < 1
            || $this->maxInflatedBytes < 1
        ) {
            throw new \InvalidArgumentException(
                'ASR frame limits must be positive'
            );
        }
    }

    public function encodeFullRequest(
        int $sequence,
        array $payload
    ): string {
        if ($sequence < 1) {
            throw new ProtocolException(
                'ASR full request sequence must be positive'
            );
        }

        $json = $this->encodeJson($payload);

        if (strlen($json) > $this->maxInflatedBytes) {
            throw new ProtocolException(
                'ASR full request exceeds uncompressed size limit'
            );
        }

        $compressed = gzencode($json);

        if ($compressed === false) {
            throw new ProtocolException(
                'failed to gzip ASR full request'
            );
        }

        $this->assertCompressedSize($compressed);

        return $this->header(
                VolcAsrV3MessageType::CLIENT_FULL_REQUEST,
                self::FLAG_POSITIVE_SEQUENCE,
                VolcAsrV3Serialization::JSON,
                VolcAsrV3Compression::GZIP
            )
            . $this->packInt32($sequence)
            . pack('N', strlen($compressed))
            . $compressed;
    }

    public function encodeAudioRequest(
        int $sequence,
        string $audio,
        bool $last = false
    ): string {
        if ($sequence < 1) {
            throw new ProtocolException(
                'ASR audio sequence must be positive'
            );
        }

        if (strlen($audio) > $this->maxInflatedBytes) {
            throw new ProtocolException(
                'ASR audio package exceeds uncompressed size limit'
            );
        }

        $compressed = gzencode($audio);

        if ($compressed === false) {
            throw new ProtocolException(
                'failed to gzip ASR audio'
            );
        }

        $this->assertCompressedSize($compressed);

        $flags = $last
            ? self::FLAG_POSITIVE_SEQUENCE
            | self::FLAG_LAST
            : self::FLAG_POSITIVE_SEQUENCE;

        $wireSequence = $last
            ? -$sequence
            : $sequence;

        /*
         * 与官方 Python Demo 保持一致：
         * 音频包 Header 的 serialization 仍设置为 JSON，
         * 但 Payload 本身是 gzip 后的原始音频字节。
         */
        return $this->header(
                VolcAsrV3MessageType::CLIENT_AUDIO_ONLY_REQUEST,
                $flags,
                VolcAsrV3Serialization::JSON,
                VolcAsrV3Compression::GZIP
            )
            . $this->packInt32($wireSequence)
            . pack('N', strlen($compressed))
            . $compressed;
    }

    public function decode(string $bytes): VolcAsrV3Frame
    {
        if (strlen($bytes) < 4) {
            throw new ProtocolException(
                'ASR frame is shorter than four-byte header'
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
                "unsupported ASR protocol version: {$version}"
            );
        }

        if (
            $headerWords < 1
            || $headerSize > strlen($bytes)
        ) {
            throw new ProtocolException(
                'invalid ASR header size'
            );
        }

        $messageTypeValue = $second >> 4;
        $flags = $second & 0x0f;

        $messageType = VolcAsrV3MessageType::tryFrom(
            $messageTypeValue
        );

        if ($messageType === null) {
            throw new ProtocolException(sprintf(
                'unsupported ASR message type: 0x%X',
                $messageTypeValue
            ));
        }

        $serialization = VolcAsrV3Serialization::tryFrom(
            $third >> 4
        );

        $compression = VolcAsrV3Compression::tryFrom(
            $third & 0x0f
        );

        if ($serialization === null) {
            throw new ProtocolException(
                'unsupported ASR serialization'
            );
        }

        if ($compression === null) {
            throw new ProtocolException(
                'unsupported ASR compression'
            );
        }

        $cursor = $headerSize;
        $sequence = null;
        $event = null;
        $last = ($flags & self::FLAG_LAST) !== 0;
        $code = 0;

        if (($flags & self::FLAG_POSITIVE_SEQUENCE) !== 0) {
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
        }

        if (
            $messageType
            === VolcAsrV3MessageType::SERVER_ERROR_RESPONSE
        ) {
            $code = $this->readInt32(
                $bytes,
                $cursor,
                'error code'
            );

            $cursor += 4;
        }

        if (
            !in_array(
                $messageType,
                [
                    VolcAsrV3MessageType::SERVER_FULL_RESPONSE,
                    VolcAsrV3MessageType::SERVER_ERROR_RESPONSE,
                ],
                true
            )
        ) {
            throw new ProtocolException(
                'unexpected client ASR frame received from server'
            );
        }

        $payloadSize = $this->readUInt32(
            $bytes,
            $cursor,
            'payload size'
        );

        $cursor += 4;

        if ($payloadSize > $this->maxCompressedBytes) {
            throw new ProtocolException(
                'ASR payload exceeds compressed size limit'
            );
        }

        $this->requireBytes(
            $bytes,
            $cursor,
            $payloadSize,
            'payload'
        );

        if ($cursor + $payloadSize !== strlen($bytes)) {
            throw new ProtocolException(
                'ASR frame contains trailing bytes'
            );
        }

        $payload = substr(
            $bytes,
            $cursor,
            $payloadSize
        );

        if (
            $compression
            === VolcAsrV3Compression::GZIP
        ) {
            $inflated = gzdecode(
                $payload,
                $this->maxInflatedBytes + 1
            );

            if ($inflated === false) {
                throw new ProtocolException(
                    'failed to decompress ASR payload'
                );
            }

            if (
                strlen($inflated)
                > $this->maxInflatedBytes
            ) {
                throw new ProtocolException(
                    'inflated ASR payload exceeds limit'
                );
            }

            $payload = $inflated;
        }

        return new VolcAsrV3Frame(
            version: $version,
            headerSizeBytes: $headerSize,
            messageType: $messageType,
            flags: $flags,
            serialization: $serialization,
            compression: $compression,
            sequence: $sequence,
            event: $event,
            lastPackage: $last,
            payload: $payload,
            payloadSize: $payloadSize,
            code: $code,
        );
    }

    private function header(
        VolcAsrV3MessageType $messageType,
        int $flags,
        VolcAsrV3Serialization $serialization,
        VolcAsrV3Compression $compression
    ): string {
        return chr(
                (self::VERSION << 4)
                | self::HEADER_WORDS
            )
            . chr(
                ($messageType->value << 4)
                | ($flags & 0x0f)
            )
            . chr(
                ($serialization->value << 4)
                | $compression->value
            )
            . "\x00";
    }

    private function encodeJson(array $payload): string
    {
        try {
            return json_encode(
                $payload,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
            );
        } catch (\JsonException $error) {
            throw new ProtocolException(
                'failed to encode ASR JSON: '
                . $error->getMessage(),
                previous: $error
            );
        }
    }

    private function packInt32(int $value): string
    {
        return pack('N', $value & 0xffffffff);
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

        $unpacked = unpack(
            'Nvalue',
            substr($bytes, $offset, 4)
        );

        return (int)$unpacked['value'];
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
                "incomplete ASR {$field}"
            );
        }
    }

    private function assertCompressedSize(
        string $payload
    ): void {
        if (
            strlen($payload)
            > $this->maxCompressedBytes
        ) {
            throw new ProtocolException(
                'ASR request payload exceeds size limit'
            );
        }
    }
}

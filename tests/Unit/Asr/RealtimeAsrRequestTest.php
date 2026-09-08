<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\DTO\Asr\RealtimeAsrRequest;
use LayBot\Ai\Enum\RealtimeAsrEndpoint;
use PHPUnit\Framework\TestCase;

final class RealtimeAsrRequestTest extends TestCase
{
    public function testBuildsRealtimePayload(): void
    {
        $request = RealtimeAsrRequest::fromArray([
            'endpoint' => 'bidirectional',

            'resource_id' =>
                'volc.seedasr.sauc.concurrent',

            'uid' => 'user-1',

            'audio' => [
                'format' => 'pcm',
                'codec' => 'raw',
                'rate' => 16000,
                'bits' => 16,
                'channel' => 1,
            ],

            'request' => [
                'enable_nonstream' => true,
                'show_utterances' => true,
            ],
        ]);

        self::assertSame(
            RealtimeAsrEndpoint::ASYNC,
            $request->endpoint
        );

        $payload = $request->toPayload();

        self::assertSame(
            'user-1',
            $payload['user']['uid']
        );

        self::assertSame(
            'pcm',
            $payload['audio']['format']
        );

        self::assertTrue(
            $payload['request']['enable_nonstream']
        );
    }
}

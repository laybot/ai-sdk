<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Tts;

use LayBot\Ai\DTO\Tts\BidirectionalTtsConnectionRequest;
use LayBot\Ai\DTO\Tts\BidirectionalTtsRequest;
use PHPUnit\Framework\TestCase;

final class BidirectionalTtsDefaultsTest extends TestCase
{
    public function testConnectionResourceCanBeResolvedLater(): void
    {
        $request = new BidirectionalTtsConnectionRequest();

        $resolved = $request->withDefaultResourceId(
            'seed-icl-2.0'
        );

        self::assertSame(
            'seed-icl-2.0',
            $resolved->resourceId
        );
    }

    public function testModelCanBeResolvedLater(): void
    {
        $request = new BidirectionalTtsRequest(
            speaker: 'S_VG05v9G12'
        );

        $resolved = $request->withDefaultModel(
            'seed-tts-2.0-standard'
        );

        self::assertSame(
            'seed-tts-2.0-standard',
            $resolved->model
        );
    }

    public function testPcmAllowsExplicitNullBitRate(): void
    {
        $request = BidirectionalTtsRequest::fromArray([
            'speaker' => 'S_VG05v9G12',
            'audio' => [
                'format' => 'pcm',
                'sample_rate' => 24000,
                'bit_rate' => null,
            ],
        ]);

        self::assertNull($request->audio->bitRate);
    }
}

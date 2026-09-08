<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Asr;

use LayBot\Ai\Enum\AucTaskState;
use PHPUnit\Framework\TestCase;

final class AucTaskStateTest extends TestCase
{
    public function testKnownStatusCodes(): void
    {
        self::assertSame(
            AucTaskState::SUCCEEDED,
            AucTaskState::fromStatusCode('20000000')
        );

        self::assertSame(
            AucTaskState::PROCESSING,
            AucTaskState::fromStatusCode('20000001')
        );

        self::assertSame(
            AucTaskState::QUEUED,
            AucTaskState::fromStatusCode('20000002')
        );

        self::assertSame(
            AucTaskState::SILENCE,
            AucTaskState::fromStatusCode('20000003')
        );

        self::assertSame(
            AucTaskState::FAILED,
            AucTaskState::fromStatusCode('45000001')
        );
    }

    public function testSilenceIsTerminalButNotSuccessful(): void
    {
        $state = AucTaskState::fromStatusCode(
            '20000003'
        );

        self::assertTrue($state->terminal());
        self::assertFalse($state->successful());
        self::assertFalse($state->hasSpeechResult());
    }

    public function testSuccessHasSpeechResult(): void
    {
        $state = AucTaskState::fromStatusCode(
            '20000000'
        );

        self::assertTrue($state->terminal());
        self::assertTrue($state->successful());
        self::assertTrue($state->hasSpeechResult());
    }
}

<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Model;

use LayBot\Ai\Enum\CapabilitySupport;
use LayBot\Ai\Exception\UnsupportedCapabilityException;
use LayBot\Ai\Model\CapabilityRegistry;
use PHPUnit\Framework\TestCase;

final class CapabilityRegistryTest extends TestCase
{
    public function testUnknownDoesNotBlockByDefault(): void
    {
        $registry = new CapabilityRegistry();

        $capabilities = $registry->resolve(
            'ark',
            'new-model-not-known-by-sdk'
        );

        self::assertSame(
            CapabilitySupport::UNKNOWN,
            $capabilities->supportsVision
        );

        /*
         * 不抛异常。
         */
        $capabilities->require(
            $capabilities->supportsVision,
            'vision'
        );

        self::addToAssertionCount(1);
    }

    public function testProjectCanRegisterModel(): void
    {
        $registry = new CapabilityRegistry();

        $registry->register(
            'ark',
            'custom-endpoint',
            [
                'supports_vision' => true,
                'supports_tools' => true,
                'max_context_tokens' => 32768,
            ]
        );

        $capabilities = $registry->resolve(
            'ark',
            'custom-endpoint'
        );

        self::assertSame(
            CapabilitySupport::YES,
            $capabilities->supportsVision
        );

        self::assertSame(
            32768,
            $capabilities->maxContextTokens
        );
    }

    public function testExplicitNoStillBlocks(): void
    {
        $registry = new CapabilityRegistry([
            'deepseek' => [
                'text-only-model' => [
                    'supports_vision' => false,
                ],
            ],
        ]);

        $capabilities = $registry->resolve(
            'deepseek',
            'text-only-model'
        );

        $this->expectException(
            UnsupportedCapabilityException::class
        );

        $capabilities->require(
            $capabilities->supportsVision,
            'vision'
        );
    }
}

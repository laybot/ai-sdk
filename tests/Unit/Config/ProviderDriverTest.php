<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Config;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;

final class ProviderDriverTest extends TestCase
{
    public function testNetworkRouteCanBeOverridden(): void
    {
        $config = ProviderConfig::fromArray(
            'openai',
            [
                'api_key' => 'key',
            ]
        );

        $overridden = $config->withOverrides([
            'base_uri' => 'https://a.com',
            'headers' => [
                'X-Proxy-Token' => 'token',
            ],
        ]);

        self::assertSame(
            'openai',
            $overridden->driver
        );

        self::assertSame(
            'https://a.com',
            $overridden->baseUri
        );
    }

    public function testDriverCannotBeChanged(): void
    {
        $config = ProviderConfig::fromArray(
            'openai',
            [
                'api_key' => 'key',
            ]
        );

        $this->expectException(
            ConfigurationException::class
        );

        $config->withOverrides([
            'driver' => 'gemini',
        ]);
    }
}

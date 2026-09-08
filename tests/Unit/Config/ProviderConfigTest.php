<?php

declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\AiClient;
use LayBot\Ai\Config\ProviderConfig;
use LayBot\Request\Support\Header;
use PHPUnit\Framework\TestCase;

final class ProviderConfigTest extends TestCase
{
    public function testInstanceOverridesBaseUri(): void
    {
        $ai = new AiClient([
            'providers' => [
                'gemini' => [
                    'api_key' => 'default-key',
                ],
            ],
        ]);

        $provider = $ai->provider('gemini', [
            'base_uri' => 'https://a.com',
            'headers' => [
                'X-Proxy-App' => 'xiaoyi',
            ],
        ]);

        self::assertSame(
            'gemini',
            $provider->driver()
        );

        self::assertSame(
            'https://a.com',
            $provider->config()->baseUri
        );

        self::assertSame(
            'xiaoyi',
            Header::line(
                $provider->config()->headers,
                'X-Proxy-App'
            )
        );
    }

    public function testRequestLevelHeadersOverrideCaseInsensitively(): void
    {
        $config = ProviderConfig::fromArray(
            'openai',
            [
                'api_key' => 'key',
                'headers' => [
                    'X-Proxy-Token' => 'old',
                ],
            ]
        );

        $overridden = $config->withOverrides([
            'headers' => [
                'x-proxy-token' => 'new',
                'X-Trace-Id' => 'trace-1',
            ],
        ]);

        self::assertSame(
            'new',
            Header::line(
                $overridden->headers,
                'X-Proxy-Token'
            )
        );

        self::assertSame(
            'trace-1',
            Header::line(
                $overridden->headers,
                'X-Trace-Id'
            )
        );
    }

    public function testProviderAliasCanDeclareRealDriver(): void
    {
        $ai = new AiClient([
            'providers' => [
                'primary-chat' => [
                    'driver' => 'openai',
                    'base_uri' => 'https://a.com',
                    'api_key' => 'key',
                ],
            ],
        ]);

        $provider = $ai->provider('primary-chat');

        self::assertSame('primary-chat', $provider->name());
        self::assertSame('openai', $provider->driver());
        self::assertSame(
            'https://a.com',
            $provider->config()->baseUri
        );
    }
}

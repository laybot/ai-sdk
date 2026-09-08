<?php
declare(strict_types=1);

namespace LayBot\Ai;

use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Request\Contract\AsyncHandleInterface;

final class Chat implements ChatClientInterface
{
    private ChatClientInterface $client;

    public function __construct(
        string $provider,
        array|AiClient $config = []
    ) {
        $ai = $config instanceof AiClient
            ? $config
            : new AiClient([
                'default_provider' => $provider,
                'providers' => [
                    $provider => $config,
                ],
            ]);

        $this->client = $ai->chat($provider);
    }

    public static function fromClient(
        AiClient $client,
        string $provider
    ): self {
        return new self($provider, $client);
    }

    public function completions(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): ChatResult|ChatStreamResult {
        return $this->client->completions(
            $request,
            $callbacks,
            $options
        );
    }

    public function completionsAsync(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): AsyncHandleInterface {
        return $this->client->completionsAsync(
            $request,
            $callbacks,
            $options
        );
    }

    public function create(
        array|ChatRequest $request,
        array $options = []
    ): ChatResult {
        return $this->client->create(
            $request,
            $options
        );
    }

    public function createAsync(
        array|ChatRequest $request,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        return $this->client->createAsync(
            $request,
            $onComplete,
            $onError,
            $options
        );
    }

    public function createStreamed(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult {
        return $this->client->createStreamed(
            $request,
            $onEvent,
            $options
        );
    }

    public function createStreamedAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        return $this->client->createStreamedAsync(
            $request,
            $onEvent,
            $onComplete,
            $onError,
            $options
        );
    }

    public function stream(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult {
        return $this->client->stream(
            $request,
            $onEvent,
            $options
        );
    }

    public function streamAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        return $this->client->streamAsync(
            $request,
            $onEvent,
            $onComplete,
            $onError,
            $options
        );
    }
}

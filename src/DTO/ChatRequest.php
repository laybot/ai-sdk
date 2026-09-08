<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

use LayBot\Ai\Exception\ValidationException;

final class ChatRequest
{
    /**
     * @param list<array<string,mixed>> $messages
     * @param array<string,mixed> $parameters
     */
    public function __construct(
        public readonly string $model,
        public readonly array $messages,
        public readonly array $parameters = [],
    ) {
        if (trim($this->model) === '') {
            throw new ValidationException('model is required');
        }

        if ($this->messages === []) {
            throw new ValidationException('messages are required');
        }
    }

    public static function fromArray(array $request): self
    {
        $model = trim((string)($request['model'] ?? ''));
        $messages = $request['messages'] ?? null;

        if (!is_array($messages)) {
            throw new ValidationException(
                'messages must be an array'
            );
        }

        unset($request['model'], $request['messages']);

        return new self(
            model: $model,
            messages: $messages,
            parameters: $request,
        );
    }

    public function toArray(): array
    {
        /*
         * parameters允许调用方自由传入供应商参数，
         * 但不能覆盖ChatRequest已经明确声明的核心字段。
         *
         * 这样可以保证同一个ChatRequest在
         * OpenAI-Compatible、Gemini和Anthropic中的含义一致。
         */
        return [
            ...$this->parameters,
            'model' => $this->model,
            'messages' => $this->messages,
        ];
    }
}

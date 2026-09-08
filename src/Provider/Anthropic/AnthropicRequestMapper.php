<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Anthropic;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Exception\ValidationException;

final class AnthropicRequestMapper
{
    /**
     * @return array<string,mixed>
     */
    public function map(
        ChatRequest $request,
        int $defaultMaxTokens = 4096
    ): array {
        $system = [];
        $messages = [];

        foreach ($request->messages as $message) {
            if (!is_array($message)) {
                throw new ValidationException(
                    'each message must be an array'
                );
            }

            $role = strtolower(trim(
                (string)($message['role'] ?? '')
            ));

            if ($role === 'system') {
                $system = array_merge(
                    $system,
                    $this->mapContent(
                        $message['content'] ?? ''
                    )
                );

                continue;
            }

            if ($role === 'tool') {
                $messages[] = $this->mapToolResult($message);
                continue;
            }

            if (!in_array($role, ['user', 'assistant'], true)) {
                throw new ValidationException(
                    "unsupported Anthropic role: {$role}"
                );
            }

            $content = $this->mapContent(
                $message['content'] ?? ''
            );

            if (
                $role === 'assistant'
                && is_array($message['tool_calls'] ?? null)
            ) {
                foreach ($message['tool_calls'] as $toolCall) {
                    if (!is_array($toolCall)) {
                        continue;
                    }

                    $function = is_array(
                        $toolCall['function'] ?? null
                    )
                        ? $toolCall['function']
                        : [];

                    $arguments = $function['arguments'] ?? [];

                    if (is_string($arguments)) {
                        try {
                            $arguments = json_decode(
                                $arguments,
                                true,
                                512,
                                JSON_THROW_ON_ERROR
                            );
                        } catch (\JsonException) {
                            $arguments = [
                                '_raw' => $arguments,
                            ];
                        }
                    }

                    $content[] = [
                        'type' => 'tool_use',
                        'id' => (string)(
                            $toolCall['id'] ?? ''
                        ),
                        'name' => (string)(
                            $function['name'] ?? ''
                        ),
                        'input' => is_array($arguments)
                            ? $arguments
                            : [],
                    ];
                }
            }

            $messages[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        if ($messages === []) {
            throw new ValidationException(
                'Anthropic request has no messages'
            );
        }

        $parameters = $request->parameters;

        unset(
            $parameters['stream'],
            $parameters['stream_options'],
            $parameters['provider_options']
        );

        $payload = [
            'model' => $request->model,
            'messages' => $messages,
            'max_tokens' => max(
                1,
                (int)(
                    $parameters['max_tokens']
                    ?? $defaultMaxTokens
                )
            ),
        ];

        unset($parameters['max_tokens']);

        if ($system !== []) {
            $payload['system'] = $system;
        }

        foreach ([
                     'temperature',
                     'top_p',
                     'top_k',
                     'stop_sequences',
                     'metadata',
                     'service_tier',
                 ] as $field) {
            if (array_key_exists($field, $parameters)) {
                $payload[$field] = $parameters[$field];
            }
        }

        if (
            isset($parameters['stop'])
            && !isset($payload['stop_sequences'])
        ) {
            $payload['stop_sequences'] = is_array(
                $parameters['stop']
            )
                ? $parameters['stop']
                : [(string)$parameters['stop']];
        }

        if (is_array($parameters['tools'] ?? null)) {
            $payload['tools'] = $this->mapTools(
                $parameters['tools']
            );
        }

        if (isset($parameters['tool_choice'])) {
            $choice = $parameters['tool_choice'];

            if (
                is_string($choice)
                && strtolower(trim($choice)) === 'none'
            ) {
                /*
                 * Anthropic 禁止工具调用的最稳妥方式：
                 * 本次请求不发送工具定义。
                 */
                unset($payload['tools']);
            } else {
                $payload['tool_choice'] =
                    $this->mapToolChoice($choice);
            }
        }


        if (array_key_exists('thinking', $parameters)) {
            $payload['thinking'] = $parameters['thinking'];
        }

        if (is_array(
            $request->parameters['provider_options'] ?? null
        )) {
            $payload = array_replace_recursive(
                $payload,
                $request->parameters['provider_options']
            );
        }

        return $payload;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function mapContent(mixed $content): array
    {
        if (is_string($content)) {
            return $content === ''
                ? []
                : [[
                    'type' => 'text',
                    'text' => $content,
                ]];
        }

        if (!is_array($content)) {
            throw new ValidationException(
                'Anthropic content must be string or array'
            );
        }

        $result = [];

        foreach ($content as $part) {
            if (is_string($part)) {
                $result[] = [
                    'type' => 'text',
                    'text' => $part,
                ];

                continue;
            }

            if (!is_array($part)) {
                throw new ValidationException(
                    'Anthropic content part must be an array'
                );
            }

            if (
                isset($part['type'])
                && in_array(
                    $part['type'],
                    [
                        'text',
                        'image',
                        'document',
                        'tool_use',
                        'tool_result',
                        'thinking',
                        'redacted_thinking',
                    ],
                    true
                )
                && !isset($part['image_url'])
            ) {
                $result[] = $part;
                continue;
            }

            $type = (string)($part['type'] ?? '');

            switch ($type) {
                case 'input_text':
                    $result[] = [
                        'type' => 'text',
                        'text' => (string)(
                            $part['text'] ?? ''
                        ),
                    ];
                    break;

                case 'image_url':
                    $result[] = $this->mapImage(
                        $part['image_url'] ?? null
                    );
                    break;

                case 'file':
                    $result[] = $this->mapDocument(
                        $part['file'] ?? null
                    );
                    break;

                default:
                    throw new ValidationException(
                        "unsupported Anthropic content part: {$type}"
                    );
            }
        }

        return $result;
    }

    private function mapImage(mixed $image): array
    {
        $url = is_string($image)
            ? $image
            : (
            is_array($image)
                ? (string)($image['url'] ?? '')
                : ''
            );

        if ($url === '') {
            throw new ValidationException(
                'Anthropic image URL is required'
            );
        }

        $dataUrl = $this->parseDataUrl($url);

        if ($dataUrl !== null) {
            return [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $dataUrl['mime_type'],
                    'data' => $dataUrl['data'],
                ],
            ];
        }

        return [
            'type' => 'image',
            'source' => [
                'type' => 'url',
                'url' => $url,
            ],
        ];
    }

    private function mapDocument(mixed $file): array
    {
        if (!is_array($file)) {
            throw new ValidationException(
                'Anthropic document must be an object'
            );
        }

        if (isset($file['file_data'])) {
            return [
                'type' => 'document',
                'source' => [
                    'type' => 'base64',
                    'media_type' => (string)(
                        $file['mime_type']
                        ?? 'application/pdf'
                    ),
                    'data' => (string)$file['file_data'],
                ],
            ];
        }

        $url = (string)(
            $file['file_url']
            ?? $file['url']
            ?? ''
        );

        if ($url === '') {
            throw new ValidationException(
                'Anthropic document data or URL is required'
            );
        }

        return [
            'type' => 'document',
            'source' => [
                'type' => 'url',
                'url' => $url,
            ],
        ];
    }

    private function mapToolResult(array $message): array
    {
        $toolUseId = trim((string)(
            $message['tool_call_id'] ?? ''
        ));

        if ($toolUseId === '') {
            throw new ValidationException(
                'Anthropic tool result requires tool_call_id'
            );
        }

        return [
            'role' => 'user',
            'content' => [[
                'type' => 'tool_result',
                'tool_use_id' => $toolUseId,
                'content' => is_string(
                    $message['content'] ?? null
                )
                    ? $message['content']
                    : json_encode(
                        $message['content'] ?? null,
                        JSON_THROW_ON_ERROR
                        | JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                    ),
                'is_error' => (bool)(
                    $message['is_error'] ?? false
                ),
            ]],
        ];
    }

    private function mapTools(array $tools): array
    {
        $result = [];

        foreach ($tools as $tool) {
            if (!is_array($tool)) {
                continue;
            }

            if (
                isset($tool['name'])
                && isset($tool['input_schema'])
            ) {
                $result[] = $tool;
                continue;
            }

            $function = is_array($tool['function'] ?? null)
                ? $tool['function']
                : null;

            if ($function === null) {
                continue;
            }

            $result[] = [
                'name' => (string)(
                    $function['name'] ?? ''
                ),
                'description' => (string)(
                    $function['description'] ?? ''
                ),
                'input_schema' => is_array(
                    $function['parameters'] ?? null
                )
                    ? $function['parameters']
                    : [
                        'type' => 'object',
                        'properties' => (object)[],
                    ],
            ];
        }

        return $result;
    }

    private function mapToolChoice(mixed $choice): array
    {
        if (is_string($choice)) {
            return match (strtolower(trim($choice))) {
                'required' => ['type' => 'any'],
                'auto' => ['type' => 'auto'],

                default => throw new ValidationException(
                    "unsupported Anthropic tool_choice: {$choice}"
                ),
            };
        }

        if (is_array($choice)) {
            $name = $choice['function']['name']
                ?? $choice['name']
                ?? null;

            if (is_string($name) && $name !== '') {
                return [
                    'type' => 'tool',
                    'name' => $name,
                ];
            }

            /*
             * 允许高级调用方传入 Anthropic 原生结构。
             */
            if (isset($choice['type'])) {
                return $choice;
            }
        }

        throw new ValidationException(
            'invalid Anthropic tool_choice'
        );
    }


    /**
     * @return null|array{mime_type:string,data:string}
     */
    private function parseDataUrl(string $url): ?array
    {
        if (!preg_match(
            '#^data:([^;,]+);base64,(.+)$#s',
            $url,
            $matches
        )) {
            return null;
        }

        return [
            'mime_type' => $matches[1],
            'data' => $matches[2],
        ];
    }
}

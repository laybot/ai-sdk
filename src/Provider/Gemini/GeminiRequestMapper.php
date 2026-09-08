<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Gemini;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Exception\ValidationException;

final class GeminiRequestMapper
{
    /**
     * 将统一 ChatRequest 转换成 Gemini generateContent。
     *
     * @return array<string,mixed>
     */
    public function map(ChatRequest $request): array
    {
        $systemParts = [];
        $contents = [];

        foreach ($request->messages as $message) {
            if (!is_array($message)) {
                throw new ValidationException(
                    'each message must be an array'
                );
            }

            $role = strtolower(trim(
                (string)($message['role'] ?? '')
            ));

            if ($role === '') {
                throw new ValidationException(
                    'message role is required'
                );
            }

            if ($role === 'system') {
                $systemParts = array_merge(
                    $systemParts,
                    $this->mapParts(
                        $message['content'] ?? ''
                    )
                );

                continue;
            }

            if ($role === 'tool') {
                $contents[] = $this->mapToolResult($message);
                continue;
            }

            if (
                !in_array(
                    $role,
                    ['user', 'assistant'],
                    true
                )
            ) {
                throw new ValidationException(
                    "unsupported Gemini role: {$role}"
                );
            }

            $contents[] = [
                'role' => $role === 'assistant'
                    ? 'model'
                    : 'user',
                'parts' => $this->mapMessageParts($message),
            ];
        }

        if ($contents === []) {
            throw new ValidationException(
                'Gemini request has no user/model contents'
            );
        }

        $parameters = $request->parameters;

        unset(
            $parameters['stream'],
            $parameters['stream_options']
        );

        $payload = [
            'contents' => $contents,
        ];

        if ($systemParts !== []) {
            $payload['systemInstruction'] = [
                'parts' => $systemParts,
            ];
        }

        $generationConfig = $this->generationConfig(
            $parameters
        );

        if ($generationConfig !== []) {
            $payload['generationConfig'] = $generationConfig;
        }

        if (is_array($parameters['safety_settings'] ?? null)) {
            $payload['safetySettings'] =
                $parameters['safety_settings'];
        } elseif (is_array(
            $parameters['safetySettings'] ?? null
        )) {
            $payload['safetySettings'] =
                $parameters['safetySettings'];
        }

        if (is_array($parameters['tools'] ?? null)) {
            $payload['tools'] = $this->mapTools(
                $parameters['tools']
            );
        }

        if (isset($parameters['tool_choice'])) {
            $payload['toolConfig'] =
                $this->mapToolChoice(
                    $parameters['tool_choice']
                );
        } elseif (is_array(
            $parameters['toolConfig'] ?? null
        )) {
            $payload['toolConfig'] =
                $parameters['toolConfig'];
        }

        /*
         * Gemini 原生扩展字段。
         */
        foreach ([
                     'cachedContent',
                     'labels',
                 ] as $field) {
            if (array_key_exists($field, $parameters)) {
                $payload[$field] = $parameters[$field];
            }
        }

        if (is_array(
            $parameters['provider_options'] ?? null
        )) {
            $payload = array_replace_recursive(
                $payload,
                $parameters['provider_options']
            );
        }

        return $payload;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function mapMessageParts(array $message): array
    {
        $parts = $this->mapParts(
            $message['content'] ?? ''
        );

        if (
            is_array($message['tool_calls'] ?? null)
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

                $parts[] = [
                    'functionCall' => [
                        'name' => (string)(
                            $function['name'] ?? ''
                        ),
                        'args' => is_array($arguments)
                            ? $arguments
                            : [],
                    ],
                ];
            }
        }

        return $parts;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function mapParts(mixed $content): array
    {
        if (is_string($content)) {
            return $content === ''
                ? []
                : [['text' => $content]];
        }

        if (!is_array($content)) {
            throw new ValidationException(
                'Gemini message content must be string or array'
            );
        }

        /*
         * 已经是 Gemini 原生 parts。
         */
        if (
            !array_is_list($content)
            && (
                isset($content['text'])
                || isset($content['inlineData'])
                || isset($content['fileData'])
                || isset($content['functionCall'])
                || isset($content['functionResponse'])
            )
        ) {
            return [$content];
        }

        $parts = [];

        foreach ($content as $part) {
            if (is_string($part)) {
                $parts[] = ['text' => $part];
                continue;
            }

            if (!is_array($part)) {
                throw new ValidationException(
                    'Gemini content part must be an array'
                );
            }

            if (
                isset($part['text'])
                && !isset($part['type'])
            ) {
                $parts[] = $part;
                continue;
            }

            $type = (string)($part['type'] ?? '');

            switch ($type) {
                case 'text':
                case 'input_text':
                    $parts[] = [
                        'text' => (string)(
                            $part['text'] ?? ''
                        ),
                    ];
                    break;

                case 'image_url':
                    $parts[] = $this->mapMediaUrlPart(
                        $part['image_url'] ?? null,
                        'image'
                    );
                    break;

                case 'input_audio':
                    $parts[] = $this->mapAudioPart(
                        $part['input_audio'] ?? null
                    );
                    break;

                case 'file':
                    $parts[] = $this->mapFilePart(
                        $part['file'] ?? null
                    );
                    break;

                case 'inline_data':
                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => (string)(
                                $part['mime_type'] ?? ''
                            ),
                            'data' => (string)(
                                $part['data'] ?? ''
                            ),
                        ],
                    ];
                    break;

                case 'file_data':
                    $parts[] = [
                        'fileData' => [
                            'mimeType' => (string)(
                                $part['mime_type'] ?? ''
                            ),
                            'fileUri' => (string)(
                                $part['file_uri'] ?? ''
                            ),
                        ],
                    ];
                    break;

                default:
                    /*
                     * 允许直接传入 Gemini 原生 Part。
                     */
                    if (
                        isset($part['inlineData'])
                        || isset($part['fileData'])
                        || isset($part['functionCall'])
                        || isset($part['functionResponse'])
                    ) {
                        $parts[] = $part;
                        break;
                    }

                    throw new ValidationException(
                        "unsupported Gemini content part: {$type}"
                    );
            }
        }

        return $parts;
    }

    private function mapMediaUrlPart(
        mixed $value,
        string $defaultMediaType
    ): array {
        if (is_string($value)) {
            $uri = $value;
            $explicitFileUri = false;
            $mimeType = $defaultMediaType . '/*';
        } elseif (is_array($value)) {
            $explicitFileUri =
                isset($value['file_uri'])
                || isset($value['fileUri']);

            $uri = (string)(
                $value['file_uri']
                ?? $value['fileUri']
                ?? $value['url']
                ?? ''
            );

            $mimeType = (string)(
                $value['mime_type']
                ?? $value['mimeType']
                ?? $defaultMediaType . '/*'
            );
        } else {
            throw new ValidationException(
                'invalid Gemini media input'
            );
        }

        if ($uri === '') {
            throw new ValidationException(
                'Gemini media URI is required'
            );
        }

        $dataUrl = $this->parseDataUrl($uri);

        if ($dataUrl !== null) {
            return [
                'inlineData' => [
                    'mimeType' => $dataUrl['mime_type'],
                    'data' => $dataUrl['data'],
                ],
            ];
        }

        if (
            !$explicitFileUri
            && !$this->isKnownGeminiFileUri($uri)
        ) {
            throw new ValidationException(
                'Gemini Native API does not treat an arbitrary '
                . 'public URL as a Files API URI. Use a Base64 data URL, '
                . 'upload the file to Gemini Files API and pass file_uri, '
                . 'or use provider_options for a provider-supported native input.'
            );
        }

        return [
            'fileData' => [
                'mimeType' => $mimeType,
                'fileUri' => $uri,
            ],
        ];
    }

    private function isKnownGeminiFileUri(
        string $uri
    ): bool {
        if (str_starts_with($uri, 'gs://')) {
            return true;
        }

        $parts = parse_url($uri);

        if ($parts === false) {
            return false;
        }

        $host = strtolower(
            (string)($parts['host'] ?? '')
        );

        $path = (string)($parts['path'] ?? '');

        return $host ===
            'generativelanguage.googleapis.com'
            && str_contains($path, '/files/');
    }

    private function mapAudioPart(mixed $value): array
    {
        if (!is_array($value)) {
            throw new ValidationException(
                'Gemini input_audio must be an object'
            );
        }

        $mimeType = (string)(
            $value['format']
            ?? $value['mime_type']
            ?? 'audio/*'
        );

        if (isset($value['data'])) {
            return [
                'inlineData' => [
                    'mimeType' => $mimeType,
                    'data' => (string)$value['data'],
                ],
            ];
        }

        $explicitFileUri =
            isset($value['file_uri'])
            || isset($value['fileUri']);

        $uri = (string)(
            $value['file_uri']
            ?? $value['fileUri']
            ?? $value['url']
            ?? ''
        );

        if ($uri === '') {
            throw new ValidationException(
                'Gemini audio data or file URI is required'
            );
        }

        if (
            !$explicitFileUri
            && !$this->isKnownGeminiFileUri($uri)
        ) {
            throw new ValidationException(
                'arbitrary public audio URLs are not mapped '
                . 'to Gemini fileData; use data or file_uri'
            );
        }

        return [
            'fileData' => [
                'mimeType' => $mimeType,
                'fileUri' => $uri,
            ],
        ];
    }

    private function mapFilePart(mixed $value): array
    {
        if (!is_array($value)) {
            throw new ValidationException(
                'Gemini file part must be an object'
            );
        }

        if (isset($value['file_data'])) {
            return [
                'inlineData' => [
                    'mimeType' => (string)(
                        $value['mime_type']
                        ?? 'application/octet-stream'
                    ),
                    'data' => (string)$value['file_data'],
                ],
            ];
        }

        $uri = (string)(
            $value['file_uri']
            ?? $value['fileUri']
            ?? $value['file_url']
            ?? ''
        );

        if ($uri === '') {
            throw new ValidationException(
                'Gemini file data or file_uri is required'
            );
        }

        if (
            !isset($value['file_uri'])
            && !isset($value['fileUri'])
            && !$this->isKnownGeminiFileUri($uri)
        ) {
            throw new ValidationException(
                'arbitrary public file URLs are not mapped '
                . 'to Gemini fileData; use file_uri'
            );
        }

        return [
            'fileData' => [
                'mimeType' => (string)(
                    $value['mime_type']
                    ?? 'application/octet-stream'
                ),
                'fileUri' => $uri,
            ],
        ];
    }

    private function mapToolResult(array $message): array
    {
        $name = trim((string)(
            $message['name']
            ?? $message['function_name']
            ?? ''
        ));

        if ($name === '') {
            throw new ValidationException(
                'Gemini tool result requires function name'
            );
        }

        $content = $message['content'] ?? '';

        if (is_string($content)) {
            try {
                $decoded = json_decode(
                    $content,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $response = is_array($decoded)
                    ? $decoded
                    : ['result' => $decoded];
            } catch (\JsonException) {
                $response = ['result' => $content];
            }
        } elseif (is_array($content)) {
            $response = $content;
        } else {
            $response = ['result' => $content];
        }

        return [
            'role' => 'user',
            'parts' => [[
                'functionResponse' => [
                    'name' => $name,
                    'response' => $response,
                ],
            ]],
        ];
    }

    private function generationConfig(
        array $parameters
    ): array {
        $config = [];

        $map = [
            'temperature' => 'temperature',
            'top_p' => 'topP',
            'top_k' => 'topK',
            'max_tokens' => 'maxOutputTokens',
            'max_output_tokens' => 'maxOutputTokens',
            'stop' => 'stopSequences',
            'response_mime_type' => 'responseMimeType',
            'response_schema' => 'responseSchema',
            'candidate_count' => 'candidateCount',
            'seed' => 'seed',
        ];

        foreach ($map as $source => $target) {
            if (array_key_exists($source, $parameters)) {
                $config[$target] = $parameters[$source];
            }
        }

        if (is_array(
            $parameters['generationConfig'] ?? null
        )) {
            $config = array_replace_recursive(
                $config,
                $parameters['generationConfig']
            );
        }

        if (
            array_key_exists(
                'candidateCount',
                $config
            )
            && (int)$config['candidateCount'] !== 1
        ) {
            throw new ValidationException(
                'unified ChatResult currently supports candidate_count=1 only'
            );
        }

        return $config;
    }

    private function mapTools(array $tools): array
    {
        $declarations = [];

        foreach ($tools as $tool) {
            if (!is_array($tool)) {
                continue;
            }

            if (isset($tool['functionDeclarations'])) {
                return $tools;
            }

            $function = is_array($tool['function'] ?? null)
                ? $tool['function']
                : null;

            if ($function === null) {
                continue;
            }

            $declaration = [
                'name' => (string)(
                    $function['name'] ?? ''
                ),
                'description' => (string)(
                    $function['description'] ?? ''
                ),
                'parameters' => is_array(
                    $function['parameters'] ?? null
                )
                    ? $function['parameters']
                    : [
                        'type' => 'object',
                        'properties' => (object)[],
                    ],
            ];

            $declarations[] = $declaration;
        }

        return $declarations === []
            ? []
            : [[
                'functionDeclarations' => $declarations,
            ]];
    }

    private function mapToolChoice(mixed $choice): array
    {
        if (is_string($choice)) {
            $mode = match (strtolower($choice)) {
                'none' => 'NONE',
                'required' => 'ANY',
                default => 'AUTO',
            };

            return [
                'functionCallingConfig' => [
                    'mode' => $mode,
                ],
            ];
        }

        if (is_array($choice)) {
            $name = $choice['function']['name'] ?? null;

            if (is_string($name) && $name !== '') {
                return [
                    'functionCallingConfig' => [
                        'mode' => 'ANY',
                        'allowedFunctionNames' => [$name],
                    ],
                ];
            }

            return $choice;
        }

        throw new ValidationException(
            'invalid Gemini tool_choice'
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

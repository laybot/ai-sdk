<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class OpenAIImagesClient extends AbstractResourceClient
{
    public function generate(
        array $request,
        array $options = []
    ): ProviderResponse {
        if (
            !isset($request['model'])
            || !isset($request['prompt'])
        ) {
            throw new \InvalidArgumentException(
                'image model and prompt are required'
            );
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint(
            'images',
            '/v1/images/generations'
        ),
            ['json' => $request],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }
}

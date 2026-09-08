<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\LayBot;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class LayBotApiClient extends AbstractResourceClient
{
    public function documentExtract(
        string $url,
        string $mode = 'text',
        bool $math = false,
        string $endpoint = '/v1/doc',
        array $options = []
    ): ProviderResponse {
        if (trim($url) === '') {
            throw new \InvalidArgumentException(
                'document URL is required'
            );
        }

        return $this->post($endpoint, [
            'url' => $url,
            'mode' => $mode,
            'math' => $math,
        ], $options);
    }

    public function documentStatus(
        string $jobId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'GET',
            '/v1/doc/' . self::encodePath($jobId),
            [],
            $options,
            true
        );
    }

    public function essayCorrect(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields(
            $request,
            ['role_code', 'exam_type', 'content_text']
        );

        return $this->post(
            '/edu/essay/correct',
            $request,
            $options
        );
    }

    public function speechEvaluate(
        array $request,
        array $options = []
    ): ProviderResponse {
        if (
            empty($request['audio_url'])
            && empty($request['file_id'])
        ) {
            throw new \InvalidArgumentException(
                'audio_url or file_id is required'
            );
        }

        return $this->post(
            '/edu/speech/eval',
            $request,
            $options
        );
    }

    public function listeningCloze(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields($request, ['audio_url']);

        return $this->post(
            '/edu/listening/cloze',
            $request,
            $options
        );
    }

    public function questionGenerate(
        array $request,
        array $options = []
    ): ProviderResponse {
        if (
            empty($request['knowledge'])
            && empty($request['text'])
        ) {
            throw new \InvalidArgumentException(
                'knowledge or text is required'
            );
        }

        return $this->post(
            '/edu/question/generate',
            $request,
            $options
        );
    }

    public function paperAssemble(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields($request, ['exam_type']);

        return $this->post(
            '/edu/paper/assemble',
            $request,
            $options
        );
    }

    public function reportBuild(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields(
            $request,
            ['exam_record_id']
        );

        return $this->post(
            '/edu/report/build',
            $request,
            $options
        );
    }

    public function pathRecommend(
        array $request,
        array $options = []
    ): ProviderResponse {
        return $this->post(
            '/edu/path/recommend',
            $request,
            $options
        );
    }

    public function knowledgeTrace(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields($request, ['seq']);

        return $this->post(
            '/edu/ktrace',
            $request,
            $options
        );
    }

    public function mathCorrect(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields($request, ['image_url']);

        return $this->post(
            '/edu/vision/math_correct',
            $request,
            $options
        );
    }

    public function ocr(
        array $request,
        array $options = []
    ): ProviderResponse {
        $this->requireFields($request, ['image_url']);

        return $this->post(
            '/v1/ocr/recognize',
            $request,
            $options
        );
    }

    public function rawPost(
        string $path,
        array $request,
        array $options = []
    ): ProviderResponse {
        return $this->post($path, $request, $options);
    }

    private function post(
        string $path,
        array $request,
        array $options
    ): ProviderResponse {
        return $this->call(
            'POST',
            $path,
            ['json' => $request],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }

    /**
     * @param list<string> $fields
     */
    private function requireFields(
        array $request,
        array $fields
    ): void {
        foreach ($fields as $field) {
            if (
                !array_key_exists($field, $request)
                || $request[$field] === ''
                || $request[$field] === null
            ) {
                throw new \InvalidArgumentException(
                    "{$field} is required"
                );
            }
        }
    }
}

<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Essay extends Base
{
    public function correct(array $body): array
    {
        if (empty($body['role_code']) || empty($body['exam_type']) || empty($body['content_text'])) {
            throw new ValidationException('role_code, exam_type, content_text required');
        }
        $prep = $this->ready($body, '', '/edu/essay/correct');
        $res  = $this->cli->post($prep['rel'], $prep['body']);
        return json_decode((string)$res->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}

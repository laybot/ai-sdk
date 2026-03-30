<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Ocr extends Base
{
    public function recognize(array $body): array
    {
        if (empty($body['image_url'])) {
            throw new ValidationException('image_url required');
        }
        $prep = $this->ready($body,'','/v1/ocr/recognize');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}

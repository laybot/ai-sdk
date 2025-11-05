<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Paper extends Base
{
    public function assemble(array $body): array
    {
        if (empty($body['exam_type'])) {
            throw new ValidationException('exam_type required');
        }
        $prep = $this->ready($body,'','/edu/paper/assemble');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(),true,512,JSON_THROW_ON_ERROR);
    }
}

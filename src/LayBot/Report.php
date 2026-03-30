<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Report extends Base
{
    public function build(array $body): array
    {
        if (empty($body['exam_record_id'])) {
            throw new ValidationException('exam_record_id required');
        }
        $prep = $this->ready($body,'','/edu/report/build');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(),true,512,JSON_THROW_ON_ERROR);
    }
}

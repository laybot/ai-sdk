<?php

use LayBot\{Chat, Doc, Essay, Speech, Listening, Question, Paper, Report, Path, KTrace, Vision, Ocr};

$map = [
    // 简短别名  => [类名 , 方法]
    'chat'          => [Chat::class,      'completions'],
    'doc'           => [Doc::class,       'extract'],
    'essay'         => [Essay::class,     'correct'],
    'speech'        => [Speech::class,    'eval'],
    'listen'        => [Listening::class, 'cloze'],
    'question'      => [Question::class,  'generate'],
    'paper'         => [Paper::class,     'assemble'],
    'report'        => [Report::class,    'build'],
    'path'          => [Path::class,      'recommend'],
    'ktrace'        => [KTrace::class,    'analyse'],
    'math_correct'  => [Vision::class,    'mathCorrect'],
    'ocr'           => [Ocr::class,       'recognize'],
];

// 动态批量注入短名
foreach ($map as $fname => [$cls,$method]) {
    if (!function_exists($fname)) {
        /** @var class-string $cls */
        eval("function {$fname}(string \$key, array \$body){"
            ."return (new \\{$cls}(\$key))->{$method}(...array_values(func_get_args()));"
            ."}");
    }
}

/* 非流式一行调用 */
function lb_chat(string $key, array $body): array
{
    return (new Chat($key))->completions($body);
}

/* 文档解析一行调用（仅 LayBot base） */
function lb_doc(string $key, string $url, string $mode = 'text', bool $math = false): array
{
    return (new Doc($key))->extract($url, $mode, $math);
}

function lb_essay(string $k, array $b): array
{
    return (new Essay($k))->correct($b);
}

function lb_speech_eval(string $k, array $b): array
{
    return (new Speech($k))->eval($b);
}

function lb_listen_cloze(string $k, array $b): array
{
    return (new Listening($k))->cloze($b);
}

function lb_question_gen(string $k, array $b): array
{
    return (new Question($k))->generate($b);
}

function lb_paper_assemble(string $k, array $b): array
{
    return (new Paper($k))->assemble($b);
}

function lb_report_build(string $k, array $b): array
{
    return (new Report($k))->build($b);
}

function lb_path_rec(string $k, array $b): array
{
    return (new Path($k))->recommend($b);
}

function lb_ktrace(string $k, array $b): array
{
    return (new KTrace($k))->analyse($b);
}

function lb_math_correct(string $k, array $b): array
{
    return (new Vision($k))->mathCorrect($b);
}

function lb_ocr(string $k, array $b): array
{
    return (new Ocr($k))->recognize($b);
}

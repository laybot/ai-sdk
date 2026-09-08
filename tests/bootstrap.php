<?php
declare(strict_types=1);

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

$envFile = $root . '/.env';

if (
    is_file($envFile)
    && class_exists(\Dotenv\Dotenv::class)
) {
    /*
     * 集成测试以项目根目录.env为本地事实源。
     *
     * 本文件只用于测试，不影响SDK使用方或生产项目的
     * 环境变量加载策略。
     */
    \Dotenv\Dotenv::createImmutable($root)
        ->safeLoad();
}

<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

/**
 * Claude 产品名称门面。
 *
 * 底层使用 Anthropic Messages 协议。
 */
final class Claude extends AbstractVendor
{
    protected const PROVIDER = 'claude';
}

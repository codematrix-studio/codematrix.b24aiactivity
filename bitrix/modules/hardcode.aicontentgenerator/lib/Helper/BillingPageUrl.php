<?php

namespace Hardcode\AiContentGenerator\Helper;

final class BillingPageUrl
{
    public static function app(?string $lang = null): string
    {
        $lang = $lang ?? (defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru');

        return '/bitrix/tools/hardcode.aicontentgenerator/app.php?page=seo_billing&lang=' . urlencode($lang);
    }
}

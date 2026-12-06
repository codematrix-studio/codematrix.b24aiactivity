<?php

namespace Mcp\Gateway\Service;

use Bitrix\Main\Text\Encoding;

/**
 * The service always talks UTF-8. On a windows-1251 site Bitrix hands the module cp1251 strings
 * and expects cp1251 back, so everything that crosses the entry points is converted here.
 */
class CharsetService
{
    public static function siteIsUtf8(): bool
    {
        return defined('BX_UTF') && BX_UTF === true;
    }

    public static function siteCharset(): string
    {
        return defined('SITE_CHARSET') && SITE_CHARSET !== '' ? (string)SITE_CHARSET : 'UTF-8';
    }

    /** Convert strings inside any nested array or scalar; keys are converted too. */
    public static function convert($value, string $from, string $to)
    {
        if (strcasecmp($from, $to) === 0) {
            return $value;
        }
        return Encoding::convertEncoding($value, $from, $to);
    }

    /** Request data from the service (UTF-8) in the site's charset. */
    public static function fromService($value)
    {
        return self::siteIsUtf8() ? $value : self::convert($value, 'UTF-8', self::siteCharset());
    }

    /** Response data of the site in the service's charset (UTF-8). */
    public static function toService($value)
    {
        return self::siteIsUtf8() ? $value : self::convert($value, self::siteCharset(), 'UTF-8');
    }

    public static function jsonOut(array $response): void
    {
        echo json_encode(self::toService($response), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}

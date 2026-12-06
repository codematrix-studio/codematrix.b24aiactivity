<?php

namespace Hardcode\AiContentGenerator\Helper;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;

final class DbDateTime
{
    public static function toSqlLiteral(DateTime $dateTime): string
    {
        $helper = Application::getConnection()->getSqlHelper();

        return $helper->convertToDbString(date('Y-m-d H:i:s', $dateTime->getTimestamp()));
    }

    public static function nowSqlLiteral(): string
    {
        return self::toSqlLiteral(new DateTime());
    }
}

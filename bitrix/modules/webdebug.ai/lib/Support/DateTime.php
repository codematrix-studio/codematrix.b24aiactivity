<?php

declare(strict_types=1);

namespace WD\AI\Support;

use DateTime as PhpDateTime;
use DateTimeImmutable as PhpDateTimeImmutable;

use Bitrix\Main\Type\{Date as BxDate, DateTime as BxDateTime};

class DateTime
{
	public const DATETIME_MYSQL = 'Y-m-d H:i:s';

	/**
	 * Convert bitrix date to MySQL format
	 * @return ?string
	 */
	public static function convertToMysql(
		BxDateTime|BxDate|PhpDateTime|PhpDateTimeImmutable|null $datetime,
	): ?string {
		if (is_null($datetime)) {
			return null;
		}

		return $datetime->format(static::DATETIME_MYSQL);
	}
}

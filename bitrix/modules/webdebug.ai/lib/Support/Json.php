<?php

declare(strict_types=1);

namespace WD\AI\Support;

use Throwable;

class Json extends \Bitrix\Main\Web\Json
{
	/**
	 * Encode JSON with auto set serialize_precision = -1
	 * @return string
	 */
	public static function encode($data, $options = 0): string
	{
		$precision = ini_get('serialize_precision');

		ini_set('serialize_precision', '-1');

		try {
			return parent::encode($data, $options);
		} finally {
			if ($precision !== false) {
				ini_set('serialize_precision', $precision);
			}
		}
	}

	/**
	 * Try to decode JSON without showing error
	 * Returns NULL on error
	 * @return mixed
	 */
	public static function tryDecode(?string $jsonStr): mixed
	{
		if ($jsonStr === null) {
			return null;
		}

		try {
			return static::decode($jsonStr);
		} catch (Throwable) {
			return null;
		}
	}
}

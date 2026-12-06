<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Public hosts that are always allowed.
 */
final class BuiltInHosts
{
	public const HOSTS = [
		# vendor
		'webdebug.ru',
		#
		'1c-bitrix.ru',
		'2gis.ru',
		'aeroflot.ru',
		'alfabank.ru',
		'aliexpress.ru',
		'auto.ru',
		'aviasales.ru',
		'avito.ru',
		'bitbucket.org',
		'bitrix24.com',
		'bitrix24.ru',
		'bmstu.ru',
		'cbr.ru',
		'cloudflare.com',
		'consultant.ru',
		'deepseek.com',
		'dzen.ru',
		'garant.ru',
		'github.com',
		'githubusercontent.com',
		'gitlab.com',
		'google.com',
		'gosuslugi.ru',
		'gov.ru',
		'habr.com',
		'mail.ru',
		'mos.ru',
		'php.net',
		'python.org',
		'rabota.ru',
		'rambler.ru',
		'rutube.ru',
		'sberbank.ru',
		'stackoverflow.com',
		't.me',
		'tbank.ru',
		'telegram.org',
		'utair.ru',
		'vc.ru',
		'vk.com',
		'vtb.ru',
		'wikipedia.org',
		'ya.ru',
		'yandex.ru',
		'yandex.com',
		'youtube.com',
	];

	/**
	 * Get built-in domains as plain names.
	 *
	 * Every domain matches its subdomains, so wildcard prefixes are not stored.
	 *
	 * @return list<string>
	 */
	public static function getPatterns(): array
	{
		return array_values(array_unique(self::HOSTS));
	}
}

<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use Bitrix\Main\NotSupportedException as BxNotSupportedException;
use Bitrix\Main\ORM\Fields\CryptoField as BxCryptoField;

use WD\AI\Bitrix\Option;

/**
 * Encryption key used for the module secret fields.
 *
 * The key source is chosen once and stored in the module options: the site
 * `crypto.crypto_key` when it is configured, otherwise a generated module key.
 * The recorded source is never re-evaluated, so values encrypted earlier stay
 * readable after the site configuration changes.
 */
final class CryptoKey
{
	public const SOURCE_SITE = 'site';

	public const SOURCE_MODULE = 'module';

	private const OPTION_SOURCE = 'crypto_key_source';

	private const OPTION_KEY = 'crypto_key';

	private static ?string $key = null;

	private function __construct()
	{
	}

	/**
	 * Choose the key source and make sure the key is usable.
	 *
	 * @throws BxNotSupportedException
	 * @return void
	 */
	public static function ensure(): void
	{
		if (self::readSource() !== '') {
			self::get();

			return;
		}

		$siteKey = BxCryptoField::getDefaultKey();
		$source = $siteKey !== '' ? self::SOURCE_SITE : self::SOURCE_MODULE;
		$key = $siteKey !== '' ? $siteKey : self::generate();

		if (!BxCryptoField::cryptoAvailable($key)) {
			throw new BxNotSupportedException(
				'Crypto is not available: the openssl extension or its algorithms are missing.'
			);
		}

		if ($source === self::SOURCE_MODULE) {
			Option::set(self::OPTION_KEY, $key);
			// A parallel first request may store another key, keep the stored one.
			$storedKey = (string)Option::get(self::OPTION_KEY, '');
			$key = $storedKey !== '' ? $storedKey : $key;
		}

		Option::set(self::OPTION_SOURCE, $source);
		self::$key = $key;
	}

	/**
	 * Get the key of the recorded source.
	 *
	 * @throws BxNotSupportedException
	 * @return string
	 */
	public static function get(): string
	{
		if (self::$key !== null) {
			return self::$key;
		}

		$source = self::readSource();

		if ($source === '') {
			self::ensure();

			return self::$key ?? '';
		}

		if ($source === self::SOURCE_SITE) {
			$key = BxCryptoField::getDefaultKey();

			if ($key === '') {
				throw new BxNotSupportedException(
					'The site crypto key is missing, encrypted settings cannot be read.'
				);
			}

			return self::$key = $key;
		}

		if ($source === self::SOURCE_MODULE) {
			$key = (string)Option::get(self::OPTION_KEY, '');

			if ($key === '') {
				throw new BxNotSupportedException(
					'The module crypto key is missing, encrypted settings cannot be read.'
				);
			}

			return self::$key = $key;
		}

		throw new BxNotSupportedException("Unknown crypto key source `{$source}`.");
	}

	/**
	 * Delete the stored key source and value.
	 *
	 * @return void
	 */
	public static function delete(): void
	{
		Option::delete(self::OPTION_KEY);
		Option::delete(self::OPTION_SOURCE);
		self::$key = null;
	}

	/**
	 * @return string
	 */
	private static function readSource(): string
	{
		return (string)Option::get(self::OPTION_SOURCE, '');
	}

	/**
	 * @return string
	 */
	private static function generate(): string
	{
		return bin2hex(random_bytes(32));
	}
}

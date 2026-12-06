<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Localization\Loc;

/**
 * Access rules for raw Bitrix options.
 */
final class OptionData
{
	private const FORBIDDEN_NAMES = [
		'admin_passwordh',
		'backup_secret_key',
		'crypto_key',
		'crypto_key_source',
	];

	private function __construct()
	{
	}

	/**
	 * Check the option must never be exposed or changed through commands.
	 * @return bool
	 */
	public static function isForbidden(string $name): bool
	{
		if (str_starts_with($name, '~')) {
			return true;
		}

		return in_array(strtolower($name), self::FORBIDDEN_NAMES, true);
	}

	/**
	 * Ensure the option may be read or changed.
	 *
	 * @throws CommandAccessDeniedException
	 * @return void
	 */
	public static function assertAllowed(string $name): void
	{
		if (self::isForbidden($name)) {
			throw new CommandAccessDeniedException((string)Loc::getMessage(
				'ERROR_FORBIDDEN',
				class: self::class
			));
		}
	}
}

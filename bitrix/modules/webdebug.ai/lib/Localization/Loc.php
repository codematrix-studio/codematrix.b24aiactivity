<?php

declare(strict_types=1);

namespace WD\AI\Localization;

use ReflectionClass;

use Bitrix\Main\Localization\Loc as BxLoc;

use WD\AI\Bitrix\Option;
use WD\AI\Support\Json;

class Loc
{
	/**
	 * Manually loaded messages for environments without Bitrix.
	 *
	 * @var array<string, string>
	 */
	private static array $messages = [];

	/**
	 * Already loaded lang files.
	 *
	 * @var array<string, bool>
	 */
	private static array $loaded = [];

	/**
	 * Wrapper for \Bitrix\Main\Localization\Loc::loadMessages
	 * Can be used without filename: Loc::loadMessages()
	 * @return void
	 */
	public static function loadMessages(?string $filename = null): void
	{
		$class = static::class;

		if (is_null($filename)) {
			$backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
			if (!empty($backtrace)) {
				$filename = $backtrace[0]['file'] ?? '';
			}
		}

		if (!is_string($filename) || $filename === '') {
			return;
		}

		$key = $class . ':' . $filename;

		if (isset(self::$loaded[$key])) {
			return;
		}

		self::$loaded[$key] = true;

		if (class_exists(BxLoc::class)) {
			BxLoc::loadMessages($filename);
			return;
		}

		self::loadFallback($filename);
	}

	/**
	 * Load lang messages of a class file.
	 *
	 * The lang file mirrors the class file path: `lang/<lang>/lib/...`.
	 *
	 * @param class-string $class
	 * @return void
	 */
	public static function loadMessagesForClass(string $class): void
	{
		$filename = (new ReflectionClass($class))->getFileName();

		if (is_string($filename)) {
			self::loadMessages($filename);
		}
	}

	/**
	 * Read a lang file without Bitrix.
	 *
	 * Tries the current language, then `ru`, then `en`.
	 *
	 * @param string $filename class or admin file inside the module
	 * @return void
	 */
	private static function loadFallback(string $filename): void
	{
		$root = dirname(__DIR__, 2);

		if (!str_starts_with($filename, $root)) {
			return;
		}

		$relative = ltrim(substr($filename, strlen($root)), '/');
		$current = defined('LANGUAGE_ID') ? (string)LANGUAGE_ID : 'ru';
		$languages = array_unique([$current, 'ru', 'en']);

		foreach ($languages as $language) {
			$langFile = "{$root}/lang/{$language}/{$relative}";

			if (!is_file($langFile)) {
				continue;
			}

			$MESS = [];
			include $langFile;

			self::$messages = array_merge(self::$messages, $MESS);

			return;
		}
	}

	/**
	 * Get lang prefix by classname
	 * Examples:
	 * `\WD\AI\Service\Chat` => `WD_AI_SERVICE_CHAT_`
	 * `\WD\AI\Localization\Loc` => `WD_AI_LOCALIZATION_LOC_`
	 * @return string
	 */
	public static function getLangPrefixByClassName(
		string $class,
		bool $justNamespace = false
	): string {
		// Using cache
		static $cache = [];
		$prefix = &$cache[$class];
		if (is_string($prefix)) {
			return $prefix;
		}

		// Remove (if exists) backslashes at the beginning and end
		$prefix = trim($class, '\\');

		// Remove class name in namespace mode
		if ($justNamespace) {
			$prefix = substr($prefix, 0, strrpos($prefix, '\\') ?: null);
		}

		// Replace aZ to a_Z
		$from = '#([a-z])([A-Z])#';
		$to = '$1_$2';
		$prefix = preg_replace($from, $to, $prefix) ?: $prefix;
		$prefix = mb_convert_case($prefix, MB_CASE_UPPER);

		// Replace all backslashes with underscores
		$prefix = str_replace('\\', '_', $prefix);

		// Replace repeated underscores
		$prefix = preg_replace('#_{2,}#', '_', $prefix);

		// Add trailing '_'
		$prefix .= '_';

		return $prefix;
	}

	/**
	 * [static] Wrapper for \Bitrix\Main\Localization\Loc::getMessage
	 * @param array<string,scalar|null>|null $replace
	 * @param class-string|null $class
	 * @return string|null
	 */
	public static function getMessage(
		string $phrase,
		?array $replace = null,
		?string $language = null,
		?string $class = null,
		?bool $debug = false,
	): ?string {
		if (is_null($language)) {
			$language = LANGUAGE_ID;
		}

		$prefix = '';

		if ($class !== null) {
			self::loadMessagesForClass($class);
			$prefix = static::getLangPrefixByClassName($class);
		}

		if (class_exists(BxLoc::class)) {
			$message = BxLoc::getMessage($prefix . $phrase, $replace, $language);
		} else {
			$message = self::$messages[$prefix . $phrase] ?? null;

			if (is_string($message) && $replace !== null) {
				$message = str_replace(
					array_keys($replace),
					array_map(
						static fn($value): string => (string)$value,
						array_values($replace)
					),
					$message
				);
			}
		}

		if ($debug) {
			$messageDebug = is_string($message) && mb_strlen($message)
				? $message : var_export($message, true);
			return "[{$prefix}{$phrase}]: {$messageDebug}";
		}

		return $message;
	}

	/**
	 * Search lang-file for specified file and collect lang-phrases from it
	 * @return array<string,string>
	 */
	public static function getMessagesForFile(string $file, ?string $lang = null): array
	{
		return BxLoc::loadLanguageFile($file, $lang);
	}

	/**
	 * Compile all messages to JS
	 * @param array<string, array{
	 *   FILE: string,
	 *   MESS: array<string|string>
	 * }> $messageFiles
	 * @param array<string,string> $attributes
	 * @return string
	 */
	public static function compileLangMessages(
		array $messageFiles,
		array $attributes = []
	): string {
		$html = [];

		$attributes = array_map(
			fn($value, $key) =>
			sprintf('%s="%s"', $key, htmlspecialcharsbx($value)),
			array_values($attributes),
			array_keys($attributes)
		);
		$attributesStr = implode(' ', $attributes);

		// Bitrix system messages
		$messageFiles = [
			[
				'FILE' => '---',
				'MESS' => [
					'COOKIE_PREFIX' => Option::get('cookie_name', moduleId: 'main'),
					'bitrix_sessid' => (string)bitrix_sessid(),
				],
			],
			...$messageFiles
		];

		foreach ($messageFiles as $messagesData) {
			$filenameRel = $messagesData['FILE'];
			$messages = $messagesData['MESS'];

			// Prepare <script> with lang messages
			$json = Json::encode($messages, null);
			$html[] = <<<HTML
			<script {$attributesStr} data-file="{$filenameRel}">
			BX.message({$json});
			</script>
			HTML;
		}

		return implode("\n", $html);
	}

	/**
	 * Add phrases to BX.message
	 * @param array<string,string> $phrases
	 * @return void
	 */
	public static function addBxMessages(array $phrases): void
	{
		global $APPLICATION;

		$js = sprintf(
			'<script>BX.message(%s);</script>',
			Json::encode($phrases)
		);

		$APPLICATION->addHeadString($js);
	}
}

<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;
use WD\AI\Bitrix\Site as SiteHelper;

/**
 * Builds links to the Bitrix file manager and file editors.
 */
final class FileLinkData
{
	private const FILE_MANAGER = '/bitrix/admin/fileman_admin.php';

	private const FILE_EDITOR = '/bitrix/admin/fileman_file_edit.php';

	private const HTML_EDITOR = '/bitrix/admin/fileman_html_edit.php';

	private function __construct()
	{
	}

	/**
	 * Build a link to the file manager for a directory.
	 *
	 * @return string
	 */
	public static function directoryUrl(string $path, string $siteId, string $lang): string
	{
		return self::buildUri(self::FILE_MANAGER, [
			'lang' => $lang,
			'path' => $path,
			'site' => $siteId,
		]);
	}

	/**
	 * Build links to the available file editors.
	 *
	 * @return array{PHP: string, TXT: string, HTML: string}
	 */
	public static function fileUrls(string $path, string $siteId, string $lang): array
	{
		return [
			'PHP' => self::buildUri(self::FILE_EDITOR, [
				'path' => $path,
				'full_src' => 'Y',
				'site' => $siteId,
				'lang' => $lang,
				'filter' => 'Y',
				'set_filter' => 'Y',
			]),
			'TXT' => self::buildUri(self::FILE_EDITOR, [
				'lang' => $lang,
				'site' => $siteId,
				'path' => $path,
			]),
			'HTML' => self::buildUri(self::HTML_EDITOR, [
				'lang' => $lang,
				'site' => $siteId,
				'path' => $path,
			]),
		];
	}

	/**
	 * Resolve the site ID for a file manager link.
	 *
	 * @throws CommandException
	 * @return string
	 */
	public static function resolveSiteId(mixed $value): string
	{
		$siteId = is_string($value) ? trim($value) : '';

		if ($siteId === '') {
			$current = FileData::siteId();
			$siteId = $current !== false ? $current : '';
		}

		if ($siteId === '') {
			$default = SiteHelper::getDefaultSite();
			$siteId = is_array($default) ? (string)($default['LID'] ?? '') : '';
		}

		if ($siteId === '' || SiteHelper::getById($siteId) === null) {
			throw new CommandException((string)Loc::getMessage(
				'ERROR_SITE_NOT_FOUND',
				['#SITE_ID#' => $siteId],
				class: static::class
			));
		}

		return $siteId;
	}

	/**
	 * Resolve the interface language for a file manager link.
	 *
	 * @throws CommandException
	 * @return string
	 */
	public static function resolveLang(mixed $value): string
	{
		$lang = is_string($value) ? trim($value) : '';

		if ($lang === '') {
			$lang = defined('LANGUAGE_ID') ? (string)constant('LANGUAGE_ID') : 'ru';
		}

		if (preg_match('/^[a-z0-9_-]+$/i', $lang) !== 1) {
			throw new CommandException((string)Loc::getMessage('ERROR_LANG', class: static::class));
		}

		return $lang;
	}

	/**
	 * Build a URI with query parameters.
	 *
	 * @param array<string, string> $params
	 * @return string
	 */
	private static function buildUri(string $path, array $params): string
	{
		return $path . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
	}
}

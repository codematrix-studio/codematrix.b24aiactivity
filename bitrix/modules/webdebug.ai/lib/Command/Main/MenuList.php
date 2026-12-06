<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Data\Cache as BxCache;
use CAdminMenu as BxAdminMenu;
use CAdminPage as BxAdminPage;
use CUser as BxUser;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Support\File as FileHelper;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:menu')]
final class MenuList extends AbstractCommand
{
	private const CACHE_DIR = '/wd_ai/commands/main_menu';

	private const CACHE_TTL = 3600;

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'query' => [
					'description' => $this->loc('PARAM_QUERY'),
					'type' => 'string',
				],
				'queries' => [
					'description' => $this->loc('PARAM_QUERIES'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => [
							'PATH' => ['type' => 'string'],
							'TITLE' => ['type' => ['string', 'null']],
							'URL' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'matched' => ['type' => 'integer'],
				'total' => ['type' => 'integer'],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_ALL'),
			$this->loc('HINT_QUERY'),
			$this->loc('HINT_MATCH'),
			$this->loc('HINT_URL'),
			$this->loc('HINT_NO_GUESS'),
			$this->loc('HINT_QUERIES'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['query' => $this->loc('EXAMPLE_QUERY')];
	}

	protected function doExecute(array $params): array
	{
		$query = trim((string)($params['query'] ?? ''));
		$queries = array_values(array_filter(
			array_map('strval', is_array($params['queries'] ?? null) ? $params['queries'] : []),
			static fn(string $value): bool => trim($value) !== ''
		));

		if ($query !== '') {
			array_unshift($queries, $query);
		}

		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$all = $this->getMenuItems();

		if ($queries === []) {
			$items = $all;
		} else {
			$items = [];
			$seen = [];

			foreach (array_unique($queries) as $searchQuery) {
				foreach (MenuData::search($all, $searchQuery) as $item) {
					$key = $item['PATH'] . '|' . $item['URL'];

					if (!isset($seen[$key])) {
						$seen[$key] = true;
						$items[] = $item;
					}
				}
			}
		}

		return [
			'items' => $items,
			'matched' => count($items),
			'total' => count($all),
		];
	}

	/**
	 * Get the flattened admin menu from the cache or build it.
	 *
	 * The menu depends on the current user groups, language and site, so the
	 * cache key includes all of them.
	 *
	 * @return list<array{PATH: string, TITLE: string|null, URL: string}>
	 */
	private function getMenuItems(): array
	{
		$cache = BxCache::createInstance();
		$key = $this->cacheKey();

		if ($cache->initCache(self::CACHE_TTL, $key, self::CACHE_DIR)) {
			$vars = $cache->getVars();
			$items = is_array($vars) ? ($vars['items'] ?? null) : null;

			if (is_array($items)) {
				return self::normalizeItems($items);
			}
		}

		$items = $this->buildMenuItems();

		if ($cache->startDataCache(self::CACHE_TTL, $key, self::CACHE_DIR)) {
			$cache->endDataCache(['items' => $items]);
		}

		return $items;
	}

	/**
	 * Build the flattened admin menu from the Bitrix admin library.
	 *
	 * @return list<array{PATH: string, TITLE: string|null, URL: string}>
	 */
	private function buildMenuItems(): array
	{
		$this->includeAdminLib();

		$page = new BxAdminPage();
		$page->Init();

		$menu = new BxAdminMenu();
		$menu->Init($page->aModules);

		$globalMenu = is_array($menu->aGlobalMenu) ? $menu->aGlobalMenu : [];

		return MenuData::flatten($globalMenu);
	}

	/**
	 * Restore cached menu items and drop values of an unexpected shape.
	 *
	 * @param array<mixed> $items
	 * @return list<array{PATH: string, TITLE: string|null, URL: string}>
	 */
	private static function normalizeItems(array $items): array
	{
		$result = [];

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$path = $item['PATH'] ?? null;
			$title = $item['TITLE'] ?? null;
			$url = $item['URL'] ?? null;

			if (!is_string($path) || !is_string($url) || !($title === null || is_string($title))) {
				continue;
			}

			$result[] = [
				'PATH' => $path,
				'TITLE' => $title,
				'URL' => $url,
			];
		}

		return $result;
	}

	/**
	 * Build the cache key for the current context.
	 *
	 * @return string
	 */
	private function cacheKey(): string
	{
		return 'main_menu_' . md5(implode('|', [
			defined('LANGUAGE_ID') ? (string)constant('LANGUAGE_ID') : '',
			defined('SITE_ID') ? (string)constant('SITE_ID') : '',
			implode(',', self::currentUserGroups()),
		]));
	}

	/**
	 * Get the sorted group IDs of the current user.
	 *
	 * @return list<int>
	 */
	private static function currentUserGroups(): array
	{
		/** @var ?BxUser */
		global $USER;

		if (!($USER instanceof BxUser)) {
			return [];
		}

		$groups = array_map('intval', $USER->GetUserGroupArray());
		sort($groups);

		return array_values(array_unique($groups));
	}

	/**
	 * Load the Bitrix admin library when it is not loaded yet.
	 *
	 * @throws CommandException
	 * @return void
	 */
	private function includeAdminLib(): void
	{
		if (class_exists(BxAdminPage::class) && class_exists(BxAdminMenu::class)) {
			return;
		}

		$bitrixRoot = defined('BX_ROOT') ? (string)constant('BX_ROOT') : '/bitrix';
		$filename = FileHelper::documentRoot() . rtrim($bitrixRoot, '/') . '/modules/main/interface/admin_lib.php';

		if (!is_file($filename)) {
			throw new CommandException($this->loc('ERROR_LIB'));
		}

		require_once $filename;
	}
}

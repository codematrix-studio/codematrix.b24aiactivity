<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\Catalog\CatalogData;
use WD\AI\Command\CommandException;
use WD\AI\Command\File\FileData;
use WD\AI\Command\File\FileLinkData;
use WD\AI\Command\Iblock\IblockData;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:link')]
final class Link extends AbstractCommand
{
	private const MAX_OBJECTS = 50;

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
				'objects' => [
					'description' => $this->loc('PARAM_OBJECTS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'maxItems' => self::MAX_OBJECTS,
					'minItems' => 1,
					'type' => 'array',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
			],
			'required' => ['objects'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'result' => [
					'items' => [
						'properties' => [
							'error' => ['type' => 'string'],
							'object' => ['type' => 'string'],
							'url' => ['type' => 'string'],
						],
						'required' => ['object'],
						'type' => 'object',
					],
					'type' => 'array',
				],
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
			$this->loc('HINT_OBJECTS'),
			$this->loc('HINT_CODE'),
			$this->loc('HINT_ORDER_ID'),
			$this->loc('HINT_ID'),
			$this->loc('HINT_URL'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'objects' => [
				'element:123',
				'file:/catalog/index.php',
				'directory:/bitrix/templates/.default',
			],
		];
	}

	protected function doExecute(array $params): array
	{
		$objects = is_array($params['objects'] ?? null) ? $params['objects'] : [];

		if ($objects === []) {
			throw new CommandException($this->loc('ERROR_OBJECTS'));
		}

		$lang = defined('LANGUAGE_ID') ? (string)constant('LANGUAGE_ID') : 'ru';
		$result = [];

		foreach ($objects as $value) {
			$object = is_string($value) ? trim($value) : '';

			try {
				$result[] = [
					'object' => $object,
					'url' => $this->buildUrl($object, $params, $lang),
				];
			} catch (CommandException $error) {
				$result[] = [
					'error' => $error->getMessage(),
					'object' => $object,
				];
			}
		}

		return ['result' => $result];
	}

	/**
	 * Build an admin URL for one `type:value` object reference.
	 *
	 * @param array<string, mixed> $params
	 * @throws CommandException
	 * @return string
	 */
	private function buildUrl(string $object, array $params, string $lang): string
	{
		[$type, $value] = $this->parseObject($object);

		if ($type === AdminLinkType::File || $type === AdminLinkType::Directory) {
			return $this->fileUrl($type, $value, $params['site_id'] ?? null, $lang);
		}

		$id = 0;
		$code = '';
		$orderId = 0;

		if ($type->requiresOrderId()) {
			[$orderId, $id] = $this->parseOrderPair($type, $value);
		} elseif ($type->usesCode()) {
			$code = $value;
		} else {
			$id = $this->parseId($type, $value);
		}

		$this->assertAccess($type, $code);

		return match ($type) {
			AdminLinkType::Element, AdminLinkType::Product => $this->elementUrl($type, $id),
			AdminLinkType::Iblock => $this->iblockUrl($id, $lang),
			AdminLinkType::Section => $this->sectionUrl($id),
			default => $this->simpleUrl($type, $id, $code, $orderId, $lang),
		};
	}

	/**
	 * Parse a `type:value` object reference.
	 *
	 * @throws CommandException
	 * @return array{AdminLinkType, string}
	 */
	private function parseObject(string $object): array
	{
		$separator = strpos($object, ':');

		if ($separator === false || $separator === 0) {
			throw new CommandException($this->loc('ERROR_OBJECT_FORMAT'));
		}

		$type = AdminLinkType::tryFrom(trim(substr($object, 0, $separator)));

		if ($type === null) {
			throw new CommandException($this->loc('ERROR_TYPE'));
		}

		$value = trim(substr($object, $separator + 1));

		if ($value === '') {
			throw new CommandException($this->loc('ERROR_OBJECT_VALUE', ['#TYPE#' => $type->value]));
		}

		return [$type, $value];
	}

	/**
	 * @throws CommandException
	 * @return int
	 */
	private function parseId(AdminLinkType $type, string $value): int
	{
		if (preg_match('#^[1-9]\d*$#', $value) !== 1) {
			throw new CommandException($this->loc('ERROR_ID', ['#TYPE#' => $type->value]));
		}

		return (int)$value;
	}

	/**
	 * @throws CommandException
	 * @return array{int, int}
	 */
	private function parseOrderPair(AdminLinkType $type, string $value): array
	{
		if (preg_match('#^([1-9]\d*)/([1-9]\d*)$#', $value, $matches) !== 1) {
			throw new CommandException($this->loc('ERROR_ORDER_ID', ['#TYPE#' => $type->value]));
		}

		return [(int)$matches[1], (int)$matches[2]];
	}

	/**
	 * Build a file manager or file editor URL.
	 *
	 * @throws CommandException
	 * @return string
	 */
	private function fileUrl(
		AdminLinkType $type,
		string $path,
		mixed $site,
		string $lang,
	): string {
		$absolute = FileData::resolveExisting($path);

		if (FileData::isSymlink($path)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		$siteId = FileLinkData::resolveSiteId($site);

		if ($type === AdminLinkType::Directory) {
			if (!is_dir($absolute)) {
				throw new CommandException($this->loc('ERROR_NOT_DIR'));
			}

			if (!FileData::can('fm_view_listing', $absolute)) {
				throw new CommandException($this->loc('ERROR_RIGHTS'));
			}

			if (!is_readable($absolute)) {
				throw new CommandException($this->loc('ERROR_READABLE'));
			}

			return FileLinkData::directoryUrl(
				FileData::relative($absolute),
				$siteId,
				$lang
			);
		}

		if (!is_file($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_FILE'));
		}

		FileData::assertReadAllowed($absolute);

		if (!FileData::can('fm_view_file', $absolute)) {
			throw new CommandException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$urls = FileLinkData::fileUrls(
			FileData::relative($absolute),
			$siteId,
			$lang
		);

		return $urls['PHP'];
	}

	/**
	 * @throws CommandException
	 * @return void
	 */
	private function assertAccess(AdminLinkType $type, string $code): void
	{
		if ($type === AdminLinkType::User) {
			if (!UserHelper::canViewUsers()) {
				throw new CommandException($this->loc('ERROR_USER_ACCESS'));
			}

			return;
		}

		if ($type === AdminLinkType::Group) {
			if (!UserHelper::canViewGroups()) {
				throw new CommandException($this->loc('ERROR_GROUP_ACCESS'));
			}

			return;
		}

		if ($type === AdminLinkType::ModuleSettings) {
			if (!ModuleAccess::canRead($code)) {
				throw new CommandException($this->loc('ERROR_MODULE_ACCESS', ['#MODULE_ID#' => $code]));
			}

			return;
		}

		if ($type === AdminLinkType::AdminPage) {
			if (!UserHelper::isAdmin()) {
				throw new CommandException($this->loc('ERROR_ACCESS'));
			}

			return;
		}

		$moduleId = $type->moduleId();

		if ($moduleId !== null && !ModuleAccess::canRead($moduleId)) {
			throw new CommandException($this->loc('ERROR_MODULE_ACCESS', ['#MODULE_ID#' => $moduleId]));
		}
	}

	/**
	 * @throws CommandException
	 * @return string
	 */
	private function elementUrl(AdminLinkType $type, int $id): string
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_IBLOCK_MODULE'));
		}

		$iblockId = IblockData::getElementIblockId($id);

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $id)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $id]));
		}

		if ($type === AdminLinkType::Product && CatalogData::getProduct($id) === null) {
			throw new CommandException($this->loc('ERROR_PRODUCT_NOT_FOUND', ['#ID#' => $id]));
		}

		$url = IBlock::getElementAdminUrl($id);

		if ($url === null) {
			throw new CommandException($this->loc('ERROR_ELEMENT_URL', ['#ID#' => $id]));
		}

		return $url;
	}

	/**
	 * @throws CommandException
	 * @return string
	 */
	private function iblockUrl(int $id, string $lang): string
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_IBLOCK_MODULE'));
		}

		if (!IblockAccess::canReadIblock($id)) {
			throw new CommandException($this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $id]));
		}

		$iblock = IBlock::getList([$id])[$id] ?? null;
		$typeId = is_array($iblock) ? trim((string)($iblock['IBLOCK_TYPE_ID'] ?? '')) : '';

		if ($typeId === '') {
			throw new CommandException($this->loc('ERROR_IBLOCK_TYPE', ['#ID#' => $id]));
		}

		return AdminLinkData::iblock($id, $typeId, $lang);
	}

	/**
	 * @throws CommandException
	 * @return string
	 */
	private function sectionUrl(int $id): string
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_IBLOCK_MODULE'));
		}

		$section = IblockData::getSectionById($id);
		$iblockId = is_array($section) ? (int)($section['IBLOCK_ID'] ?? 0) : 0;

		if ($iblockId <= 0 || !IblockAccess::canReadSection($iblockId, $id)) {
			throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND', ['#ID#' => $id]));
		}

		$sections = IBlock::getSectionsDictionary([$id]);
		$url = $sections[$id]['URL'] ?? null;

		if (!is_string($url)) {
			throw new CommandException($this->loc('ERROR_SECTION_URL', ['#ID#' => $id]));
		}

		return $url;
	}

	/**
	 * @throws CommandException
	 * @return string
	 */
	private function simpleUrl(
		AdminLinkType $type,
		int $id,
		string $code,
		int $orderId,
		string $lang,
	): string {
		return match ($type) {
			AdminLinkType::Agent => AdminLinkData::agent($id, $lang),
			AdminLinkType::Delivery => AdminLinkData::delivery($id, $lang),
			AdminLinkType::Extra => AdminLinkData::extra($id, $lang),
			AdminLinkType::Group => AdminLinkData::group($id, $lang),
			AdminLinkType::IblockType => AdminLinkData::iblockType($code, $lang),
			AdminLinkType::Measure => AdminLinkData::measure($id, $lang),
			AdminLinkType::Order => AdminLinkData::order($id, $lang),
			AdminLinkType::OrderStatus => AdminLinkData::orderStatus($code, $lang),
			AdminLinkType::PaySystem => AdminLinkData::paySystem($id),
			AdminLinkType::Payment => AdminLinkData::payment($orderId, $id, $lang),
			AdminLinkType::PersonType => AdminLinkData::personType($id, $lang),
			AdminLinkType::PriceType => AdminLinkData::priceType($id, $lang),
			AdminLinkType::Rounding => AdminLinkData::rounding($id, $lang),
			AdminLinkType::Shipment => AdminLinkData::shipment($orderId, $id, $lang),
			AdminLinkType::Site => AdminLinkData::site($code, $lang),
			AdminLinkType::Store => AdminLinkData::store($id),
			AdminLinkType::Template => AdminLinkData::template($code, $lang),
			AdminLinkType::User => AdminLinkData::user($id, $lang),
			AdminLinkType::Vat => AdminLinkData::vat($id, $lang),
			AdminLinkType::ModuleSettings => AdminLinkData::moduleSettings($code, $lang),
			AdminLinkType::AdminPage => AdminLinkData::adminPage($code, $lang),
			default => throw new CommandException($this->loc('ERROR_NOT_SUPPORTED', ['#TYPE#' => $type->value])),
		};
	}
}

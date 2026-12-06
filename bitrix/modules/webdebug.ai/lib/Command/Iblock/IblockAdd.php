<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;
use CIBlockType;
use CSite;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:iblock.add')]
final class IblockAdd extends AbstractCommand
{
	private const DEFAULT_SORT = 500;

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
				'type' => [
					'description' => $this->loc('PARAM_TYPE'),
					'minLength' => 1,
					'type' => 'string',
				],
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'active' => [
					'default' => true,
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'code' => [
					'description' => $this->loc('PARAM_CODE'),
					'type' => 'string',
				],
				'description' => [
					'description' => $this->loc('PARAM_DESCRIPTION'),
					'type' => 'string',
				],
				'site_ids' => [
					'description' => $this->loc('PARAM_SITE_IDS'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'sort' => [
					'default' => self::DEFAULT_SORT,
					'description' => $this->loc('PARAM_SORT'),
					'maximum' => 1000000,
					'minimum' => 0,
					'type' => 'integer',
				],
			],
			'required' => ['type', 'name'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return (new IblockGet())->getResult();
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!IblockAccess::canAddIblock()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$type = trim((string)($params['type'] ?? ''));
		$name = trim((string)($params['name'] ?? ''));

		if ($type === '') {
			throw new CommandException($this->loc('ERROR_TYPE'));
		}

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		if (!is_array(CIBlockType::GetByID($type)->Fetch())) {
			throw new CommandException($this->loc('ERROR_TYPE_NOT_FOUND'));
		}

		$fields = $this->buildFields($params, $type, $name);
		$iblock = new CIBlock();
		$iblockId = (int)$iblock->Add($fields);

		if ($iblockId <= 0) {
			throw new CommandException(
				trim($iblock->LAST_ERROR) !== ''
					? $iblock->LAST_ERROR
					: $this->loc('ERROR_ADD')
			);
		}

		return ['iblock' => IblockSnapshot::read($iblockId)];
	}

	/**
	 * Build the Bitrix fields from the command parameters.
	 *
	 * @param array<mixed> $params
	 * @return array<string, mixed>
	 */
	private function buildFields(array $params, string $type, string $name): array
	{
		$fields = [
			'ACTIVE' => ($params['active'] ?? true) === true ? 'Y' : 'N',
			'IBLOCK_TYPE_ID' => $type,
			'NAME' => $name,
			'SORT' => max(0, min((int)($params['sort'] ?? self::DEFAULT_SORT), 1000000)),
		];

		$code = trim((string)($params['code'] ?? ''));

		if ($code !== '') {
			$fields['CODE'] = $code;
		}

		$description = trim((string)($params['description'] ?? ''));

		if ($description !== '') {
			$fields['DESCRIPTION'] = $description;
		}

		$sites = $this->getSites($params['site_ids'] ?? null);

		if ($sites !== []) {
			$fields['LID'] = $sites;
		}

		return $fields;
	}

	/**
	 * Get the site IDs for the new iblock.
	 *
	 * @return list<string>
	 */
	private function getSites(mixed $siteIds): array
	{
		$sites = [];

		if (is_array($siteIds)) {
			foreach ($siteIds as $siteId) {
				if (!is_string($siteId) || $siteId === '') {
					continue;
				}

				if (!is_array(CSite::GetByID($siteId)->Fetch())) {
					continue;
				}

				$sites[] = $siteId;
			}
		}

		if ($sites !== []) {
			return array_values(array_unique($sites));
		}

		$defaultSite = (string)CSite::GetDefSite();

		return $defaultSite !== '' ? [$defaultSite] : [];
	}
}

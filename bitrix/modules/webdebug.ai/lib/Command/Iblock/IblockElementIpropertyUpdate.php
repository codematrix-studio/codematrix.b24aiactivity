<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use Bitrix\Iblock\InheritedProperty\ElementTemplates as BxElementTemplates;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

/**
 * Updates SEO templates of an iblock element.
 */
#[MutatingCommand(id: 'iblock:element.iproperty.update')]
final class IblockElementIpropertyUpdate extends AbstractCommand
{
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
				'element_id' => [
					'description' => $this->loc('PARAM_ELEMENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'templates' => [
					'additionalProperties' => [
						'maxLength' => 2000,
						'type' => 'string',
					],
					'description' => $this->loc('PARAM_TEMPLATES'),
					'minProperties' => 1,
					'type' => 'object',
				],
			],
			'required' => ['element_id', 'templates'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'templates' => [
					'items' => [
						'properties' => [
							'CODE' => ['type' => 'string'],
							'INHERITED' => ['type' => 'boolean'],
							'TEMPLATE' => ['type' => 'string'],
						],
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
			$this->loc('HINT_READ'),
			$this->loc('HINT_CODES'),
			$this->loc('HINT_CLEAR'),
			$this->loc('HINT_MACROS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'element_id' => 123,
			'templates' => [
				'ELEMENT_META_TITLE' => $this->loc('TEXT_EXAMPLE_TITLE'),
				'ELEMENT_META_DESCRIPTION' => $this->loc('TEXT_EXAMPLE_DESCRIPTION'),
			],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['element_id'] ?? 0);

		if ($elementId <= 0) {
			throw new CommandException($this->loc('ERROR_ELEMENT_ID'));
		}

		$iblockId = IblockData::getElementIblockId($elementId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$templates = $this->normalizeTemplates($params['templates'] ?? null);

		if ($templates === []) {
			throw new CommandException($this->loc('ERROR_NO_TEMPLATES'));
		}

		(new BxElementTemplates($iblockId, $elementId))->set($templates);

		return [
			'templates' => IblockData::getIpropertyTemplates($iblockId, $elementId),
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function normalizeTemplates(mixed $value): array
	{
		if (!is_array($value)) {
			return [];
		}

		$allowed = array_flip(IblockData::ELEMENT_IPROPERTY_CODES);
		$templates = [];

		foreach ($value as $code => $template) {
			$code = strtoupper(trim((string)$code));

			if (!isset($allowed[$code])) {
				throw new CommandException($this->loc('ERROR_UNKNOWN_CODE', ['#CODE#' => $code]));
			}

			if (!is_string($template)) {
				throw new CommandException($this->loc('ERROR_TEMPLATE_TYPE', ['#CODE#' => $code]));
			}

			$templates[$code] = trim($template);
		}

		return $templates;
	}
}

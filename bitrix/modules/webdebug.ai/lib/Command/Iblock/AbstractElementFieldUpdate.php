<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\RowSchema;

/**
 * Common result schema and update helper for the element field commands.
 */
abstract class AbstractElementFieldUpdate extends AbstractCommand
{
	public function getResult(): array
	{
		return [
			'properties' => [
				'element' => [
					'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	protected function updateElement(int $elementId, array $fields): array
	{
		return ['element' => IblockElementUpdater::update($elementId, $fields)];
	}
}

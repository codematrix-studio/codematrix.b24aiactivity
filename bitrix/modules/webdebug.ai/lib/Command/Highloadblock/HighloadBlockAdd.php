<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use Bitrix\Highloadblock\HighloadBlockLangTable as BxLang;
use Bitrix\Highloadblock\HighloadBlockTable as BxBlock;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'highloadblock:block.add')]
final class HighloadBlockAdd extends AbstractCommand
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
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'table_name' => [
					'description' => $this->loc('PARAM_TABLE_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'title' => [
					'description' => $this->loc('PARAM_TITLE'),
					'type' => 'string',
				],
			],
			'required' => ['name', 'table_name'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'block' => [
					'properties' => [
						'FIELDS_COUNT' => ['type' => 'integer'],
						'ID' => ['type' => 'integer'],
						'NAME' => ['type' => 'string'],
						'TABLE_NAME' => ['type' => 'string'],
						'TITLE' => ['type' => 'string'],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('highloadblock')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$name = trim((string)($params['name'] ?? ''));
		$tableName = trim((string)($params['table_name'] ?? ''));

		if ($name === '' || $tableName === '') {
			throw new CommandException($this->loc('ERROR_FIELDS'));
		}

		$result = BxBlock::add([
			'NAME' => $name,
			'TABLE_NAME' => $tableName,
		]);

		if (!$result->isSuccess()) {
			throw new CommandException(implode('; ', $result->getErrorMessages()));
		}

		$blockId = (int)$result->getId();
		$title = trim((string)($params['title'] ?? ''));

		if ($title !== '') {
			$langResult = BxLang::add([
				'ID' => $blockId,
				'LID' => LANGUAGE_ID,
				'NAME' => $title,
			]);

			if (!$langResult->isSuccess()) {
				throw new CommandException(implode('; ', $langResult->getErrorMessages()));
			}
		}

		$block = HighloadData::getBlock($blockId);

		if ($block === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['block' => $block];
	}
}

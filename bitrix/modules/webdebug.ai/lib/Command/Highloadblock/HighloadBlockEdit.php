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

#[MutatingCommand(id: 'highloadblock:block.edit')]
final class HighloadBlockEdit extends AbstractCommand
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
				'id' => [
					'description' => $this->loc('PARAM_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'type' => 'string',
				],
				'title' => [
					'description' => $this->loc('PARAM_TITLE'),
					'type' => 'string',
				],
			],
			'required' => ['id'],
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

		$blockId = (int)($params['id'] ?? 0);
		$changes = 0;
		$name = trim((string)($params['name'] ?? ''));

		if ($name !== '') {
			$result = BxBlock::update($blockId, ['NAME' => $name]);

			if (!$result->isSuccess()) {
				throw new CommandException(implode('; ', $result->getErrorMessages()));
			}

			$changes++;
		}

		if (array_key_exists('title', $params)) {
			$title = trim((string)$params['title']);
			$existing = BxLang::getList([
				'filter' => [
					'=ID' => $blockId,
					'=LID' => LANGUAGE_ID,
				],
				'select' => ['ID', 'LID'],
			])->fetch();

			if ($title === '') {
				if (is_array($existing)) {
					BxLang::delete([
						'ID' => $blockId,
						'LID' => LANGUAGE_ID,
					]);
				}
			} else {
				$langResult = is_array($existing)
					? BxLang::update(
						[
							'ID' => $blockId,
							'LID' => LANGUAGE_ID,
						],
						['NAME' => $title]
					)
					: BxLang::add([
						'ID' => $blockId,
						'LID' => LANGUAGE_ID,
						'NAME' => $title,
					]);

				if (!$langResult->isSuccess()) {
					throw new CommandException(implode('; ', $langResult->getErrorMessages()));
				}
			}

			$changes++;
		}

		if ($changes === 0) {
			throw new CommandException($this->loc('ERROR_EMPTY'));
		}

		$block = HighloadData::getBlock($blockId);

		if ($block === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['block' => $block];
	}
}

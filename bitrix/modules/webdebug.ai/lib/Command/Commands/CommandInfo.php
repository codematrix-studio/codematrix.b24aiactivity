<?php

declare(strict_types=1);

namespace WD\AI\Command\Commands;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\PromptCatalog;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\Registry as CommandRegistry;
use WD\AI\Permission\CommandPermissions;
use WD\AI\Permission\ModuleAvailability;

#[ReadCommand(id: 'commands:info')]
final class CommandInfo extends AbstractCommand
{
	private const DEFAULT_MAX_CHARS = 60000;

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
				'groups' => [
					'description' => $this->loc('PARAM_GROUPS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'maxItems' => 20,
					'minItems' => 1,
					'type' => 'array',
				],
				'max_chars' => [
					'default' => self::DEFAULT_MAX_CHARS,
					'description' => $this->loc('PARAM_MAX_CHARS'),
					'maximum' => 120000,
					'minimum' => 1000,
					'type' => 'integer',
				],
			],
			'required' => ['groups'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'groups' => [
					'items' => [
						'properties' => [
							'CONTENT' => ['type' => 'string'],
							'ID' => ['type' => 'string'],
							'TITLE' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'skipped' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'truncated' => ['type' => 'boolean'],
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
			$this->loc('HINT_GROUPS'),
			$this->loc('HINT_LOOP'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['groups' => ['file', 'iblock']];
	}

	protected function doExecute(array $params): array
	{
		$userId = UserHelper::getId() ?? 0;

		if ($userId <= 0) {
			throw new CommandException($this->loc('ERROR_NOT_AUTHORIZED'));
		}

		$requested = $params['groups'] ?? null;

		if (!is_array($requested) || $requested === []) {
			throw new CommandException($this->loc('ERROR_GROUPS'));
		}

		$registry = new CommandRegistry();
		$known = array_flip($registry->getGroups());
		$catalog = new PromptCatalog($registry);
		$permissions = new CommandPermissions($registry, new ModuleAvailability());
		$enabled = $permissions->getEnabledIds($userId);
		$maxChars = max(1000, min((int)($params['max_chars'] ?? self::DEFAULT_MAX_CHARS), 120000));
		$groups = [];
		$skipped = [];
		$total = 0;

		foreach (array_values(array_unique(array_map('strval', $requested))) as $group) {
			$group = trim($group);

			if ($group === '' || !isset($known[$group])) {
				$skipped[] = $group;
				continue;
			}

			$content = $catalog->buildGroup($group, $enabled);

			if ($total + mb_strlen($content) > $maxChars) {
				$skipped[] = $group;
				continue;
			}

			$groups[] = [
				'CONTENT' => $content,
				'ID' => $group,
				'TITLE' => $catalog->getGroupTitle($group),
			];
			$total += mb_strlen($content);
		}

		return [
			'groups' => $groups,
			'skipped' => $skipped,
			'truncated' => $skipped !== [],
		];
	}
}

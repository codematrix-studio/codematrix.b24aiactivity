<?php

declare(strict_types=1);

namespace WD\AI\Command\Ai;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\User;
use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;
use WD\AI\Skill\Registry as SkillRegistry;

#[ReadCommand(id: 'ai:skill')]
final class Skill extends AbstractCommand
{
	public const ID = 'ai:skill';

	private const DEFAULT_MAX_CHARS = 60_000;

	private const DEFAULT_MAX_LOAD = 5;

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
				'codes' => [
					'description' => $this->loc('PARAM_CODES'),
					'items' => [
						'type' => 'string',
					],
					'type' => 'array',
				],
			],
			'required' => ['codes'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'loaded' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'not_found' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'skipped' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'skills' => [
					'items' => [
						'properties' => [
							'code' => ['type' => 'string'],
							'content' => ['type' => 'string'],
							'name' => ['type' => 'string'],
							'source' => ['type' => 'string'],
						],
						'type' => 'object',
					],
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
			$this->loc('HINT_BEFORE'),
			$this->loc('HINT_ARRAY'),
			$this->loc('HINT_CATALOG'),
			$this->loc('HINT_ALREADY'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['codes' => ['iblock-setup']];
	}

	protected function doExecute(array $params): array
	{
		$userId = User::getId() ?? 0;

		if ($userId <= 0) {
			throw new CommandException($this->loc('ERROR_NOT_AUTHORIZED'));
		}

		$codes = $this->normalizeCodes($params['codes'] ?? null);
		$maxLoad = $this->getLimit('max_load', self::DEFAULT_MAX_LOAD);

		if (count($codes) > $maxLoad) {
			throw new CommandException($this->loc('ERROR_LIMIT', ['#MAX#' => $maxLoad]));
		}

		$maxChars = $this->getLimit('max_chars', self::DEFAULT_MAX_CHARS);
		$registry = new SkillRegistry();
		$loaded = [];
		$notFound = [];
		$skills = [];
		$skipped = [];
		$total = 0;

		foreach ($codes as $code) {
			$skill = $registry->get($code, $userId);

			if ($skill === null) {
				$notFound[] = $code;
				continue;
			}

			$length = mb_strlen($skill->content);

			if ($total + $length > $maxChars) {
				$skipped[] = $code;
				continue;
			}

			$loaded[] = $code;
			$total += $length;
			$skills[] = [
				'code' => $skill->code,
				'content' => $skill->content,
				'name' => $skill->name,
				'source' => $skill->source,
			];
		}

		return [
			'loaded' => $loaded,
			'not_found' => $notFound,
			'skills' => $skills,
			'skipped' => $skipped,
			'truncated' => $skipped !== [],
		];
	}

	/**
	 * @return list<string>
	 */
	private function normalizeCodes(mixed $value): array
	{
		if (!is_array($value)) {
			throw new CommandException($this->loc('ERROR_CODES'));
		}

		$result = [];

		foreach ($value as $code) {
			if (!is_string($code) || trim($code) === '') {
				continue;
			}

			$code = strtolower(trim($code));

			if (!in_array($code, $result, true)) {
				$result[] = $code;
			}
		}

		if ($result === []) {
			throw new CommandException($this->loc('ERROR_EMPTY'));
		}

		return $result;
	}

	private function getLimit(string $name, int $default): int
	{
		$option = $name === 'max_chars'
			? OptionRegistry::SKILLS_MAX_CHARS
			: OptionRegistry::SKILLS_MAX_LOAD;
		$value = (new Options())->getGlobal($option);

		if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
			return $default;
		}

		return max(1, (int)$value);
	}
}

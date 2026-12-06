<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use RuntimeException;

use Bitrix\Main\SiteTable as BxSiteTable;
use Bitrix\Main\SiteTemplateTable as BxSiteTemplateTable;
use CSiteTemplate as BxSiteTemplate;

use WD\AI\Bitrix\Database as DatabaseHelper;
use WD\AI\Bitrix\Site as SiteHelper;
use WD\AI\Bitrix\SiteTemplate as SiteTemplateHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'main:site.template.set')]
final class SiteTemplateSet extends AbstractCommand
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
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'minLength' => 1,
					'type' => 'string',
				],
				'condition' => [
					'description' => $this->loc('PARAM_CONDITION'),
					'enum' => [
						SiteTemplateHelper::TYPE_DEFAULT,
						SiteTemplateHelper::TYPE_PATH,
						SiteTemplateHelper::TYPE_URL,
					],
					'type' => 'string',
				],
				'template' => [
					'description' => $this->loc('PARAM_TEMPLATE'),
					'minLength' => 1,
					'type' => 'string',
				],
				'action' => [
					'description' => $this->loc('PARAM_ACTION'),
					'enum' => ['set', 'delete'],
					'type' => 'string',
				],
				'path' => [
					'description' => $this->loc('PARAM_PATH'),
					'type' => 'string',
				],
				'url_param' => [
					'description' => $this->loc('PARAM_URL_PARAM'),
					'type' => 'string',
				],
				'url_value' => [
					'description' => $this->loc('PARAM_URL_VALUE'),
					'type' => 'string',
				],
			],
			'required' => ['site_id', 'condition'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'rule' => [
					'properties' => [
						'ACTION' => ['type' => 'string'],
						'AFTER' => $this->rulesSchema(),
						'BEFORE' => $this->rulesSchema(),
						'CONDITION' => ['type' => 'string'],
						'SITE_ID' => ['type' => 'string'],
						'TEMPLATE' => ['type' => ['string', 'null']],
					],
					'type' => 'object',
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
			$this->loc('HINT_ACTION'),
			$this->loc('HINT_SITE'),
			$this->loc('HINT_PATH'),
			$this->loc('HINT_URL'),
			$this->loc('HINT_DUPLICATES'),
			$this->loc('HINT_OTHER_CONDITIONS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'site_id' => 's1',
			'template' => 'landing',
			'action' => 'set',
			'condition' => 'path',
			'path' => '/promo/',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditSiteTemplates()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$siteId = trim((string)($params['site_id'] ?? ''));
		$template = trim((string)($params['template'] ?? ''));
		$action = trim((string)($params['action'] ?? 'set'));
		$type = trim((string)($params['condition'] ?? ''));

		if (!in_array($action, ['set', 'delete'], true)) {
			throw new CommandException($this->loc('ERROR_ACTION'));
		}

		if ($siteId === '') {
			throw new CommandException($this->loc('ERROR_SITE'));
		}

		if (SiteHelper::getById($siteId) === null) {
			throw new CommandException($this->loc('ERROR_SITE_NOT_FOUND', [
				'#SITE_ID#' => $siteId,
			]));
		}

		$condition = $this->condition($type, $params);
		$key = SiteTemplateHelper::conditionKey($condition);

		if ($key === null) {
			throw new CommandException($this->loc('ERROR_CONDITION'));
		}

		if ($action === 'delete') {
			if ($key === SiteTemplateHelper::TYPE_DEFAULT) {
				throw new CommandException($this->loc('ERROR_DELETE_DEFAULT'));
			}

			return $this->deleteRules($siteId, $condition, $key);
		}

		if ($template === '' || !$this->templateExists($template)) {
			throw new CommandException($this->loc('ERROR_TEMPLATE', [
				'#TEMPLATE#' => $template,
			]));
		}

		DatabaseHelper::startTransaction();

		try {
			$before = $this->rules($siteId, $key);

			if ($before === []) {
				$result = BxSiteTemplateTable::add([
					'CONDITION' => $condition,
					'SITE_ID' => $siteId,
					'SORT' => SiteTemplateHelper::sortForCondition($condition),
					'TEMPLATE' => $template,
				]);

				if (!$result->isSuccess()) {
					throw new RuntimeException(implode('; ', $result->getErrorMessages()));
				}
			} else {
				$keep = $before[0];

				$result = BxSiteTemplateTable::update((int)$keep['ID'], [
					'TEMPLATE' => $template,
				]);

				if (!$result->isSuccess()) {
					throw new RuntimeException(implode('; ', $result->getErrorMessages()));
				}

				foreach (array_slice($before, 1) as $duplicate) {
					$result = BxSiteTemplateTable::delete((int)$duplicate['ID']);

					if (!$result->isSuccess()) {
						throw new RuntimeException(implode('; ', $result->getErrorMessages()));
					}
				}
			}

			$after = $this->rules($siteId, $key);
			DatabaseHelper::commitTransaction();
		} catch (\Throwable $error) {
			DatabaseHelper::rollbackTransaction();

			throw new CommandException($this->loc('ERROR_SAVE', [
				'#ERROR#' => $error->getMessage(),
			]));
		}

		BxSiteTable::cleanCache();

		return [
			'rule' => [
				'ACTION' => 'set',
				'AFTER' => $after,
				'BEFORE' => $before,
				'CONDITION' => $condition,
				'SITE_ID' => $siteId,
				'TEMPLATE' => $template,
			],
		];
	}

	/**
	 * Delete all rules with the specified condition.
	 *
	 * @param string $siteId
	 * @param string $condition
	 * @param string $key
	 * @return array<string, mixed>
	 */
	private function deleteRules(string $siteId, string $condition, string $key): array
	{
		DatabaseHelper::startTransaction();

		try {
			$before = $this->rules($siteId, $key);

			foreach ($before as $rule) {
				$result = BxSiteTemplateTable::delete((int)$rule['ID']);

				if (!$result->isSuccess()) {
					throw new RuntimeException(implode('; ', $result->getErrorMessages()));
				}
			}

			DatabaseHelper::commitTransaction();
		} catch (\Throwable $error) {
			DatabaseHelper::rollbackTransaction();

			throw new CommandException($this->loc('ERROR_SAVE', [
				'#ERROR#' => $error->getMessage(),
			]));
		}

		BxSiteTable::cleanCache();

		return [
			'rule' => [
				'ACTION' => 'delete',
				'AFTER' => [],
				'BEFORE' => $before,
				'CONDITION' => $condition,
				'SITE_ID' => $siteId,
				'TEMPLATE' => null,
			],
		];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return string
	 */
	private function condition(string $type, array $params): string
	{
		if ($type === SiteTemplateHelper::TYPE_DEFAULT) {
			return '';
		}

		if ($type === SiteTemplateHelper::TYPE_PATH) {
			$condition = SiteTemplateHelper::pathCondition(
				(string)($params['path'] ?? '')
			);

			if ($condition === null) {
				throw new CommandException($this->loc('ERROR_PATH'));
			}

			return $condition;
		}

		if ($type === SiteTemplateHelper::TYPE_URL) {
			$condition = SiteTemplateHelper::urlCondition(
				(string)($params['url_param'] ?? ''),
				(string)($params['url_value'] ?? '')
			);

			if ($condition === null) {
				throw new CommandException($this->loc('ERROR_URL'));
			}

			return $condition;
		}

		throw new CommandException($this->loc('ERROR_CONDITION'));
	}

	private function templateExists(string $template): bool
	{
		$result = BxSiteTemplate::GetList([], ['ID' => $template], ['ID']);

		return is_array($result->Fetch());
	}

	/**
	 * @return list<array{CONDITION: string, ID: int, SORT: int, TEMPLATE: string}>
	 */
	private function rules(string $siteId, string $key): array
	{
		$rows = BxSiteTemplateTable::getList([
			'filter' => ['=SITE_ID' => $siteId],
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
		])->fetchAll();
		$rules = [];

		foreach ($rows as $row) {
			$condition = (string)($row['CONDITION'] ?? '');

			if (SiteTemplateHelper::conditionKey($condition) !== $key) {
				continue;
			}

			$rules[] = [
				'CONDITION' => $condition,
				'ID' => (int)($row['ID'] ?? 0),
				'SORT' => (int)($row['SORT'] ?? 0),
				'TEMPLATE' => (string)($row['TEMPLATE'] ?? ''),
			];
		}

		return $rules;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function rulesSchema(): array
	{
		return [
			'items' => [
				'additionalProperties' => false,
				'properties' => [
					'CONDITION' => ['type' => 'string'],
					'ID' => ['type' => 'integer'],
					'SORT' => ['type' => 'integer'],
					'TEMPLATE' => ['type' => 'string'],
				],
				'type' => 'object',
			],
			'type' => 'array',
		];
	}
}

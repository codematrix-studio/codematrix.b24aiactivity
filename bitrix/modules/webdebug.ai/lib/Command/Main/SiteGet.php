<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CSite as BxSite;
use CSiteTemplate as BxSiteTemplate;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\Site as SiteHelper;

#[ReadCommand(id: 'main:site.get')]
final class SiteGet extends AbstractCommand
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
			],
			'required' => ['site_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'site' => [
					'additionalProperties' => true,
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
		return [$this->loc('HINT_TEMPLATES')];
	}

	protected function doExecute(array $params): array
	{
		$siteId = trim((string)($params['site_id'] ?? ''));
		$site = $siteId === '' ? null : SiteHelper::getById($siteId);

		if ($site === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#SITE_ID#' => $siteId]));
		}

		$templates = $this->templates($siteId);
		$site['TEMPLATE'] = $this->defaultTemplate($templates);
		$site['TEMPLATES'] = $templates;

		return ['site' => $site];
	}

	/**
	 * Get the default template ID from the site template rules.
	 *
	 * @param list<array{CONDITION: string, NAME: string, PATH: string, SORT: int, TEMPLATE: string}> $templates
	 * @return string
	 */
	private function defaultTemplate(array $templates): string
	{
		foreach ($templates as $template) {
			if ($template['CONDITION'] === '') {
				return $template['TEMPLATE'];
			}
		}

		return '';
	}

	/**
	 * Get template rules of the site.
	 *
	 * @return list<array{CONDITION: string, NAME: string, PATH: string, SORT: int, TEMPLATE: string}>
	 */
	private function templates(string $siteId): array
	{
		$index = $this->templateIndex();
		$result = BxSite::GetTemplateList($siteId);
		$items = [];

		while ($row = $result->fetch()) {
			$templateId = (string)($row['TEMPLATE'] ?? '');

			$items[] = [
				'CONDITION' => (string)($row['CONDITION'] ?? ''),
				'NAME' => (string)($index[$templateId]['NAME'] ?? $templateId),
				'PATH' => (string)($index[$templateId]['PATH'] ?? ''),
				'SORT' => (int)($row['SORT'] ?? 0),
				'TEMPLATE' => $templateId,
			];
		}

		return $items;
	}

	/**
	 * Get names and paths of all site templates.
	 *
	 * @return array<string, array{NAME: string, PATH: string}>
	 */
	private function templateIndex(): array
	{
		$result = BxSiteTemplate::GetList(
			['name' => 'asc', 'sort' => 'asc'],
			[],
			['ID', 'NAME']
		);
		$index = [];

		while ($row = $result->Fetch()) {
			$id = (string)($row['ID'] ?? '');

			if ($id !== '') {
				$index[$id] = [
					'NAME' => (string)($row['NAME'] ?? $id),
					'PATH' => (string)($row['PATH'] ?? ''),
				];
			}
		}

		return $index;
	}
}

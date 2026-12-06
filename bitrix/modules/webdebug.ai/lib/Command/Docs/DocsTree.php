<?php

declare(strict_types=1);

namespace WD\AI\Command\Docs;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Docs\Repository;

#[ReadCommand(id: 'docs:tree')]
final class DocsTree extends AbstractCommand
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
				'section' => [
					'description' => $this->loc('PARAM_SECTION'),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'articles' => ['type' => 'integer'],
				'tree' => [
					'additionalProperties' => [
						'properties' => [
							'items' => [
								'additionalProperties' => [
									'type' => 'string',
								],
								'type' => 'object',
							],
							'size' => ['type' => 'string'],
							'title' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'object',
				],
				'version' => ['type' => 'string'],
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
			$this->loc('HINT_TREE'),
			$this->loc('HINT_CHOOSE'),
			$this->loc('HINT_NO_CONTENT'),
		];
	}

	protected function doExecute(array $params): array
	{
		$repository = new Repository();

		if (!$repository->isAvailable()) {
			throw new CommandException($this->loc('ERROR_NOT_INSTALLED'));
		}

		$titles = [];

		foreach ($repository->getOutline() as $node) {
			if (($node['type'] ?? '') !== 'section') {
				continue;
			}

			$titles[(string)($node['id'] ?? '')] = (string)($node['name'] ?? '');
		}

		$index = $repository->getIndex();
		$section = is_string($params['section'] ?? null) ? trim($params['section']) : '';
		$onlySectionId = '';

		if ($section !== '') {
			$onlySectionId = $this->resolveSectionId($section, $index, $titles);

			if ($onlySectionId === '') {
				throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND', ['#SECTION#' => $section]));
			}
		}

		$tree = [];
		$articles = 0;

		foreach ($index as $sectionId => $items) {
			if ($onlySectionId !== '' && $sectionId !== $onlySectionId) {
				continue;
			}

			$sectionItems = [];
			$size = 0;

			foreach ($items as $item) {
				$id = (string)($item['id'] ?? '');

				if ($id === '') {
					continue;
				}

				$itemSize = (int)($item['size'] ?? 0);
				$articles++;
				$size += $itemSize;
				$sectionItems[$id] = (string)($item['title'] ?? '')
					. ' (' . $this->formatSize($itemSize) . ')';
			}

			$tree[$sectionId] = [
				'title' => $titles[$sectionId] ?? $sectionId,
				'items' => (object)$sectionItems,
				'size' => $this->formatSize($size),
			];
		}

		$manifest = $repository->getManifest();

		return [
			'articles' => $articles,
			'tree' => (object)$tree,
			'version' => (string)($manifest['commit'] ?? ''),
		];
	}

	/**
	 * Find a section ID by its identifier or display name.
	 *
	 * @param array<string, list<array<string, mixed>>> $index
	 * @param array<string, string> $titles
	 * @return string
	 */
	private function resolveSectionId(string $section, array $index, array $titles): string
	{
		if (isset($index[$section])) {
			return $section;
		}

		$needle = mb_strtolower($section);

		foreach ($titles as $id => $title) {
			if (isset($index[$id]) && mb_strtolower($title) === $needle) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * Format an article size in kilobytes.
	 *
	 * @return string
	 */
	private function formatSize(int $size): string
	{
		return number_format($size / 1000, 1, '.', '') . ' Kb';
	}
}

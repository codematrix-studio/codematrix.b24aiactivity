<?php

declare(strict_types=1);

namespace WD\AI\Cli;

/**
 * Renders the command catalog as a directory tree.
 */
final class CommandTree
{
	/**
	 * @param list<array<string, mixed>> $catalog
	 * @return string
	 */
	public function render(array $catalog): string
	{
		$groups = [];

		foreach ($catalog as $item) {
			$group = (string)($item['group'] ?? '');
			$id = (string)($item['id'] ?? '');

			if ($group === '' || $id === '') {
				continue;
			}

			$groups[$group][] = $id;
		}

		ksort($groups, SORT_STRING);

		$output = '';
		$groupIndex = 0;
		$groupCount = count($groups);

		foreach ($groups as $group => $ids) {
			$groupIndex++;
			$output .= $group . "/\n";
			$prefix = $groupIndex === $groupCount ? '    ' : '│   ';
			sort($ids, SORT_STRING);
			$lastCommand = count($ids) - 1;

			foreach ($ids as $position => $id) {
				$branch = $position === $lastCommand ? '└── ' : '├── ';
				$output .= $prefix . $branch . $id . "\n";
			}
		}

		return $output;
	}
}

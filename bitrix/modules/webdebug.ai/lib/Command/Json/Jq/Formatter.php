<?php

declare(strict_types=1);

namespace WD\AI\Command\Json\Jq;

/**
 * Formats jq output as compact or pretty JSON.
 */
final class Formatter
{
	public function format(mixed $value, int $indent = 2, bool $compact = false, bool $sortKeys = false): string
	{
		if ($compact || $indent <= 0) {
			return (string)json_encode(
				$value,
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
			);
		}

		return $this->pretty($value, 0, $indent, $sortKeys);
	}

	private function pretty(mixed $value, int $level, int $indent, bool $sortKeys): string
	{
		if (is_array($value)) {
			if ($value === []) {
				return '[]';
			}

			$items = [];

			foreach ($value as $item) {
				$items[] = $this->pad($level + 1, $indent) . $this->pretty($item, $level + 1, $indent, $sortKeys);
			}

			return "[\n" . implode(",\n", $items) . "\n" . $this->pad($level, $indent) . ']';
		}

		if (is_object($value)) {
			$properties = get_object_vars($value);

			if ($properties === []) {
				return '{}';
			}

			if ($sortKeys) {
				ksort($properties, SORT_STRING);
			}

			$items = [];

			foreach ($properties as $key => $item) {
				$items[] = $this->pad($level + 1, $indent)
					. (string)json_encode((string)$key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
					. ': '
					. $this->pretty($item, $level + 1, $indent, $sortKeys);
			}

			return "{\n" . implode(",\n", $items) . "\n" . $this->pad($level, $indent) . '}';
		}

		return (string)json_encode(
			$value,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
		);
	}

	private function pad(int $level, int $indent): string
	{
		return str_repeat(' ', $level * $indent);
	}
}

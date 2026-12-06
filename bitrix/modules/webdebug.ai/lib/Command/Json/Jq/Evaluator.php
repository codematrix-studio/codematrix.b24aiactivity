<?php

declare(strict_types=1);

namespace WD\AI\Command\Json\Jq;

use WD\AI\Command\CommandException;

/**
 * Evaluates the supported jq subset.
 *
 * A filter returns a stream of values: every eval method returns a list.
 */
final class Evaluator
{
	/**
	 * @param array<string, mixed> $node
	 * @param mixed $input
	 * @throws CommandException
	 * @return list<mixed>
	 */
	public function evaluate(array $node, mixed $input): array
	{
		return $this->evalNode($node, $input);
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalNode(array $node, mixed $input): array
	{
		return match ($node['type']) {
			'identity' => [$input],
			'literal' => [$node['value']],
			'pipe' => $this->evalPipe($node, $input),
			'comma' => [...$this->evalNode($node['left'], $input), ...$this->evalNode($node['right'], $input)],
			'access' => $this->evalAccess($node, $input),
			'array' => $this->evalArray($node, $input),
			'object' => $this->evalObject($node, $input),
			'binary' => $this->evalBinary($node, $input),
			'unary' => $this->evalUnary($node, $input),
			'alternative' => $this->evalAlternative($node, $input),
			'optional' => $this->evalOptional($node, $input),
			'call' => $this->evalCall($node, $input),
			'if' => $this->evalIf($node, $input),
			default => throw new CommandException('Unsupported expression `' . $node['type'] . '`'),
		};
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalPipe(array $node, mixed $input): array
	{
		$result = [];

		foreach ($this->evalNode($node['left'], $input) as $value) {
			$result = [...$result, ...$this->evalNode($node['right'], $value)];
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalAccess(array $node, mixed $input): array
	{
		$result = [];

		foreach ($this->evalNode($node['base'], $input) as $base) {
			if ($node['kind'] === 'field') {
				$result[] = $this->field($base, (string)$node['value']);
				continue;
			}

			if ($node['kind'] === 'iterate') {
				$result = [...$result, ...$this->iterate($base)];
				continue;
			}

			if ($node['kind'] === 'index') {
				$index = $this->first($node['value'], $input);
				$result[] = $this->index($base, $index);
				continue;
			}

			$from = $node['from'] === null ? null : $this->first($node['from'], $input);
			$to = $node['to'] === null ? null : $this->first($node['to'], $input);
			$result[] = $this->slice($base, $from, $to);
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalArray(array $node, mixed $input): array
	{
		if ($node['expr'] === null) {
			return [[]];
		}

		return [$this->evalNode($node['expr'], $input)];
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalObject(array $node, mixed $input): array
	{
		$result = [];

		foreach ($node['entries'] as $entry) {
			$value = $this->first($entry['value'], $input);
			$key = (string)$entry['key'];

			if ($result === []) {
				$result = [new \stdClass()];
			}

			foreach ($result as $index => $object) {
				$object = (array)$object;
				$object[$key] = $value;
				$result[$index] = (object)$object;
			}
		}

		return $result === [] ? [new \stdClass()] : $result;
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalBinary(array $node, mixed $input): array
	{
		$operator = (string)$node['op'];

		if ($operator === 'and' || $operator === 'or') {
			$left = $this->truthy($this->first($node['left'], $input));
			$right = $this->truthy($this->first($node['right'], $input));

			return [$operator === 'and' ? ($left && $right) : ($left || $right)];
		}

		$result = [];

		foreach ($this->evalNode($node['left'], $input) as $left) {
			foreach ($this->evalNode($node['right'], $input) as $right) {
				$result[] = $this->applyBinary($operator, $left, $right);
			}
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalUnary(array $node, mixed $input): array
	{
		$value = $this->first($node['expr'], $input);

		return [$node['op'] === 'not' ? !$this->truthy($value) : -$this->number($value)];
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalAlternative(array $node, mixed $input): array
	{
		$left = array_values(array_filter(
			$this->evalNode($node['left'], $input),
			fn(mixed $value): bool => $this->truthy($value)
		));

		return $left !== [] ? $left : $this->evalNode($node['right'], $input);
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalOptional(array $node, mixed $input): array
	{
		try {
			return $this->evalNode($node['expr'], $input);
		} catch (CommandException) {
			return [];
		}
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalIf(array $node, mixed $input): array
	{
		foreach ($node['branches'] as $branch) {
			$condition = $this->evalNode($branch['condition'], $input);

			foreach ($condition as $value) {
				if ($this->truthy($value)) {
					return $this->evalNode($branch['value'], $input);
				}
			}
		}

		return $this->evalNode($node['else'], $input);
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<mixed>
	 */
	private function evalCall(array $node, mixed $input): array
	{
		$name = (string)$node['name'];
		$argument = $node['argument'];

		return match ($name) {
			'select' => $this->callSelect($argument, $input),
			'map' => $this->callMap($argument, $input),
			'keys' => $this->callKeys($input, true),
			'keys_unsorted' => $this->callKeys($input, false),
			'length' => [$this->length($input)],
			'type' => [$this->type($input)],
			'has' => [$this->callHas($argument, $input)],
			'add' => [$this->callAdd($input)],
			'flatten' => [$this->flatten($input)],
			'sort' => [$this->sortValues($this->array($input))],
			'sort_by' => $this->callSortBy($argument, $input),
			'unique' => [$this->unique($this->array($input))],
			'group_by' => $this->callGroupBy($argument, $input),
			'join' => [$this->callJoin($argument, $input)],
			'split' => $this->callSplit($argument, $input),
			'tostring' => [$this->toString($input)],
			'tonumber' => [$this->toNumber($input)],
			'startswith' => [$this->callStringTest($argument, $input, 'startswith')],
			'endswith' => [$this->callStringTest($argument, $input, 'endswith')],
			'contains' => [$this->callContains($argument, $input)],
			'ascii_downcase' => [mb_strtolower($this->string($input))],
			'ascii_upcase' => [mb_strtoupper($this->string($input))],
			'to_entries' => [$this->toEntries($input)],
			'from_entries' => [$this->fromEntries($input)],
			'with_entries' => $this->callWithEntries($argument, $input),
			'values' => $input === null ? [] : [$input],
			'arrays' => is_array($input) ? [$input] : [],
			'objects' => is_object($input) ? [$input] : [],
			'strings' => is_string($input) ? [$input] : [],
			'numbers' => is_int($input) || is_float($input) ? [$input] : [],
			'booleans' => is_bool($input) ? [$input] : [],
			'nulls' => $input === null ? [$input] : [],
			'empty' => [],
			'del' => $this->callDel($argument, $input),
			'not' => [!$this->truthy($input)],
			default => throw new CommandException('Unsupported function `' . $name . '`'),
		};
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callDel(?array $argument, mixed $input): array
	{
		if ($argument === null) {
			throw new CommandException('del requires an argument');
		}

		$paths = $this->paths($argument, $input);

		if ($paths === []) {
			throw new CommandException('del expects a path');
		}

		return [$this->deletePaths($input, $paths)];
	}

	/**
	 * @param array<string, mixed> $node
	 * @return list<list<string|int>>
	 */
	private function paths(array $node, mixed $input): array
	{
		if ($node['type'] === 'identity') {
			return [[]];
		}

		if ($node['type'] === 'comma') {
			return [...$this->paths($node['left'], $input), ...$this->paths($node['right'], $input)];
		}

		if ($node['type'] !== 'access') {
			throw new CommandException('del expects field or index paths');
		}

		$paths = $this->paths($node['base'], $input);
		$segment = null;

		if ($node['kind'] === 'field') {
			$segment = (string)$node['value'];
		} elseif ($node['kind'] === 'index') {
			$segment = $this->first($node['value'], $input);
		}

		if ($segment === null) {
			throw new CommandException('del expects field or index paths');
		}

		$result = [];

		foreach ($paths as $path) {
			$result[] = [...$path, $segment];
		}

		return $result;
	}

	/**
	 * @param list<list<string|int>> $paths
	 */
	private function deletePaths(mixed $value, array $paths): mixed
	{
		usort($paths, static fn(array $left, array $right): int => count($right) <=> count($left));

		foreach ($paths as $path) {
			$value = $this->deletePath($value, $path);
		}

		return $value;
	}

	/**
	 * @param list<string|int> $path
	 */
	private function deletePath(mixed $value, array $path): mixed
	{
		if ($path === []) {
			return null;
		}

		$segment = array_shift($path);

		if (is_array($value) && is_int($segment)) {
			if (!array_key_exists($segment, $value)) {
				return $value;
			}

			if ($path === []) {
				array_splice($value, $segment, 1);

				return $value;
			}

			$value[$segment] = $this->deletePath($value[$segment], $path);

			return $value;
		}

		if (is_object($value) || (is_array($value) && !array_is_list($value))) {
			$object = is_object($value) ? get_object_vars($value) : $value;
			$key = (string)$segment;

			if (!array_key_exists($key, $object)) {
				return $value;
			}

			if ($path === []) {
				unset($object[$key]);

				return (object)$object;
			}

			$object[$key] = $this->deletePath($object[$key], $path);

			return (object)$object;
		}

		return $value;
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callSelect(?array $argument, mixed $input): array
	{
		if ($argument === null) {
			throw new CommandException('select requires an argument');
		}

		foreach ($this->evalNode($argument, $input) as $value) {
			if ($this->truthy($value)) {
				return [$input];
			}
		}

		return [];
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callMap(?array $argument, mixed $input): array
	{
		if ($argument === null) {
			throw new CommandException('map requires an argument');
		}

		$result = [];

		foreach ($this->array($input) as $item) {
			$result = [...$result, ...$this->evalNode($argument, $item)];
		}

		return [$result];
	}

	/**
	 * @return list<mixed>
	 */
	private function callKeys(mixed $input, bool $sorted): array
	{
		if (is_array($input)) {
			$keys = array_keys($input);
		} elseif (is_object($input)) {
			$keys = array_keys(get_object_vars($input));
		} else {
			throw new CommandException('keys expects an array or object');
		}

		if ($sorted) {
			if (is_array($input)) {
				sort($keys);
			} else {
				sort($keys, SORT_STRING);
			}
		}

		return [$keys];
	}

	/**
	 * @param array<string, mixed>|null $argument
	 */
	private function callHas(?array $argument, mixed $input): bool
	{
		$key = $argument === null ? null : $this->first($argument, $input);

		if (is_array($input)) {
			return is_int($key) && array_key_exists($key, $input);
		}

		if (is_object($input)) {
			return is_string($key) && property_exists($input, $key);
		}

		throw new CommandException('has expects an array or object');
	}

	private function callAdd(mixed $input): mixed
	{
		$result = null;

		foreach ($this->array($input) as $item) {
			$result = $result === null ? $item : $this->add($result, $item);
		}

		return $result;
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callSortBy(?array $argument, mixed $input): array
	{
		if ($argument === null) {
			throw new CommandException('sort_by requires an argument');
		}

		$items = $this->array($input);
		$decorated = [];

		foreach ($items as $item) {
			$decorated[] = [$this->first($argument, $item), $item];
		}

		usort($decorated, fn(array $left, array $right): int => $this->compare($left[0], $right[0]));

		return [array_column($decorated, 1)];
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callGroupBy(?array $argument, mixed $input): array
	{
		if ($argument === null) {
			throw new CommandException('group_by requires an argument');
		}

		$groups = [];
		$keys = [];

		foreach ($this->array($input) as $item) {
			$keyValue = $this->first($argument, $item);
			$key = $this->encode($keyValue);
			$keys[$key] ??= $keyValue;
			$groups[$key][] = $item;
		}

		uksort($groups, fn(string $left, string $right): int => $this->compare($keys[$left], $keys[$right]));

		return [array_values($groups)];
	}

	/**
	 * @param array<string, mixed>|null $argument
	 */
	private function callJoin(?array $argument, mixed $input): string
	{
		$separator = $argument === null ? '' : $this->string($this->first($argument, $input));

		return implode($separator, array_map(
			fn(mixed $value): string => $value === null ? '' : $this->scalarString($value),
			$this->array($input)
		));
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callSplit(?array $argument, mixed $input): array
	{
		$separator = $argument === null ? '' : $this->string($this->first($argument, $input));

		if ($separator === '') {
			throw new CommandException('split separator must not be empty');
		}

		return [explode($separator, $this->string($input))];
	}

	/**
	 * @param array<string, mixed>|null $argument
	 */
	private function callStringTest(?array $argument, mixed $input, string $operation): bool
	{
		$needle = $argument === null ? '' : $this->string($this->first($argument, $input));
		$haystack = $this->string($input);

		return $operation === 'startswith'
			? str_starts_with($haystack, $needle)
			: str_ends_with($haystack, $needle);
	}

	/**
	 * @param array<string, mixed>|null $argument
	 */
	private function callContains(?array $argument, mixed $input): bool
	{
		$needle = $argument === null ? null : $this->first($argument, $input);

		if (is_string($input)) {
			return str_contains($input, $this->string($needle));
		}

		if (is_array($input)) {
			if (is_array($needle)) {
				foreach ($needle as $item) {
					if (!in_array($item, $input, true)) {
						return false;
					}
				}

				return true;
			}

			return in_array($needle, $input, true);
		}

		throw new CommandException('contains expects a string or array');
	}

	/**
	 * @param array<string, mixed>|null $argument
	 * @return list<mixed>
	 */
	private function callWithEntries(?array $argument, mixed $input): array
	{
		$entries = $this->toEntries($input);

		if ($argument === null) {
			return [$this->fromEntries($entries)];
		}

		$mapped = [];

		foreach ($entries as $entry) {
			$mapped = [...$mapped, ...$this->evalNode($argument, $entry)];
		}

		return [$this->fromEntries($mapped)];
	}

	/**
	 * @return list<object{key: string, value: mixed}>
	 */
	private function toEntries(mixed $input): array
	{
		$entries = [];

		foreach ($this->objectArray($input) as $key => $value) {
			$entries[] = (object)['key' => (string)$key, 'value' => $value];
		}

		return $entries;
	}

	/**
	 * @param mixed $input
	 */
	private function fromEntries(mixed $input): object
	{
		$result = [];

		foreach ($this->array($input) as $entry) {
			$entry = (array)$entry;
			$key = $entry['key'] ?? $entry['Key'] ?? null;
			$value = $entry['value'] ?? $entry['Value'] ?? null;

			if (is_string($key)) {
				$result[$key] = $value;
			}
		}

		return (object)$result;
	}

	/**
	 * @param string $operator
	 */
	private function applyBinary(string $operator, mixed $left, mixed $right): mixed
	{
		return match ($operator) {
			'+' => $this->add($left, $right),
			'-' => $this->subtract($left, $right),
			'*' => $this->number($left) * $this->number($right),
			'/' => $this->number($left) / $this->number($right),
			'%' => $this->number($left) % $this->number($right),
			'==' => $left == $right,
			'!=' => $left != $right,
			'<' => $this->compare($left, $right) < 0,
			'<=' => $this->compare($left, $right) <= 0,
			'>' => $this->compare($left, $right) > 0,
			'>=' => $this->compare($left, $right) >= 0,
			default => throw new CommandException('Unsupported operator `' . $operator . '`'),
		};
	}

	private function add(mixed $left, mixed $right): mixed
	{
		if (is_int($left) || is_float($left)) {
			return $this->number($left) + $this->number($right);
		}

		if (is_string($left) && is_string($right)) {
			return $left . $right;
		}

		if (is_array($left) && is_array($right)) {
			return [...$left, ...$right];
		}

		if (is_object($left) && is_object($right)) {
			return (object)array_merge(get_object_vars($left), get_object_vars($right));
		}

		throw new CommandException('Cannot add values of different types');
	}

	private function subtract(mixed $left, mixed $right): mixed
	{
		if (is_int($left) || is_float($left)) {
			return $this->number($left) - $this->number($right);
		}

		if (is_array($left) && is_array($right)) {
			return array_values(array_filter($left, fn(mixed $item): bool => !in_array($item, $right, true)));
		}

		throw new CommandException('Cannot subtract values of different types');
	}

	private function field(mixed $input, string $name): mixed
	{
		if (is_object($input)) {
			$vars = get_object_vars($input);

			return $vars[$name] ?? null;
		}

		if (is_array($input) && !array_is_list($input)) {
			return $input[$name] ?? null;
		}

		throw new CommandException('Cannot access field `' . $name . '`');
	}

	private function index(mixed $input, mixed $index): mixed
	{
		if (is_array($input)) {
			if (!is_int($index)) {
				throw new CommandException('Array index must be an integer');
			}

			if ($index < 0) {
				$index += count($input);
			}

			return $input[$index] ?? null;
		}

		if (is_object($input) && is_string($index)) {
			return get_object_vars($input)[$index] ?? null;
		}

		throw new CommandException('Cannot index this value');
	}

	private function slice(mixed $input, mixed $from, mixed $to): mixed
	{
		if (!is_array($input) && !is_string($input)) {
			throw new CommandException('Cannot slice this value');
		}

		$length = is_array($input) ? count($input) : mb_strlen($input);
		$start = $from === null ? 0 : (int)$from;
		$end = $to === null ? $length : (int)$to;
		$start = $start < 0 ? max(0, $length + $start) : min($start, $length);
		$end = $end < 0 ? max(0, $length + $end) : min($end, $length);

		return is_array($input)
			? array_slice($input, $start, max(0, $end - $start))
			: mb_substr($input, $start, max(0, $end - $start));
	}

	/**
	 * @return list<mixed>
	 */
	private function iterate(mixed $input): array
	{
		if (is_array($input)) {
			return array_values($input);
		}

		if (is_object($input)) {
			return array_values(get_object_vars($input));
		}

		throw new CommandException('Cannot iterate over this value');
	}

	private function length(mixed $input): int
	{
		if (is_array($input)) {
			return count($input);
		}

		if (is_object($input)) {
			return count(get_object_vars($input));
		}

		if (is_string($input)) {
			return mb_strlen($input);
		}

		if (is_int($input) || is_float($input)) {
			return (int)abs($input);
		}

		return 0;
	}

	private function type(mixed $input): string
	{
		return match (true) {
			$input === null => 'null',
			is_bool($input) => 'boolean',
			is_int($input), is_float($input) => 'number',
			is_string($input) => 'string',
			is_array($input) => 'array',
			default => 'object',
		};
	}

	private function toString(mixed $input): string
	{
		if (is_string($input)) {
			return $input;
		}

		return (string)json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	private function toNumber(mixed $input): int|float
	{
		if (!is_string($input) || !is_numeric($input)) {
			throw new CommandException('Cannot convert to number');
		}

		return str_contains($input, '.') ? (float)$input : (int)$input;
	}

	/**
	 * @return list<mixed>
	 */
	private function flatten(mixed $input): array
	{
		$result = [];

		foreach ($this->array($input) as $item) {
			if (is_array($item)) {
				$result = [...$result, ...$this->flatten($item)];
			} else {
				$result[] = $item;
			}
		}

		return $result;
	}

	/**
	 * @param list<mixed> $values
	 * @return list<mixed>
	 */
	private function sortValues(array $values): array
	{
		usort($values, fn(mixed $left, mixed $right): int => $this->compare($left, $right));

		return $values;
	}

	/**
	 * @param list<mixed> $values
	 * @return list<mixed>
	 */
	private function unique(array $values): array
	{
		$values = $this->sortValues($values);
		$result = [];

		foreach ($values as $value) {
			if ($result === [] || $this->encode($value) !== $this->encode($result[count($result) - 1])) {
				$result[] = $value;
			}
		}

		return $result;
	}

	private function compare(mixed $left, mixed $right): int
	{
		if (is_int($left) || is_float($left)) {
			return $this->number($left) <=> $this->number($right);
		}

		if (is_string($left) && is_string($right)) {
			return strcmp($left, $right);
		}

		return strcmp($this->encode($left), $this->encode($right));
	}

	private function encode(mixed $value): string
	{
		return (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	private function scalarString(mixed $value): string
	{
		return is_string($value)
			? $value
			: (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @return list<mixed>
	 */
	private function array(mixed $input): array
	{
		if (!is_array($input)) {
			throw new CommandException('Expected an array');
		}

		return array_values($input);
	}

	/**
	 * @return array<string|int, mixed>
	 */
	private function objectArray(mixed $input): array
	{
		if (is_object($input)) {
			return get_object_vars($input);
		}

		if (is_array($input) && !array_is_list($input)) {
			return $input;
		}

		throw new CommandException('Expected an object');
	}

	/**
	 * @param array<string, mixed> $node
	 */
	private function first(array $node, mixed $input): mixed
	{
		$values = $this->evalNode($node, $input);

		return $values[0] ?? null;
	}

	private function truthy(mixed $value): bool
	{
		return $value !== null && $value !== false;
	}

	private function number(mixed $value): int|float
	{
		if (!is_int($value) && !is_float($value)) {
			throw new CommandException('Expected a number');
		}

		return $value;
	}

	private function string(mixed $value): string
	{
		if (!is_string($value)) {
			throw new CommandException('Expected a string');
		}

		return $value;
	}
}

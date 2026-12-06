<?php

declare(strict_types=1);

namespace WD\AI\Command\Json\Jq;

use WD\AI\Command\CommandException;

/**
 * Builds an AST for the supported jq subset.
 *
 * AST nodes are arrays to keep the parser small; the evaluator interprets them.
 */
final class Parser
{
	/** @var list<array{type: string, value: mixed, offset: int}> */
	private array $tokens;

	private int $position = 0;

	/**
	 * @param list<array{type: string, value: mixed, offset: int}> $tokens
	 */
	public function __construct(array $tokens)
	{
		$this->tokens = $tokens;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function parse(): array
	{
		$node = $this->parsePipe();
		$this->expect('eof');

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parsePipe(): array
	{
		$node = $this->parseComma();

		while ($this->match('|')) {
			$node = ['type' => 'pipe', 'left' => $node, 'right' => $this->parseComma()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parsePipeNoComma(): array
	{
		$node = $this->parseAlternative();

		while ($this->match('|')) {
			$node = ['type' => 'pipe', 'left' => $node, 'right' => $this->parseAlternative()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseComma(): array
	{
		$node = $this->parseAlternative();

		while ($this->match(',')) {
			$node = ['type' => 'comma', 'left' => $node, 'right' => $this->parseAlternative()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseAlternative(): array
	{
		$node = $this->parseOr();

		while ($this->match('//')) {
			$node = ['type' => 'alternative', 'left' => $node, 'right' => $this->parseOr()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseOr(): array
	{
		$node = $this->parseAnd();

		while ($this->matchIdentifier('or')) {
			$node = ['type' => 'binary', 'op' => 'or', 'left' => $node, 'right' => $this->parseAnd()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseAnd(): array
	{
		$node = $this->parseComparison();

		while ($this->matchIdentifier('and')) {
			$node = ['type' => 'binary', 'op' => 'and', 'left' => $node, 'right' => $this->parseComparison()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseComparison(): array
	{
		$node = $this->parseAdditive();

		while (in_array($this->current()['type'], ['==', '!=', '<', '<=', '>', '>='], true)) {
			$operator = (string)$this->current()['type'];
			$this->position++;
			$node = ['type' => 'binary', 'op' => $operator, 'left' => $node, 'right' => $this->parseAdditive()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseAdditive(): array
	{
		$node = $this->parseMultiplicative();

		while (in_array($this->current()['type'], ['+', '-'], true)) {
			$operator = (string)$this->current()['type'];
			$this->position++;
			$node = ['type' => 'binary', 'op' => $operator, 'left' => $node, 'right' => $this->parseMultiplicative()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseMultiplicative(): array
	{
		$node = $this->parseUnary();

		while (in_array($this->current()['type'], ['*', '/', '%'], true)) {
			$operator = (string)$this->current()['type'];
			$this->position++;
			$node = ['type' => 'binary', 'op' => $operator, 'left' => $node, 'right' => $this->parseUnary()];
		}

		return $node;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseUnary(): array
	{
		if ($this->match('-')) {
			return ['type' => 'unary', 'op' => '-', 'expr' => $this->parseUnary()];
		}

		if ($this->matchIdentifier('not')) {
			if (in_array($this->current()['type'], ['eof', ')', ']', '}', ',', '|'], true)) {
				return ['type' => 'call', 'name' => 'not', 'argument' => null];
			}

			return ['type' => 'unary', 'op' => 'not', 'expr' => $this->parseUnary()];
		}

		return $this->parsePostfix($this->parsePrimary());
	}

	/**
	 * @param array<string, mixed> $node
	 * @return array<string, mixed>
	 */
	private function parsePostfix(array $node): array
	{
		while (true) {
			if ($this->match('?')) {
				$node = ['type' => 'optional', 'expr' => $node];
				continue;
			}

			if ($this->match('.')) {
				$name = $this->expect('identifier')['value'];
				$node = ['type' => 'access', 'base' => $node, 'kind' => 'field', 'value' => (string)$name];
				continue;
			}

			if ($this->match('[')) {
				$node = $this->parseBracketAccess($node);
				continue;
			}

			break;
		}

		return $node;
	}

	/**
	 * @param array<string, mixed> $node
	 * @return array<string, mixed>
	 */
	private function parseBracketAccess(array $node): array
	{
		if ($this->match(']')) {
			return ['type' => 'access', 'base' => $node, 'kind' => 'iterate', 'value' => null];
		}

		if ($this->current()['type'] === ':') {
			$this->position++;
			$to = null;

			if (!$this->match(']')) {
				$to = $this->parsePipe();
				$this->expect(']');
			}

			return ['type' => 'access', 'base' => $node, 'kind' => 'slice', 'from' => null, 'to' => $to];
		}

		$from = $this->parsePipe();

		if ($this->current()['type'] === ':') {
			$this->position++;
			$to = null;

			if (!$this->match(']')) {
				$to = $this->parsePipe();
				$this->expect(']');
			}

			return ['type' => 'access', 'base' => $node, 'kind' => 'slice', 'from' => $from, 'to' => $to];
		}

		$this->expect(']');

		return ['type' => 'access', 'base' => $node, 'kind' => 'index', 'value' => $from];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parsePrimary(): array
	{
		$token = $this->current();

		if ($token['type'] === '.') {
			$this->position++;
			$node = ['type' => 'identity'];

			if ($this->current()['type'] === 'identifier') {
				$name = (string)$this->expect('identifier')['value'];
				$node = ['type' => 'access', 'base' => $node, 'kind' => 'field', 'value' => $name];
			} elseif ($this->match('[')) {
				$node = $this->parseBracketAccess($node);
			}

			return $node;
		}

		if ($token['type'] === 'string' || $token['type'] === 'number') {
			$this->position++;

			return ['type' => 'literal', 'value' => $token['value']];
		}

		if ($token['type'] === '(') {
			$this->position++;
			$node = $this->parsePipe();
			$this->expect(')');

			return $node;
		}

		if ($token['type'] === '[') {
			$this->position++;

			if ($this->match(']')) {
				return ['type' => 'array', 'expr' => null];
			}

			$node = $this->parsePipe();
			$this->expect(']');

			return ['type' => 'array', 'expr' => $node];
		}

		if ($token['type'] === '{') {
			return $this->parseObject();
		}

		if ($token['type'] === 'identifier') {
			$this->position++;
			$name = (string)$token['value'];

			if ($name === 'true' || $name === 'false' || $name === 'null') {
				return ['type' => 'literal', 'value' => match ($name) {
					'true' => true,
					'false' => false,
					default => null,
				}];
			}

			if ($name === 'if') {
				return $this->parseIf();
			}

			if ($this->match('(')) {
				$argument = null;

				if ($this->current()['type'] !== ')') {
					$argument = $this->parsePipe();
				}

				$this->expect(')');

				return ['type' => 'call', 'name' => $name, 'argument' => $argument];
			}

			return ['type' => 'call', 'name' => $name, 'argument' => null];
		}

		throw new CommandException('Unexpected token `' . $token['type'] . '` at offset ' . $token['offset']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseObject(): array
	{
		$this->expect('{');
		$entries = [];

		if ($this->match('}')) {
			return ['type' => 'object', 'entries' => $entries];
		}

		do {
			$token = $this->current();

			if ($token['type'] === 'string' || $token['type'] === 'identifier') {
				$this->position++;
				$key = (string)$token['value'];
			} else {
				throw new CommandException('Object key expected at offset ' . $token['offset']);
			}

			if ($this->match(':')) {
				$value = $this->parsePipeNoComma();
			} else {
				$value = [
					'type' => 'access',
					'base' => ['type' => 'identity'],
					'kind' => 'field',
					'value' => $key,
				];
			}

			$entries[] = ['key' => $key, 'value' => $value];
		} while ($this->match(','));

		$this->expect('}');

		return ['type' => 'object', 'entries' => $entries];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseIf(): array
	{
		$branches = [];
		$condition = $this->parsePipe();
		$this->expectIdentifier('then');
		$branches[] = ['condition' => $condition, 'value' => $this->parsePipe()];

		while ($this->matchIdentifier('elif')) {
			$condition = $this->parsePipe();
			$this->expectIdentifier('then');
			$branches[] = ['condition' => $condition, 'value' => $this->parsePipe()];
		}

		$this->expectIdentifier('else');
		$else = $this->parsePipe();
		$this->expectIdentifier('end');

		return ['type' => 'if', 'branches' => $branches, 'else' => $else];
	}

	/**
	 * @return array{type: string, value: mixed, offset: int}
	 */
	private function current(): array
	{
		return $this->tokens[$this->position] ?? [
			'type' => 'eof',
			'value' => null,
			'offset' => 0,
		];
	}

	private function match(string $type): bool
	{
		if ($this->current()['type'] !== $type) {
			return false;
		}

		$this->position++;

		return true;
	}

	private function matchIdentifier(string $value): bool
	{
		$token = $this->current();

		if ($token['type'] !== 'identifier' || $token['value'] !== $value) {
			return false;
		}

		$this->position++;

		return true;
	}

	/**
	 * @return array{type: string, value: mixed, offset: int}
	 */
	private function expect(string $type): array
	{
		$token = $this->current();

		if ($token['type'] !== $type) {
			throw new CommandException(
				'Expected `' . $type . '`, got `' . $token['type'] . '` at offset ' . $token['offset']
			);
		}

		$this->position++;

		return $token;
	}

	private function expectIdentifier(string $value): void
	{
		if (!$this->matchIdentifier($value)) {
			throw new CommandException('Expected `' . $value . '`');
		}
	}
}

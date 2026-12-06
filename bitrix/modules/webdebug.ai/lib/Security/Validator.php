<?php

declare(strict_types=1);

namespace WD\AI\Security;

/**
 * Validates command arguments against a JSON Schema subset.
 *
 * Supported keywords: `type`, `required`, `properties`, `additionalProperties`,
 * `items`, `enum`, `minimum`, `maximum`.
 */
final class Validator
{
	private function __construct()
	{
	}

	/**
	 * Validate data against a schema.
	 *
	 * @param array<mixed> $data
	 * @param array<string, mixed> $schema
	 * @return list<string> Error messages, empty when data is valid
	 */
	public static function validate(array $data, array $schema): array
	{
		return self::validateValue($data, $schema, '');
	}

	/**
	 * @param array<string, mixed> $schema
	 * @return list<string>
	 */
	private static function validateValue(mixed $value, array $schema, string $path): array
	{
		$type = is_string($schema['type'] ?? null) ? $schema['type'] : '';

		if ($type !== '' && !self::matchesType($value, $type)) {
			return [self::label($path) . ": expected {$type}"];
		}

		$errors = [];

		if (is_array($value)) {
			$errors = array_merge($errors, self::validateArray($value, $schema, $path));
		}

		if (is_string($value)) {
			$errors = array_merge($errors, self::validateString($value, $schema, $path));
		}

		if (is_int($value) || is_float($value)) {
			$errors = array_merge($errors, self::validateRange($value, $schema, $path));
		}

		if (is_array($schema['enum'] ?? null) && !in_array($value, $schema['enum'], true)) {
			$errors[] = self::label($path) . ': value is not in the allowed list';
		}

		return $errors;
	}

	/**
	 * @param array<mixed> $value
	 * @param array<string, mixed> $schema
	 * @return list<string>
	 */
	private static function validateArray(array $value, array $schema, string $path): array
	{
		$errors = [];
		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
		$items = is_array($schema['items'] ?? null) ? $schema['items'] : [];
		$isList = array_is_list($value);
		$count = count($value);

		if (is_int($schema['minItems'] ?? null) && $count < $schema['minItems']) {
			$errors[] = self::label($path) . ": must contain at least {$schema['minItems']} items";
		}

		if (is_int($schema['maxItems'] ?? null) && $count > $schema['maxItems']) {
			$errors[] = self::label($path) . ": must contain at most {$schema['maxItems']} items";
		}

		foreach ((array)($schema['required'] ?? []) as $name) {
			if (is_string($name) && !array_key_exists($name, $value)) {
				$errors[] = self::label(self::join($path, $name)) . ': required parameter is missing';
			}
		}

		foreach ($value as $name => $item) {
			if ($isList) {
				if ($items !== []) {
					$errors = array_merge(
						$errors,
						self::validateValue($item, $items, self::join($path, (string)$name))
					);
				}

				continue;
			}

			if (is_string($name) && is_array($properties[$name] ?? null)) {
				$errors = array_merge(
					$errors,
					self::validateValue($item, $properties[$name], self::join($path, $name))
				);

				continue;
			}

			if (($schema['additionalProperties'] ?? true) === false) {
				$errors[] = self::label(self::join($path, (string)$name)) . ': unknown parameter';
			}
		}

		return $errors;
	}

	/**
	 * @param array<string, mixed> $schema
	 * @return list<string>
	 */
	private static function validateString(string $value, array $schema, string $path): array
	{
		$errors = [];
		$length = mb_strlen($value);

		if (is_int($schema['minLength'] ?? null) && $length < $schema['minLength']) {
			$errors[] = self::label($path) . ": must be at least {$schema['minLength']} characters";
		}

		if (is_int($schema['maxLength'] ?? null) && $length > $schema['maxLength']) {
			$errors[] = self::label($path) . ": must be at most {$schema['maxLength']} characters";
		}

		if (is_string($schema['pattern'] ?? null)) {
			set_error_handler(static fn(): bool => true);

			try {
				$matches = preg_match($schema['pattern'], $value);
			} finally {
				restore_error_handler();
			}

			if ($matches !== 1) {
				$errors[] = self::label($path) . ': value does not match the required pattern';
			}
		}

		return $errors;
	}

	/**
	 * @param array<string, mixed> $schema
	 * @return list<string>
	 */
	private static function validateRange(int|float $value, array $schema, string $path): array
	{
		$errors = [];

		if (is_int($schema['minimum'] ?? null) && $value < $schema['minimum']) {
			$errors[] = self::label($path) . ": must be greater than or equal to {$schema['minimum']}";
		}

		if (is_int($schema['maximum'] ?? null) && $value > $schema['maximum']) {
			$errors[] = self::label($path) . ": must be less than or equal to {$schema['maximum']}";
		}

		return $errors;
	}

	private static function matchesType(mixed $value, string $type): bool
	{
		return match ($type) {
			'array' => is_array($value),
			'boolean' => is_bool($value),
			'integer' => is_int($value),
			'number' => is_int($value) || is_float($value),
			'object' => is_array($value) && ($value === [] || !array_is_list($value)),
			'string' => is_string($value),
			default => true,
		};
	}

	private static function join(string $path, string $name): string
	{
		return $path === '' ? $name : "{$path}.{$name}";
	}

	private static function label(string $path): string
	{
		return $path === '' ? 'value' : $path;
	}
}

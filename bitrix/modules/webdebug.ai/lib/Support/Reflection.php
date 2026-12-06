<?php

declare(strict_types=1);

namespace WD\AI\Support;

use ReflectionClass;

class Reflection
{
	/**
	 * Get filename where class is defined
	 * @return string|null
	 */
	public static function getClassFilename(string|object $class): ?string
	{
		if (is_string($class) && !class_exists($class)) {
			return null;
		}

		static $cache = [];
		$result = &$cache[is_object($class) ? get_class($class) : $class];

		if (!$result) {
			$result = (new ReflectionClass($class))->getFileName();
		}

		return $result;
	}

	/**
	 * Get inherited classes (just classname with namespace) using reflections
	 * @return string[]
	 */
	public static function getChildrenClasses(string $parent, bool $usable = true): array
	{
		$callback = function ($class) use ($parent, $usable) {
			if (!is_subclass_of($class, $parent)) {
				return false;
			}

			if ($usable) {
				$reflectionClass = new ReflectionClass($class);

				if ($reflectionClass->isAbstract() || $reflectionClass->isInterface()) {
					return false;
				}
			}

			return true;
		};

		return array_values(array_filter(get_declared_classes(), $callback));
	}
}

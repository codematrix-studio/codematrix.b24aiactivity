<?php

declare(strict_types=1);

namespace WD\AI\Api\Routing;

/**
 * Information about the matched route.
 */
final class TargetRoute
{
	/**
	 * @param array<string, mixed> $macros
	 */
	public function __construct(
		public readonly Router $router,
		public readonly Route $route,
		public readonly array $macros,
		public readonly string $class,
		public readonly string $method,
	) {
	}
}

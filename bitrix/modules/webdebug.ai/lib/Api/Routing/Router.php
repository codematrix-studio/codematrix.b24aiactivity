<?php

declare(strict_types=1);

namespace WD\AI\Api\Routing;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Http\ServerRequest;
use WD\AI\Api\Kernel;
use WD\AI\Bitrix\User;
use WD\AI\Support\File;
use WD\AI\Support\Reflection;

/**
 * Finds and executes API routes declared in the module `/api` directory.
 */
final class Router
{
	public readonly ServerRequest $request;

	/** @var string[] */
	private static array $routeFiles = [];

	/** @var list<class-string<RouteGroup>>|null */
	private static ?array $routeClasses = null;

	private ?TargetRoute $targetRoute = null;

	public function __construct(
		public readonly Kernel $kernel,
	) {
		$this->request = $kernel->request;
	}

	/**
	 * Find and execute the route matching the current request.
	 * @return Response
	 */
	public function dispatch(): Response
	{
		$target = $this->findTargetRoute();

		if ($target === null) {
			return $this->respond404('Route not found for current method/request');
		}

		return $this->executeTargetRoute($target);
	}

	/**
	 * Find the route matching the current URL and method.
	 * @return TargetRoute|null
	 */
	private function findTargetRoute(): ?TargetRoute
	{
		$url = $this->request->getRealApiUrl();
		$method = $this->request->getMethod();

		foreach ($this->getRouteGroups() as $class => $routes) {
			foreach ($routes as $targetMethod => $route) {
				if ($route->method !== $method) {
					continue;
				}

				$macros = UrlMacro::match($route->url, $url);
				if ($macros === null) {
					continue;
				}

				return new TargetRoute($this, $route, $macros, $class, $targetMethod);
			}
		}

		return null;
	}

	/**
	 * Execute the matched route.
	 * @return Response
	 */
	private function executeTargetRoute(TargetRoute $target): Response
	{
		$this->targetRoute = $target;

		if (!class_exists($target->class)) {
			return $this->respond500("Route class is not found for `{$target->route->url}`");
		}

		if (!is_a($target->class, RouteGroup::class, true)) {
			return $this->respond500("Route class does not inherit RouteGroup for `{$target->route->url}`");
		}

		return $target->class::executeRoute($target);
	}

	/**
	 * Get route groups with their routes.
	 *
	 * @return array<class-string<RouteGroup>, array<string, Route>>
	 */
	private function getRouteGroups(): array
	{
		$groups = [];

		foreach ($this->getRouteClasses() as $class) {
			$routes = $this->getClassRoutes($class);
			if ($routes === []) {
				continue;
			}

			$groups[$class] = $routes;
		}

		return $groups;
	}

	/**
	 * Load route files and return route group classes declared in them.
	 *
	 * @return list<class-string<RouteGroup>>
	 */
	private function getRouteClasses(): array
	{
		if (self::$routeClasses !== null) {
			return self::$routeClasses;
		}

		self::$routeFiles = File::findFiles($this->getRouteDir(), 'php', recursive: false);

		foreach (self::$routeFiles as $file) {
			require_once $file;
		}

		$classes = array_filter(
			Reflection::getChildrenClasses(RouteGroup::class),
			function (string $class): bool {
				$filename = Reflection::getClassFilename($class);

				return $filename !== null && in_array($filename, self::$routeFiles, true);
			}
		);

		/** @var list<class-string<RouteGroup>> $classes */
		$classes = array_values($classes);

		self::$routeClasses = $classes;

		return self::$routeClasses;
	}

	/**
	 * Read route attributes from the route group methods.
	 *
	 * @param class-string<RouteGroup> $class
	 * @return array<string, Route>
	 */
	private function getClassRoutes(string $class): array
	{
		$reflection = new ReflectionClass($class);
		$routes = [];

		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->isStatic() || $method->isAbstract()) {
				continue;
			}

			$attributes = $method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF);
			if ($attributes === []) {
				continue;
			}

			/** @var Route $route */
			$route = $attributes[0]->newInstance();

			$routes[$method->getName()] = $route;
		}

		return $routes;
	}

	/**
	 * Get the directory containing route files.
	 * @return string
	 */
	private function getRouteDir(): string
	{
		return dirname(__DIR__, 3) . '/api';
	}

	/**
	 * Get default response headers.
	 * @return array<string, string>
	 */
	public function getDefaultHeaders(): array
	{
		return [
			'Content-Type' => 'application/json; charset=UTF-8',
			'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
			'Surrogate-Control' => 'no-store',
		];
	}

	/**
	 * Build a JSON response.
	 *
	 * @param array<mixed> $json
	 * @return Response
	 */
	public function respond(int $status, array $json): Response
	{
		if ($this->targetRoute !== null) {
			$json['route'] = [
				'url' => $this->targetRoute->route->url,
				'method' => $this->targetRoute->route->method,
				'target' => $this->targetRoute->class . '::' . $this->targetRoute->method . '()',
			];
		}

		return Response::create($status, $this->getDefaultHeaders())->withJson($json);
	}

	/**
	 * Build a success response.
	 *
	 * @param array<mixed>|string $data
	 * @return Response
	 */
	public function respond200(
		array|string $data = [],
		?string $code = null,
		?string $message = null,
		?string $details = null,
	): Response {
		$data = is_string($data) ? [$data] : $data;

		return $this->respond(200, [
			'success' => true,
			'data' => $data,
			'code' => $code,
			'message' => $message,
			'details' => $details,
		]);
	}

	/**
	 * Build an error response.
	 * @return Response
	 */
	public function respondError(
		int $status,
		?string $code = null,
		?string $message = null,
		?string $details = null,
	): Response {
		return $this->respond($status, [
			'success' => false,
			'data' => null,
			'code' => $code,
			'message' => $message,
			'details' => $details,
		]);
	}

	/**
	 * Write an internal error message to the Bitrix event log.
	 * @return void
	 */
	private function logError(string $message): void
	{
		if (function_exists('AddMessage2Log')) {
			AddMessage2Log($message, 'webdebug.ai.api');
		}
	}

	/**
	 * 400 response.
	 * @return Response
	 */
	public function respond400(?string $message = null, ?string $details = null): Response
	{
		return $this->respondError(400, 'BAD_REQUEST', $message ?? 'Bad Request', $details);
	}

	/**
	 * 401 response.
	 * @return Response
	 */
	public function respond401(?string $message = null, ?string $details = null): Response
	{
		return $this->respondError(401, 'NOT_AUTHORIZED', $message ?? 'Not Authorized', $details);
	}

	/**
	 * 403 response.
	 * @return Response
	 */
	public function respond403(?string $message = null, ?string $details = null): Response
	{
		return $this->respondError(403, 'FORBIDDEN', $message ?? 'Forbidden', $details);
	}

	/**
	 * 404 response.
	 * @return Response
	 */
	public function respond404(?string $message = null, ?string $details = null): Response
	{
		return $this->respondError(404, 'NOT_FOUND', $message ?? 'Not Found', $details);
	}

	/**
	 * 500 response.
	 * @return Response
	 */
	public function respond500(?string $message = null, ?string $details = null): Response
	{
		if ($details !== null && $details !== '') {
			$this->logError($details);
		}

		return $this->respondError(
			500,
			'INTERNAL_SERVER_ERROR',
			$message ?? 'Internal Server Error',
			User::isAdmin() ? $details : null
		);
	}
}

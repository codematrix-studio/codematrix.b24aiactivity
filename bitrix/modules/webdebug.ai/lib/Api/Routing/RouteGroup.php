<?php

declare(strict_types=1);

namespace WD\AI\Api\Routing;

use Throwable;

use WD\AI\Api\Http\Response;
use WD\AI\Container;
use WD\AI\Bitrix\User;

/**
 * Base class for route groups.
 *
 * Route classes are plain files in `/api`; each public method with the
 * `#[Route]` attribute handles one URL.
 */
abstract class RouteGroup
{
	/** @var array<string, mixed> */
	protected readonly array $get;

	/** @var array<string, mixed> */
	protected readonly array $post;

	/** @var mixed */
	protected readonly mixed $data;

	/** @var array<string, mixed> */
	protected readonly array $files;

	/** @var array<string, string> */
	protected readonly array $cookies;

	/** @var array<string, string> */
	protected readonly array $headers;

	protected readonly Container $container;

	/**
	 * @param array<string, mixed> $macros
	 */
	final private function __construct(
		protected readonly string $method,
		protected readonly Router $router,
		protected readonly array $macros,
	) {
		$this->container = $this->router->kernel->container;
		$this->get = $this->router->request->getQueryArray();
		$this->post = $this->router->request->getPostArray();
		$this->data = $this->router->request->getInputData();
		$this->files = $this->router->request->getFiles();
		$this->cookies = $this->router->request->getCookies();
		$this->headers = $this->router->request->getRequestHeaders();
	}

	/**
	 * Execute the target route method.
	 * @return Response
	 */
	public static function executeRoute(TargetRoute $target): Response
	{
		$group = new static($target->method, $target->router, $target->macros);

		try {
			$response = $group->{$group->method}();
		} catch (Throwable $error) {
			$details = User::isAdmin()
				? "{$error->getMessage()} in {$error->getFile()}:{$error->getLine()}"
				: 'Internal error.';

			return $target->router->respond500('Failed executing route method', $details);
		}

		if (!$response instanceof Response) {
			return $target->router->respond500('Invalid response type from route');
		}

		return $response;
	}
}

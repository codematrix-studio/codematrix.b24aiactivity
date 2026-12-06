<?php

declare(strict_types=1);

namespace WD\AI\Api;

use RuntimeException;

use CMain as BxApp;
use CUser as BxUser;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Http\ServerRequest;
use WD\AI\Api\Routing\Router;
use WD\AI\Container;
use WD\AI\Bitrix\Access;
use WD\AI\Bitrix\User;
use WD\AI\Support\Json;
use WD\AI\Bitrix\Page;

/**
 * API entry point.
 *
 * Registered on `main:OnPageStart`; handles only URLs under the configured API
 * base URL and lets all other requests run as usual.
 */
final class Kernel
{
	public static function handleRequest(): void
	{
		/** @var BxApp $APPLICATION */
		global $APPLICATION;

		$config = Config::load();
		if (!$config->checkUrl($APPLICATION->GetCurPage(true))) {
			return;
		}

		$request = ServerRequest::fromGlobals()->setApiBaseUrl($config->baseUrl);

		(new self($request, $APPLICATION, $config, new Container()))->handle();
	}

	public function __construct(
		public readonly ServerRequest $request,
		public readonly BxApp $application,
		public readonly Config $config,
		public readonly Container $container,
	) {
	}

	/**
	 * Handle the current API request.
	 * @return void
	 */
	public function handle(): void
	{
		Page::obEnd();

		if (!$this->checkAccess()) {
			$this->responseWithError(401, 'Access denied to module');
		}

		if (!$this->isSafeMethod() && !check_bitrix_sessid()) {
			$this->responseWithError(
				403,
				'Invalid bitrix session identifier',
				code: 'INVALID_CSRF',
				headers: ['X-Bitrix-Csrf-Token' => (string)bitrix_sessid()],
			);
		}

		/*
		 * The API serves the admin interface. Bitrix applies admin permission
		 * semantics only inside /bitrix/admin, where inactive iblocks are not
		 * hidden from users without full access.
		 */
		if (!defined('ADMIN_SECTION')) {
			define('ADMIN_SECTION', true);
		}

		$router = new Router($this);

		$this->respond($router->dispatch());
	}

	/**
	 * Check whether the request method is safe and does not require CSRF.
	 * @return bool
	 */
	private function isSafeMethod(): bool
	{
		return in_array($this->request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true);
	}

	/**
	 * Check the current user has access to the module.
	 * @return bool
	 */
	private function checkAccess(): bool
	{
		global $USER;

		if (!($USER instanceof BxUser)) {
			$USER = new BxUser();
			$USER->LoginByCookies();
		}

		return Access::canRead(WD_AI, $this->application);
	}

	/**
	 * Send an error response and stop execution.
	 *
	 * @param array<string, string> $headers
	 * @return never
	 */
	private function responseWithError(
		int $status,
		string $message,
		?string $details = null,
		?string $code = null,
		array $headers = [],
	): never {
		if (getenv('WD_AI_CLI_TOOL') !== false) {
			throw new RuntimeException($message);
		}

		$response = Response::create($status, [
			...$headers,
			'Content-Type' => 'application/json',
		])->withJson([
			'success' => false,
			'code' => $code ?? $this->getErrorCode($status),
			'message' => $message,
			'details' => $details,
			'data' => null,
		]);

		$this->respond($response);
	}

	/**
	 * Send a response and stop execution.
	 * @return never
	 */
	private function respond(Response $response): never
	{
		if (headers_sent($file, $line)) {
			if (function_exists('AddMessage2Log')) {
				AddMessage2Log("API headers already sent in {$file}:{$line}", WD_AI);
			}

			echo Json::encode([
				'success' => false,
				'data' => null,
				'code' => 'HTTP_HEADERS_ALREADY_SENT',
				'message' => 'Http headers cannot be set',
				'details' => User::isAdmin()
					? "Http headers already sent in {$file}:{$line}"
					: null,
			]);
			exit(1);
		}

		http_response_code($response->getStatusCode());

		foreach ($response->getHeaders() as $name => $values) {
			foreach ($values as $value) {
				header("{$name}: {$value}");
			}
		}

		echo (string)$response->getBody();

		exit();
	}

	/**
	 * Get a stable error code by HTTP status.
	 * @return string|null
	 */
	private function getErrorCode(int $status): ?string
	{
		return match ($status) {
			400 => 'BAD_REQUEST',
			401 => 'ACCESS_DENIED',
			403 => 'FORBIDDEN',
			default => null,
		};
	}
}

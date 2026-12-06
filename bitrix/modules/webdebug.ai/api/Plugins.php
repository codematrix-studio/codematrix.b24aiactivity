<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;

/**
 * Plugin diagnostics for administrators.
 */
final class Plugins extends RouteGroup
{
	/**
	 * Get loaded plugins and registration errors.
	 * @return Response
	 */
	#[Route('GET', '/plugins', summary: 'Get plugin diagnostics')]
	public function getPlugins(): Response
	{
		if (!User::isAdmin()) {
			return $this->router->respond403('Plugins are available for administrators only');
		}

		return $this->router->respond200([
			'plugins' => $this->container->pluginRegistry()->getDiagnostics(),
		]);
	}
}

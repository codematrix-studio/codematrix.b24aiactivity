<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Data\AppData;
use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;

/**
 * Application data for the frontend.
 */
final class App extends RouteGroup
{
	/**
	 * Get module, user and environment data.
	 * @return Response
	 */
	#[Route('GET', '/app/data', summary: 'Get application data')]
	public function getData(): Response
	{
		$data = new AppData(
			$this->container,
			$this->router->request->getBaseApiUrl()
		);

		return $this->router->respond200($data->build());
	}
}

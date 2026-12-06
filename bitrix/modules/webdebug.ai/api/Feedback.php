<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;
use WD\AI\Feedback\Support;

/**
 * Feedback form sent to Webdebug support.
 */
final class Feedback extends RouteGroup
{
	/**
	 * Send a feedback request with an optional attachment.
	 * @return Response
	 */
	#[Route('POST', '/feedback', summary: 'Send feedback')]
	public function send(): Response
	{
		if ((User::getId() ?? 0) <= 0) {
			return $this->router->respond401('User is not authorized');
		}

		$file = null;

		if (isset($this->files['file']) && is_array($this->files['file'])) {
			$file = $this->files['file'];
		}

		try {
			$result = (new Support())->send($this->post, $file);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Feedback request failed', $error->getMessage());
		}

		return $this->router->respond200(['response' => $result]);
	}
}

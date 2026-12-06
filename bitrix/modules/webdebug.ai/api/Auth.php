<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use CUser as BxUser;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\Access;

/**
 * Authorization state of the current request.
 */
final class Auth extends RouteGroup
{
	/**
	 * Check the current authorization.
	 * @return Response
	 */
	#[Route('GET', '/auth/check', summary: 'Check authorization')]
	public function check(): Response
	{
		/** @var BxUser $USER */
		global $USER;

		$userId = (int)$USER->GetID();

		return $this->router->respond200([
			'authorized' => $userId > 0,
			'user_id' => $userId,
			'right' => Access::getRight(WD_AI),
		]);
	}
}

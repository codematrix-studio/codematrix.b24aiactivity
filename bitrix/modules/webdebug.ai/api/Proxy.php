<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;
use WD\AI\Provider\Proxy as ProviderProxy;

/**
 * Global HTTP proxy settings.
 */
final class Proxy extends RouteGroup
{
	/**
	 * Get the proxy settings.
	 * @return Response
	 */
	#[Route('GET', '/proxy', summary: 'Get proxy settings')]
	public function getProxy(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		return $this->router->respond200([
			'proxy' => (new ProviderProxy())->get(),
		]);
	}

	/**
	 * Save the proxy settings.
	 * @return Response
	 */
	#[Route('PUT', '/proxy', summary: 'Save proxy settings')]
	public function saveProxy(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		if (!is_array($this->data)) {
			return $this->router->respond400('Body must be an object');
		}

		try {
			$proxy = (new ProviderProxy())->save($this->data);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200(['proxy' => $proxy]);
	}

	/**
	 * Check proxy connectivity with the unsaved settings.
	 * @return Response
	 */
	#[Route('POST', '/proxy/check', summary: 'Check proxy settings')]
	public function checkProxy(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		$payload = is_array($this->data) ? $this->data : [];
		$settings = is_array($payload['settings'] ?? null) ? $payload['settings'] : null;

		if ($settings === null) {
			return $this->router->respond400('Body must contain `settings`');
		}

		$integration = is_string($payload['integration'] ?? null)
			? trim($payload['integration'])
			: '';
		$password = $integration === ''
			? null
			: $this->container->providerManager()->getProxyPassword($integration);

		try {
			$result = (new ProviderProxy())->check($settings, $password);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200($result);
	}

	/**
	 * Proxy changes require Bitrix administrator rights.
	 * @return Response|null
	 */
	private function checkWriteAccess(): ?Response
	{
		return User::isAdmin()
			? null
			: $this->router->respond403('Only administrators can manage the proxy');
	}
}

<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Data\ProviderData;
use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\Access;
use WD\AI\Bitrix\User;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Secrets;

/**
 * Configured AI integrations and adapter catalog.
 */
final class Integrations extends RouteGroup
{
	/**
	 * Get integrations without secrets.
	 * @return Response
	 */
	#[Route('GET', '/integrations', summary: 'Get integrations')]
	public function getIntegrations(): Response
	{
		return $this->router->respond200((new ProviderData($this->container))->build());
	}

	/**
	 * Get the balance of an integration.
	 * @return Response
	 */
	#[Route('GET', '/integrations/{id:int}/balance', summary: 'Get integration balance')]
	public function getIntegrationBalance(): Response
	{
		if (!Access::canRead()) {
			return $this->router->respond403('Insufficient permissions to view the integration balance');
		}

		$id = (string)($this->macros['id'] ?? '');

		try {
			$balance = $this->container->providerClient()->balance($id);
		} catch (\Throwable) {
			$balance = null;
		}

		return $this->router->respond200([
			'balance' => $balance,
			'integration' => $id,
		]);
	}

	/**
	 * Create an integration.
	 * @return Response
	 */
	#[Route('POST', '/integrations', summary: 'Create integration')]
	public function createIntegration(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		if (!is_array($this->data)) {
			return $this->router->respond400('Body must be an object');
		}

		try {
			$id = $this->container->providerManager()->createInstance($this->data, User::getId() ?? 0);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to create the integration', $error->getMessage());
		}

		return $this->router->respond200(['id' => $id]);
	}

	/**
	 * Update an integration.
	 * @return Response
	 */
	#[Route('PUT', '/integrations/{id:int}', summary: 'Update integration')]
	public function updateIntegration(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		if (!is_array($this->data)) {
			return $this->router->respond400('Body must be an object');
		}

		$id = (string)($this->macros['id'] ?? '');

		try {
			$this->container->providerManager()->updateInstance($id, $this->data, User::getId() ?? 0);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to update the integration', $error->getMessage());
		}

		return $this->router->respond200(['id' => $id]);
	}

	/**
	 * Delete an integration.
	 * @return Response
	 */
	#[Route('DELETE', '/integrations/{id:int}', summary: 'Delete integration')]
	public function deleteIntegration(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		$id = (string)($this->macros['id'] ?? '');

		try {
			$this->container->providerManager()->deleteInstance($id, User::getId() ?? 0);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200(['id' => $id]);
	}

	/**
	 * Save the integration display order.
	 * @return Response
	 */
	#[Route('PUT', '/integrations/order', summary: 'Reorder integrations')]
	public function reorderIntegrations(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		if (!is_array($this->data)) {
			return $this->router->respond400('Body must be an object');
		}

		$ids = $this->data['ids'] ?? null;

		if (!is_array($ids)) {
			return $this->router->respond400('Body must contain an `ids` array');
		}

		try {
			$this->container->providerManager()->reorderInstances(
				array_values($ids),
				User::getId() ?? 0
			);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to reorder integrations', $error->getMessage());
		}

		return $this->router->respond200(['ids' => array_map('strval', $ids)]);
	}

	/**
	 * Set the default integration.
	 * @return Response
	 */
	#[Route('PUT', '/integrations/{id:int}/default', summary: 'Set default integration')]
	public function setDefaultIntegration(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		$id = (string)($this->macros['id'] ?? '');

		try {
			$this->container->providerManager()->setDefaultInstance($id, User::getId() ?? 0);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200(['default' => $id]);
	}

	/**
	 * Integration changes require write access to the module.
	 * @return Response|null
	 */
	private function checkWriteAccess(): ?Response
	{
		if (User::isAdmin()) {
			return null;
		}

		return $this->router->respond403('Only administrators can manage integrations');
	}

	/**
	 * Check unsaved integration settings.
	 * @return Response
	 */
	#[Route('POST', '/integrations/check', summary: 'Check integration settings')]
	public function checkIntegrationSettings(): Response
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

		$instanceId = is_string($payload['integration'] ?? null) ? $payload['integration'] : '';
		$key = is_string($payload['key'] ?? null) ? trim($payload['key']) : null;

		try {
			$result = $this->container->modelCatalog()->checkSettings($settings, $instanceId, $key);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (ProviderException $error) {
			return $this->router->respond500('Failed to check the integration settings', $error->getMessage());
		}

		return $this->router->respond200($result);
	}

	/**
	 * Check a saved integration connection.
	 * @return Response
	 */
	#[Route('GET', '/integrations/{id:int}/check', summary: 'Check saved integration')]
	public function checkIntegration(): Response
	{
		if (!Access::canRead()) {
			return $this->router->respond403('Insufficient permissions to check the integration');
		}

		$id = (string)($this->macros['id'] ?? '');
		$settings = $this->container->providerManager()->getInstance($id);

		if ($settings === null) {
			return $this->router->respond404('Integration not found');
		}

		try {
			$key = $this->container->providerManager()->getKey($id);
			$result = $this->container->modelCatalog()->checkSettings($settings, $id, $key);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200($result);
	}

	/**
	 * Get the model list of an integration.
	 * @return Response
	 */
	#[Route('GET', '/integrations/{id:int}/models', summary: 'Get integration models')]
	public function getModels(): Response
	{
		$instanceId = (string)($this->macros['id'] ?? '');
		$refresh = (string)($this->get['refresh'] ?? '') === '1';

		try {
			$models = $this->container->modelCatalog()->get($instanceId, $refresh);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (ProviderException $error) {
			return $this->router->respond500('Failed to load the integration models', $error->getMessage());
		}

		return $this->router->respond200([
			'integration' => $instanceId,
			'models' => $models,
		]);
	}

	/**
	 * Get the model list for unsaved integration settings.
	 * @return Response
	 */
	#[Route('POST', '/integrations/models', summary: 'Get models for unsaved integration settings')]
	public function getSettingsModels(): Response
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

		$instanceId = is_string($payload['integration'] ?? null) ? $payload['integration'] : '';
		$key = is_string($payload['key'] ?? null) ? trim($payload['key']) : null;

		try {
			$models = $this->container->modelCatalog()->listSettings($settings, $instanceId, $key);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (ProviderException $error) {
			return $this->router->respond500('Failed to load the integration models', $error->getMessage());
		}

		return $this->router->respond200(['models' => $models]);
	}

	/**
	 * Save the API key of an integration.
	 * @return Response
	 */
	#[Route('PUT', '/integrations/{id:int}/key', summary: 'Save integration API key')]
	public function saveKey(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		$id = (string)($this->macros['id'] ?? '');
		$manager = $this->container->providerManager();
		$settings = $manager->getInstance($id);

		if ($settings === null) {
			return $this->router->respond404('Integration not found');
		}

		$key = is_array($this->data) && is_string($this->data['key'] ?? null)
			? trim($this->data['key'])
			: '';

		if (!Secrets::isValidKey($key)) {
			return $this->router->respond400(
				'The key must be one line without spaces or line breaks'
			);
		}

		try {
			$manager->saveKey($id, $key);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to save the integration key', $error->getMessage());
		}

		return $this->router->respond200([
			'has_key' => $manager->hasSecret($id),
		]);
	}

	/**
	 * Delete the API key of an integration.
	 * @return Response
	 */
	#[Route('DELETE', '/integrations/{id:int}/key', summary: 'Delete integration API key')]
	public function deleteKey(): Response
	{
		$denied = $this->checkWriteAccess();

		if ($denied !== null) {
			return $denied;
		}

		$id = (string)($this->macros['id'] ?? '');
		$manager = $this->container->providerManager();
		$settings = $manager->getInstance($id);

		if ($settings === null) {
			return $this->router->respond404('Integration not found');
		}

		$manager->deleteKey($id);

		return $this->router->respond200([
			'has_key' => $manager->hasSecret($id),
		]);
	}
}

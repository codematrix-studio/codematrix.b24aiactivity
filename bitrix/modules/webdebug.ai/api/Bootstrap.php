<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Data\AppData;
use WD\AI\Api\Data\ProviderData;
use WD\AI\Api\Data\SettingsData;
use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;
use WD\AI\Command\AbstractCommand;
use WD\AI\Conversation\Conversation;
use WD\AI\Provider\Proxy as ProviderProxy;

/**
 * Single request with all data required for the initial UI render.
 */
final class Bootstrap extends RouteGroup
{
	/**
	 * Get application, settings, providers, permissions, conversations and
	 * the last conversation for the current user.
	 * @return Response
	 */
	#[Route('GET', '/bootstrap', summary: 'Get bootstrap data')]
	public function getBootstrap(): Response
	{
		$userId = User::getId() ?? 0;

		if ($userId <= 0) {
			return $this->router->respond401('User is not authorized');
		}

		$lastId = (int)($this->get['last_id'] ?? 0);
		$conversation = $lastId > 0 ? $this->container->store()->get($lastId) : null;

		if ($conversation !== null && $conversation->userId !== $userId) {
			$conversation = null;
		}

		$mode = $conversation?->mode === AbstractCommand::MODE_ACTION
			? AbstractCommand::MODE_ACTION
			: AbstractCommand::MODE_PLAN;
		$isAdmin = User::isAdmin();
		$store = $this->container->store();

		return $this->router->respond200([
			'admin' => $isAdmin
				? [
					'plugins' => $this->container->pluginRegistry()->getDiagnostics(),
					'proxy' => (new ProviderProxy())->get(),
				]
				: null,
			'app' => (new AppData(
				$this->container,
				$this->router->request->getBaseApiUrl()
			))->build(),
			'conversation' => $conversation === null
				? null
				: $this->conversationData($conversation),
			'conversations' => [
				'active' => $this->conversationList($store->getList($userId, 50, false)),
				'archived' => $this->conversationList($store->getList($userId, 50, true)),
			],
			'permissions' => [
				'groups' => $this->container->commandPermissions()->getGroups($userId, $mode),
				'mode' => $mode,
			],
			'providers' => (new ProviderData($this->container))->build(),
			'settings' => (new SettingsData($this->container))->build(),
		]);
	}

	/**
	 * @param list<Conversation> $conversations
	 * @return list<array<string, mixed>>
	 */
	private function conversationList(array $conversations): array
	{
		return array_map(
			static fn(Conversation $conversation): array => $conversation->toArray(),
			$conversations
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function conversationData(Conversation $conversation): array
	{
		$data = $conversation->toArray(true);
		$data['token_usage'] = $this->container->providerLog()->getConversationUsage($conversation->id);
		$data['task'] = $this->container->taskStore()->getActive($conversation->id)?->toArray();

		return $data;
	}
}

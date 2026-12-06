<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Audit\ProviderLogTable;
use WD\AI\Bitrix\User;
use WD\AI\Conversation\MessageTable;
use WD\AI\Support\Json;

/**
 * Raw provider responses linked to stored messages.
 */
final class Messages extends RouteGroup
{
	/**
	 * Get the raw provider response of a message.
	 * @return Response
	 */
	#[Route('GET', '/messages/{id:int}/provider-log', summary: 'Get the raw provider response')]
	public function getProviderLog(): Response
	{
		$messageId = (int)($this->macros['id'] ?? 0);
		$message = MessageTable::query()
			->setSelect(['CONVERSATION_ID', 'CREATED_AT', 'PROVIDER_LOG_ID'])
			->setFilter(['=ID' => $messageId])
			->fetch();

		if (!is_array($message)) {
			return $this->router->respond404('Message not found');
		}

		$conversation = $this->container->store()->get((int)($message['CONVERSATION_ID'] ?? 0));

		if ($conversation === null || $conversation->userId !== (User::getId() ?? 0)) {
			return $this->router->respond403('Message belongs to another user');
		}

		$logId = (int)($message['PROVIDER_LOG_ID'] ?? 0);

		if ($logId <= 0) {
			$legacy = ProviderLogTable::query()
				->setSelect(['ID'])
				->setFilter([
					'=CONVERSATION_ID' => $conversation->id,
					'=CREATED_AT' => $message['CREATED_AT'] ?? null,
				])
				->setOrder(['ID' => 'DESC'])
				->setLimit(1)
				->fetch();
			$logId = (int)($legacy['ID'] ?? 0);
		}

		if ($logId <= 0) {
			return $this->router->respond200(['response' => null]);
		}

		$row = ProviderLogTable::query()
			->setSelect(['ERROR', 'REQUEST', 'RESPONSE'])
			->setFilter(['=ID' => $logId])
			->fetch();

		return $this->router->respond200([
			'error' => is_array($row) && (string)($row['ERROR'] ?? '') !== ''
				? (string)$row['ERROR']
				: null,
			'request' => is_array($row)
				? Json::tryDecode((string)($row['REQUEST'] ?? ''))
				: null,
			'response' => is_array($row)
				? Json::tryDecode((string)($row['RESPONSE'] ?? ''))
				: null,
		]);
	}
}

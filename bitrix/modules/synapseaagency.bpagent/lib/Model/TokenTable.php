<?php

namespace Synapsea\BpAgent\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\Type\DateTime;
use Synapsea\BpAgent\Auth;
use Synapsea\BpAgent\Input;

/**
 * Ключи доступа.
 *
 * Сам ключ не хранится — только SHA-256 от него. Выдаётся он один раз при
 * создании, и если администратор его потерял, ключ надо перевыпускать.
 * Это неудобно ровно настолько, насколько нужно: таблица с действующими
 * ключами к правке боевых бизнес-процессов не должна быть читаемой.
 */
class TokenTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_bpagent_token';
	}

	public static function getMap(): array
	{
		return [
			new Fields\IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			new Fields\StringField('TITLE', ['required' => true]),
			new Fields\StringField('TOKEN_HASH', ['required' => true]),
			new Fields\TextField('SCOPES'),
			new Fields\TextField('DOCUMENT_TYPES'),
			new Fields\TextField('TEMPLATE_IDS'),
			new Fields\BooleanField('ACTIVE', ['values' => ['N', 'Y'], 'default' => 'Y']),
			new Fields\DatetimeField('CREATED_AT'),
			new Fields\IntegerField('CREATED_BY'),
			new Fields\DatetimeField('LAST_USED_AT'),
		];
	}

	/**
	 * Найти ключ по предъявленному значению.
	 * Сравнение идёт по хэшу, поиск — по индексу, так что перебором
	 * это не ускорить.
	 */
	public static function findByToken(string $token): ?array
	{
		if ($token === '')
		{
			return null;
		}

		$row = static::getRow([
			'filter' => [
				'=TOKEN_HASH' => hash('sha256', $token),
				'=ACTIVE' => 'Y',
			],
		]);

		if (!$row)
		{
			return null;
		}

		$row['SCOPES'] = $row['SCOPES'] ? explode(',', $row['SCOPES']) : [];
		try
		{
			$row['DOCUMENT_TYPES'] = static::decodeList($row['DOCUMENT_TYPES']);
			$row['TEMPLATE_IDS'] = static::decodeList($row['TEMPLATE_IDS']);
			if ($row['TEMPLATE_IDS'] !== null)
			{
				$row['TEMPLATE_IDS'] = array_map(static fn($id) => Input::positiveId($id, 'template_ids'), $row['TEMPLATE_IDS']);
			}
			foreach ($row['DOCUMENT_TYPES'] ?? [] as $type)
			{
				if (!is_string($type) || trim($type) === '')
				{
					return null;
				}
			}
		}
		catch (\InvalidArgumentException $e)
		{
			// Повреждённое ограничение не должно становиться полным доступом.
			return null;
		}

		return $row;
	}

	/**
	 * Создать ключ. Возвращает открытое значение — единственный раз,
	 * когда оно вообще существует за пределами клиента.
	 */
	public static function issue(string $title, array $scopes, array $documentTypes = [], array $templateIds = [], ?int $userId = null): array
	{
		if (trim($title) === '' || !$scopes || !array_is_list($scopes))
		{
			throw new \InvalidArgumentException('нужны название и список прав ключа');
		}
		foreach ($scopes as $scope)
		{
			if (!in_array($scope, Auth::ALL_SCOPES, true))
			{
				throw new \InvalidArgumentException('неизвестное право ключа');
			}
		}
		if (!array_is_list($templateIds) || !array_is_list($documentTypes))
		{
			throw new \InvalidArgumentException('ограничения ключа должны быть списками');
		}
		$templateIds = array_map(static fn($id) => Input::positiveId($id, 'template_ids'), $templateIds);
		foreach ($documentTypes as $type)
		{
			if (!is_string($type) || trim($type) === '')
			{
				throw new \InvalidArgumentException('тип документа должен быть непустой строкой');
			}
		}
		$token = bin2hex(random_bytes(32));

		$result = static::add([
			'TITLE' => $title,
			'TOKEN_HASH' => hash('sha256', $token),
			'SCOPES' => implode(',', $scopes),
			'DOCUMENT_TYPES' => $documentTypes ? json_encode($documentTypes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
			'TEMPLATE_IDS' => $templateIds ? json_encode($templateIds, JSON_THROW_ON_ERROR) : null,
			'ACTIVE' => 'Y',
			'CREATED_AT' => new DateTime(),
			'CREATED_BY' => $userId,
		]);

		if (!$result->isSuccess() || (int)$result->getId() <= 0)
		{
			throw new \RuntimeException('ключ не сохранён');
		}
		return ['id' => $result->getId(), 'token' => $token];
	}

	public static function revoke(int $id): void
	{
		$id = Input::positiveId($id);
		$result = static::update($id, ['ACTIVE' => 'N']);
		if (!$result->isSuccess())
		{
			throw new \RuntimeException('ключ не отозван');
		}
	}

	public static function touch(int $id): void
	{
		static::update($id, ['LAST_USED_AT' => new DateTime()]);
	}

	private static function decodeList(?string $raw): ?array
	{
		if ($raw === null || $raw === '')
		{
			return null;
		}

		$value = json_decode($raw);
		if (!is_array($value) || !array_is_list($value))
		{
			throw new \InvalidArgumentException('повреждено ограничение ключа');
		}
		return $value ?: null;
	}
}

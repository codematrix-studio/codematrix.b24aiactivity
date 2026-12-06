<?php

namespace Synapsea\BpAgent\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\Type\DateTime;

/**
 * Снимки шаблонов перед записью.
 *
 * Колонки текстовые и хранят base64, все четыре. Причина в переносимости:
 * бинарные типы у MySQL и PostgreSQL ведут себя по-разному — blob приходит
 * строкой, bytea потоком или hex-строкой, — и снимок, записанный на одной
 * СУБД, читался бы на другой как мусор. base64 даёт одинаковый результат
 * везде ценой трети объёма.
 *
 * Тип колонки — longtext и text соответственно, а не наследование потолка
 * b_bp_workflow_template: там у VARIABLES и PARAMETERS тип blob на 65 535
 * байт, и снимок обязан вмещать всё, что влезло в оригинал, иначе откат
 * восстановит обрезанные данные.
 */
class VersionTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_bpagent_version';
	}

	public static function getMap(): array
	{
		return [
			new Fields\IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			new Fields\IntegerField('TEMPLATE_ID', ['required' => true]),
			new Fields\DatetimeField('CREATED_AT'),
			new Fields\IntegerField('TOKEN_ID'),
			new Fields\TextField('COMMENT'),
			new Fields\StringField('HASH'),
			new Fields\StringField('TPL_NAME'),
			new Fields\StringField('DOCUMENT_TYPE'),
			new Fields\IntegerField('AUTO_EXECUTE'),
			new Fields\TextField('TEMPLATE'),
			new Fields\TextField('VARIABLES'),
			new Fields\TextField('PARAMETERS'),
			new Fields\TextField('CONSTANTS'),
		];
	}

	/** Байты колонки -> то, что кладётся в снимок. */
	public static function pack($raw): ?string
	{
		$raw = \Synapsea\BpAgent\Db::binary($raw);

		return $raw === null ? null : base64_encode($raw);
	}

	/** Обратное преобразование: снимок -> байты колонки. */
	public static function unpack($stored): ?string
	{
		$stored = \Synapsea\BpAgent\Db::binary($stored);

		if ($stored === null || $stored === '')
		{
			return null;
		}

		// Снимки версии 0.1.x лежали сырыми байтами. Сжатая колонка почти
		// наверняка содержит байты вне алфавита base64, но полагаться на
		// «почти» нельзя: сначала проверяем форму строки, и только потом
		// декодируем.
		if (!preg_match('~^[A-Za-z0-9+/]+={0,2}$~', $stored))
		{
			return $stored;
		}

		$decoded = base64_decode($stored, true);

		return $decoded === false ? $stored : $decoded;
	}

	/**
	 * Сложить текущее состояние шаблона до записи.
	 * Колонки кладутся как есть, сжатыми: снимок должен быть побитовой
	 * копией, а не результатом нашего разбора и сборки.
	 */
	public static function snapshot(array $row, ?int $tokenId, ?string $comment, string $hash): int
	{
		$result = static::add([
			'TEMPLATE_ID' => (int)$row['ID'],
			'CREATED_AT' => new DateTime(),
			'TOKEN_ID' => $tokenId,
			'COMMENT' => $comment,
			'HASH' => $hash,
			'TPL_NAME' => $row['NAME'] ?? null,
			'DOCUMENT_TYPE' => is_array($row['DOCUMENT_TYPE'] ?? null)
				? implode('@', $row['DOCUMENT_TYPE'])
				: ($row['DOCUMENT_TYPE'] ?? null),
			'AUTO_EXECUTE' => isset($row['AUTO_EXECUTE']) ? (int)$row['AUTO_EXECUTE'] : null,
			'TEMPLATE' => static::pack($row['TEMPLATE'] ?? null),
			'VARIABLES' => static::pack($row['VARIABLES'] ?? null),
			'PARAMETERS' => static::pack($row['PARAMETERS'] ?? null),
			'CONSTANTS' => static::pack($row['CONSTANTS'] ?? null),
		]);

		return $result->getId();
	}

	public static function listFor(int $templateId, int $limit = 50): array
	{
		return static::getList([
			'select' => ['ID', 'CREATED_AT', 'TOKEN_ID', 'COMMENT', 'HASH', 'TPL_NAME'],
			'filter' => ['=TEMPLATE_ID' => $templateId],
			'order' => ['ID' => 'DESC'],
			'limit' => $limit,
		])->fetchAll();
	}
}

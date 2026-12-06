<?php

namespace Synapsea\BpAgent;

use Bitrix\Main\Application;
use Synapsea\BpAgent\Model\VersionTable;

/**
 * Доступ к шаблонам.
 *
 * Чтение идёт прямым запросом: getList модуля бизнес-процессов колонки
 * TEMPLATE, VARIABLES, PARAMETERS и CONSTANTS не отдаёт целиком, а нам нужны
 * именно они. Запись — только через CBPWorkflowTemplateLoader.
 */
class TemplateRepository
{
	private const COLUMNS = ['TEMPLATE', 'VARIABLES', 'PARAMETERS', 'CONSTANTS'];

	/**
	 * Строка шаблона со сжатыми колонками как они лежат в базе.
	 */
	public static function fetchRaw(int $id): ?array
	{
		return Db::row(
			'SELECT ID, NAME, DESCRIPTION, DOCUMENT_TYPE, AUTO_EXECUTE, ACTIVE, IS_SYSTEM,
			        SYSTEM_CODE, TYPE, MODIFIED, MODULE_ID, ENTITY,
			        ' . Db::templateSelectColumns() . '
			 FROM b_bp_workflow_template WHERE ID = ' . $id
		);
	}

	/**
	 * Разобранные разделы шаблона.
	 */
	public static function decode(array $row): array
	{
		$out = [];
		foreach (self::COLUMNS as $column)
		{
			$out[$column] = Codec::decodeColumn($row[$column] ?? null);
		}

		return $out;
	}

	/**
	 * ETag. Считается по распакованным байтам — сжатый слой
	 * невоспроизводим между сборками zlib, и хэш от него менялся бы
	 * сам по себе. См. references/format.md.
	 */
	public static function hash(array $row): string
	{
		return Codec::hash($row);
	}

	/**
	 * Список шаблонов.
	 *
	 * По умолчанию роботы скрыты. На рабочем портале их тысячи — портал
	 * плодит по заготовке на каждую стадию задачи и сделки, медианный
	 * размер такого шаблона 179 байт, то есть корень без потомков.
	 * Отдавать их наравне с осмысленными значит утопить полезное.
	 */
	public static function listTemplates(array $filter = [], int $limit = 50, int $offset = 0): array
	{
		$connection = Application::getConnection();
		$helper = $connection->getSqlHelper();

		$where = ['1=1'];

		if (!empty($filter['document_type']))
		{
			$where[] = "DOCUMENT_TYPE = '" . $helper->forSql((string)$filter['document_type']) . "'";
		}

		if (!empty($filter['name']))
		{
			$where[] = "NAME LIKE '%" . $helper->forSql((string)$filter['name']) . "%'";
		}

		if (empty($filter['include_robots']))
		{
			// isRobot() в загрузчике сравнивает строго: ровно Automation
			// или ровно Script. Маски вроде 3 — обычные шаблоны.
			$where[] = 'AUTO_EXECUTE NOT IN (8, 32)';
		}

		if (!empty($filter['template_ids']))
		{
			$ids = array_map('intval', $filter['template_ids']);
			$where[] = 'ID IN (' . implode(',', $ids ?: [0]) . ')';
		}

		if (!empty($filter['document_types']))
		{
			$types = array_map(
				static fn($t) => "'" . $helper->forSql((string)$t) . "'",
				$filter['document_types']
			);
			$where[] = 'DOCUMENT_TYPE IN (' . implode(',', $types ?: ["''"]) . ')';
		}

		$whereSql = implode(' AND ', $where);

		$total = (int)(Db::row(
			"SELECT COUNT(1) AS CNT FROM b_bp_workflow_template WHERE {$whereSql}"
		)['CNT'] ?? 0);

		// LIMIT ... OFFSET понимают обе СУБД; TOP и ROWNUM здесь не нужны.
		$rows = Db::rows(
			"SELECT ID, NAME, DOCUMENT_TYPE, AUTO_EXECUTE, ACTIVE, MODIFIED,
			        " . Db::templateSelectColumns() . "
			 FROM b_bp_workflow_template
			 WHERE {$whereSql}
			 ORDER BY MODIFIED DESC
			 LIMIT " . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset)
		);

		return ['rows' => $rows, 'total' => $total];
	}

	/**
	 * Записать шаблон.
	 *
	 * Только через CBPWorkflowTemplateLoader::update(). Прямой UPDATE
	 * оставит портал с устаревшим кэшем шаблона, рассогласованной таблицей
	 * настроек и невычисленной колонкой TYPE: в базе будет новый шаблон,
	 * а исполняться продолжит старый, и найти это будет нечем.
	 *
	 * Четвёртый аргумент update() позволяет отключить валидацию. Мы всегда
	 * передаём true. Он существует для системного импорта и выглядит
	 * удобным ровно до первого испорченного боевого процесса.
	 *
	 * @throws \Exception то, что бросит загрузчик
	 */
	public static function write(int $id, array $sections, array $row): void
	{
		$fields = [];

		if (array_key_exists('TEMPLATE', $sections))
		{
			$fields['TEMPLATE'] = $sections['TEMPLATE'];
		}
		if (array_key_exists('VARIABLES', $sections))
		{
			$fields['VARIABLES'] = $sections['VARIABLES'];
		}
		if (array_key_exists('PARAMETERS', $sections))
		{
			$fields['PARAMETERS'] = $sections['PARAMETERS'];
		}
		if (array_key_exists('CONSTANTS', $sections))
		{
			$fields['CONSTANTS'] = $sections['CONSTANTS'];
		}

		// Загрузчик требует DOCUMENT_TYPE в разобранном виде, иначе
		// parseFields бросит CBPArgumentNullException.
		$fields['DOCUMENT_TYPE'] = [
			$row['MODULE_ID'],
			$row['ENTITY'],
			$row['DOCUMENT_TYPE'],
		];
		$fields['NAME'] = $row['NAME'];

		\CBPWorkflowTemplateLoader::update($id, $fields, false, true);
	}

	/**
	 * Строка типа документа в тройку, которую ждёт загрузчик.
	 *
	 * На портале встречаются и короткая запись (DYNAMIC_1046), и полная
	 * (crm@CCrmDocumentDeal@DEAL). Короткую разворачиваем по префиксу.
	 */
	public static function parseDocumentType(string $documentType): array
	{
		if (str_contains($documentType, '@'))
		{
			$parts = explode('@', $documentType);
			if (count($parts) === 3)
			{
				return $parts;
			}
		}

		$helper = Application::getConnection()->getSqlHelper();

		$row = Db::row(
			"SELECT MODULE_ID, ENTITY, DOCUMENT_TYPE FROM b_bp_workflow_template
			 WHERE DOCUMENT_TYPE = '" . $helper->forSql($documentType) . "' LIMIT 1"
		);

		if ($row)
		{
			return [$row['MODULE_ID'], $row['ENTITY'], $row['DOCUMENT_TYPE']];
		}

		// Ничего похожего на портале нет — отдаём как есть и пусть
		// загрузчик скажет своё слово. Гадать тут хуже, чем отказать.
		return ['', '', $documentType];
	}

	public static function snapshot(array $row, ?int $tokenId, ?string $comment): int
	{
		return VersionTable::snapshot($row, $tokenId, $comment, self::hash($row));
	}

	/**
	 * Проверка потолка колонки перед записью.
	 *
	 * VARIABLES и PARAMETERS в b_bp_workflow_template объявлены как blob —
	 * 65 535 байт, тогда как TEMPLATE и CONSTANTS это mediumblob на 16 МБ.
	 * MySQL в нестрогом режиме обрежет хвост молча, и шаблон развалится
	 * при следующем чтении. Поэтому считаем сами и отказываемся заранее.
	 */
	public static function checkColumnLimits(array $sections): array
	{
		$limits = [
			'TEMPLATE' => 16777215,
			'CONSTANTS' => 16777215,
			'VARIABLES' => 65535,
			'PARAMETERS' => 65535,
		];

		$problems = [];
		foreach ($sections as $column => $value)
		{
			if (!isset($limits[$column]) || $value === null)
			{
				continue;
			}

			$size = strlen((string)Codec::encodeColumn($value));
			if ($size > $limits[$column])
			{
				$problems[] = [
					'column' => $column,
					'size' => $size,
					'limit' => $limits[$column],
				];
			}
		}

		return $problems;
	}
}

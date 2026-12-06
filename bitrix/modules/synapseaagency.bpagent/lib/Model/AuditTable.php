<?php

namespace Synapsea\BpAgent\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\Type\DateTime;

/**
 * Журнал обращений.
 *
 * Пишется на каждый вызов, а не только на ошибочный. Когда через полгода
 * выяснится, что процесс премий работает не так, вопрос будет звучать как
 * «кто и когда его трогал», и отвечать на него надо данными.
 */
class AuditTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_bpagent_audit';
	}

	public static function getMap(): array
	{
		return [
			new Fields\IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
			new Fields\DatetimeField('CREATED_AT'),
			new Fields\IntegerField('TOKEN_ID'),
			new Fields\StringField('METHOD'),
			new Fields\StringField('PATH'),
			new Fields\IntegerField('TEMPLATE_ID'),
			new Fields\IntegerField('STATUS'),
			new Fields\BooleanField('FORCED', ['values' => ['N', 'Y'], 'default' => 'N']),
			new Fields\BooleanField('CODE_TOUCHED', ['values' => ['N', 'Y'], 'default' => 'N']),
			new Fields\TextField('DETAILS'),
		];
	}

	public static function write(array $fields): void
	{
		static::add([
			'CREATED_AT' => new DateTime(),
			'TOKEN_ID' => $fields['token_id'] ?? null,
			'METHOD' => (string)($fields['method'] ?? ''),
			'PATH' => mb_substr((string)($fields['path'] ?? ''), 0, 255),
			'TEMPLATE_ID' => $fields['template_id'] ?? null,
			'STATUS' => (int)($fields['status'] ?? 0),
			'FORCED' => !empty($fields['forced']) ? 'Y' : 'N',
			'CODE_TOUCHED' => !empty($fields['code_touched']) ? 'Y' : 'N',
			'DETAILS' => isset($fields['details'])
				? json_encode($fields['details'], JSON_UNESCAPED_UNICODE)
				: null,
		]);
	}
}

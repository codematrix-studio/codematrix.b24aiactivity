<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

use Bitrix\Main\ORM\Event;
use Bitrix\Main\ORM\EventResult;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\Type\DateTime;













class TaskerTable extends \Bitrix\Main\ORM\Data\DataManager
{

    public const PREFIX_TABLE = 'despi_aiconnector_';

    
    public const LAST_ERROR_MAX_LENGTH = 255;

    
    private const PAYLOAD_COLUMN_TYPE = 'MEDIUMTEXT NOT NULL';

	




	public static function onBeforeUpdate(Event $event): EventResult
	{
		$result = new EventResult();
		$result->modifyFields(['UPDATED_AT' => new DateTime()]);

		return $result;
	}

	public static function getTableName(): string
	{
		return self::PREFIX_TABLE . 'tasker_table';
	}

	
	public static function getMap(): array
	{
		return [
			
			new Fields\IntegerField('ID', [
				'primary' => true,
				'autocomplete' => true,
			]),

			




			new Fields\StringField('LINE_ID', [
				'required' => true,
				'default_value' => 'DEFAULT',
			]),

			








			new Fields\StringField('TAG', []),

			













			new Fields\EnumField('STATUS', [
				'values' => ['PENDING', 'PROCESSING', 'COMPLETED', 'FAILED', 'CANCELLED'],
				'default_value' => 'PENDING',
			]),

			








			(new Fields\ArrayField('DATA', [
				'required' => true,
			]))->configureUnserializeCallback([self::class, 'decodePayload']),

			



			(new Fields\ArrayField('RESULT', [
				'required' => false,
			]))->configureUnserializeCallback([self::class, 'decodePayload']),

			








			new Fields\IntegerField('MAX_ATTEMPTS', [
				'required' => true,
			]),

			







			new Fields\IntegerField('TIMEOUT_SECONDS', [
				'required' => true,
			]),

			




			new Fields\BooleanField('IS_LOCKED', [
				'required' => true,
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),

			




			new Fields\IntegerField('ATTEMPT', [
				'required' => true,
				'default_value' => 0,
			]),

			




			new Fields\StringField('LAST_ERROR', []),

			








			new Fields\DatetimeField('NEXT_RETRY_AT', [
				'required' => false,
				'nullable' => true,
			]),

			








			new Fields\DatetimeField('STARTED_AT', [
				'required' => false,
				'nullable' => true,
			]),

			








			new Fields\IntegerField('RECLAIM_COUNT', [
				'required' => true,
				'default_value' => 0,
			]),

			








			new Fields\IntegerField('DEFER_COUNT', ['required' => true, 'default_value' => 0]),

			








			new Fields\DatetimeField('EXPIRES_AT', ['required' => false, 'nullable' => true]),

			








			new Fields\DatetimeField('FINISHED_AT', [
				'required' => false,
				'nullable' => true,
			]),

			






			new Fields\TextField('ATTEMPTS_LOG', [
				'required' => false,
				'nullable' => true,
			]),

			





			new Fields\DatetimeField('CREATED_AT', [
				'default_value' => static fn(): \Bitrix\Main\Type\DateTime => new \Bitrix\Main\Type\DateTime(),
			]),

			





			new Fields\DatetimeField('UPDATED_AT', [
				'default_value' => static fn(): \Bitrix\Main\Type\DateTime => new \Bitrix\Main\Type\DateTime(),
			]),

		];
	}

	
	public static function getIndexes(): array
	{
		return [
			'idx_tasker_line_tag' => ['LINE_ID', 'TAG'],
			
			'idx_tasker_line_status' => ['LINE_ID', 'STATUS', 'IS_LOCKED', 'ATTEMPT'],
		];
	}

	







	public static function getPostCreateSql(): array
	{
		return [
			'ALTER TABLE `' . self::getTableName() . '`'
				. ' MODIFY `DATA` ' . self::PAYLOAD_COLUMN_TYPE
				. ', MODIFY `RESULT` ' . self::PAYLOAD_COLUMN_TYPE,
		];
	}

	







	public static function decodePayload(mixed $value): mixed
	{
		if (!is_string($value)) {
			return $value;
		}

		try {
			return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return $value;
		}
	}

	
	public static function isPayloadCorrupted(mixed $decoded): bool
	{
		return is_string($decoded);
	}

}

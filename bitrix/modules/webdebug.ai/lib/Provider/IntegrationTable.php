<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\CryptoField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Configured AI integrations.
 *
 * An integration combines an adapter, endpoint, model and request settings.
 * The API key and proxy password are stored encrypted.
 */
final class IntegrationTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_integration';
	}

	/**
	 * @return array<int, \Bitrix\Main\ORM\Fields\Field>
	 */
	public static function getMap(): array
	{
		return [
			new IntegerField('ID', [
				'autocomplete' => true,
				'primary' => true,
			]),
			new StringField('TITLE', [
				'default_value' => '',
				'size' => 255,
			]),
			new StringField('ADAPTER', [
				'required' => true,
				'size' => 64,
			]),
			new StringField('BASE_URL', [
				'default_value' => '',
				'size' => 255,
			]),
			new StringField('MODEL', [
				'default_value' => '',
				'size' => 128,
			]),
			new TextField('SETTINGS'),
			new CryptoField('HEADERS', ['crypto_key' => CryptoKey::get()]),
			new CryptoField('API_KEY', ['crypto_key' => CryptoKey::get()]),
			new CryptoField('PROXY_PASSWORD', ['crypto_key' => CryptoKey::get()]),
			new StringField('IS_DEFAULT', [
				'default_value' => 'N',
				'size' => 1,
			]),
			new StringField('IS_ACTIVE', [
				'default_value' => 'Y',
				'size' => 1,
			]),
			new IntegerField('SORT', [
				'default_value' => 100,
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new DatetimeField('UPDATED_AT', [
				'required' => true,
			]),
			new IntegerField('CREATED_BY', [
				'default_value' => 0,
			]),
			new IntegerField('UPDATED_BY', [
				'default_value' => 0,
			]),
		];
	}
}

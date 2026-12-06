<?php

declare(strict_types=1);

namespace WD\AI\Api\Data;

use CFile as BxFile;
use CUser as BxUser;
use Bitrix\Main\Context as BxContext;
use Bitrix\Main\Localization\Loc as BxLoc;

use WD\AI\Bitrix\Access;
use WD\AI\Bitrix\Module;
use WD\AI\Bitrix\Site;
use WD\AI\Container;
use WD\AI\Setting\OptionRegistry;

/**
 * Builds the application data shared by `/app/data` and `/bootstrap`.
 */
final class AppData
{
	public function __construct(
		private readonly Container $container,
		private readonly string $baseApiUrl,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function build(): array
	{
		/** @var BxUser $USER */
		global $USER;

		$userId = (int)$USER->GetID();
		$culture = BxContext::getCurrent()->getCulture();
		$capabilities = $this->container->capabilities();
		$options = $this->container->options()->getAll($userId);
		$integrationId = (string)($options[OptionRegistry::INTEGRATION] ?? '');
		$avatar = null;
		$phrases = BxLoc::loadLanguageFile(__DIR__ . '/../../../api/App.php');

		if ($userId > 0) {
			$user = BxUser::GetByID($userId)->Fetch();
			$photoId = is_array($user) ? (int)($user['PERSONAL_PHOTO'] ?? 0) : 0;

			if ($photoId > 0) {
				$file = BxFile::GetFileArray($photoId);
				$avatar = is_array($file) && is_string($file['SRC'] ?? null)
					? (string)$file['SRC']
					: null;
			}
		}

		$months = [];
		$monthsShort = [];
		$days = [];
		$daysShort = [];

		for ($month = 1; $month <= 12; $month++) {
			$months[] = (string)BxLoc::getMessage('MONTH_' . $month);
			$monthsShort[] = (string)BxLoc::getMessage('MON_' . $month);
		}

		for ($day = 0; $day <= 6; $day++) {
			$days[] = (string)BxLoc::getMessage('DAY_OF_WEEK_' . $day);
			$daysShort[] = (string)BxLoc::getMessage('DOW_' . $day);
		}

		return [
			'locale' => BxContext::getCurrent()->getLanguage(),
			'module' => [
				'id' => WD_AI,
				'version' => Module::getModuleVersion(WD_AI),
			],
			'phrases' => $phrases,
			'user' => [
				'email' => (string)$USER->GetEmail(),
				'id' => $userId,
				'login' => (string)$USER->GetLogin(),
				'name' => trim((string)$USER->GetFullName()) ?: (string)$USER->GetLogin(),
				'is_admin' => $USER->IsAdmin(),
				'right' => Access::getRight(WD_AI),
				'avatar' => $avatar,
			],
			'api' => [
				'base_url' => $this->baseApiUrl,
				'sessid' => bitrix_sessid(),
			],
			'date' => [
				'days' => $days,
				'days_short' => $daysShort,
				'formats' => [
					'date' => $culture?->getFormatDate() ?? 'DD.MM.YYYY',
					'datetime' => $culture?->getFormatDatetime() ?? 'DD.MM.YYYY HH:MI:SS',
				],
				'months' => $months,
				'months_short' => $monthsShort,
			],
			'provider' => [
				'capabilities' => $capabilities->forInstance($integrationId),
				'id' => $integrationId !== '' ? $integrationId : $capabilities->getDefaultId(),
				'model' => $capabilities->getModel($integrationId),
			],
			'sites' => array_values(array_map(
				static fn(array $site): array => [
					'id' => (string)($site['LID'] ?? ''),
					'name' => (string)($site['NAME'] ?? ''),
					'domain' => Site::getDomain($site),
				],
				Site::getList()
			)),
		];
	}
}

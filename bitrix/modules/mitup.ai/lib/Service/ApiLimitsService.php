<?php

namespace Mitup\Ai\Service;

use Mitup\Ai\Helper\MitupHelper;

/**
 * Единая точка чтения и интерпретации лимитов API.
 *
 * Сервис нужен для того, чтобы разные потоки запуска генераций (модальное окно,
 * произвольные запросы и т.д.) принимали одинаковые решения:
 * - можно ли стартовать задачи прямо сейчас;
 * - сколько задач допустимо стартовать в текущем окне;
 * - по какой причине старт невозможен.
 */
final class ApiLimitsService
{
    /** Ошибка получения лимитов из API. */
    public const REASON_API_ERROR = 'api_error';
    /** Дневной лимит полностью исчерпан. */
    public const REASON_DAY_EXHAUSTED = 'day_exhausted';
    /** Минутный лимит в текущем окне исчерпан. */
    public const REASON_MINUTE_EXHAUSTED = 'minute_exhausted';
    /** Лимиты позволяют запуск. */
    public const REASON_OK = 'ok';

    /**
     * Возвращает нормализованное состояние лимитов и разрешение на запуск.
     *
     * Поля результата:
     * - `allowed`: можно ли стартовать новые задачи прямо сейчас;
     * - `reason`: причина решения (одна из констант REASON_* выше);
     * - `minute`/`day`: числовые остатки лимитов;
     * - `startLimit`: сколько максимум запусков допустимо сделать в этом тике;
     * - `error`: исходный текст ошибки API (если есть).
     *
     * @return array{
     *     allowed: bool,
     *     reason: string,
     *     minute: int,
     *     day: int,
     *     startLimit: int,
     *     error: string
     * }
     */
    public static function resolveStartAllowance(): array
    {
        $limits = MitupHelper::getApiLimits();

        if (!empty($limits['error'])) {
            return [
                'allowed' => false,
                'reason' => self::REASON_API_ERROR,
                'minute' => 0,
                'day' => 0,
                'startLimit' => 0,
                'error' => (string)$limits['error'],
            ];
        }

        $minute = (int)($limits['minute'] ?? 0);
        $day = (int)($limits['day'] ?? 0);

        if ($day <= 0) {
            return [
                'allowed' => false,
                'reason' => self::REASON_DAY_EXHAUSTED,
                'minute' => $minute,
                'day' => $day,
                'startLimit' => 0,
                'error' => '',
            ];
        }

        if ($minute <= 0) {
            return [
                'allowed' => false,
                'reason' => self::REASON_MINUTE_EXHAUSTED,
                'minute' => $minute,
                'day' => $day,
                'startLimit' => 0,
                'error' => '',
            ];
        }

        return [
            'allowed' => true,
            'reason' => self::REASON_OK,
            'minute' => $minute,
            'day' => $day,
            'startLimit' => min($minute, $day),
            'error' => '',
        ];
    }
}

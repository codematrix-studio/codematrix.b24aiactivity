<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Сброс кэша после правок: композитная копия страницы по адресу и кэш
 * компонентов инфоблока (по тегу). Весь кэш сайта шлюз не сбрасывает:
 * на большом сайте это нагрузка, которую должен решать человек.
 */
final class Cache
{
    /**
     * @param string $url адрес страницы этого сайта
     * @param int $iblockId тип контента, кэш которого сбросить
     */
    public static function clear(string $url, int $iblockId): array
    {
        $done = [];
        if ($url !== '') {
            $path = UrlSeo::normalize($url);
            $host = Config::host();
            $deleted = false;
            if (class_exists(\Bitrix\Main\Composite\Page::class)) {
                foreach (array_unique([$path, rtrim($path, '/') === '' ? '/' : rtrim($path, '/') . '/', $path . 'index.php']) as $variant) {
                    try {
                        $page = new \Bitrix\Main\Composite\Page($variant, $host);
                        if ($page->exists()) {
                            $page->delete();
                            $deleted = true;
                        }
                    } catch (\Throwable $e) {
                        // композит выключен или хранилище недоступно — нечего сбрасывать
                    }
                }
            }
            $done[] = $deleted ? 'композитная копия страницы ' . $path . ' удалена' : 'композитной копии страницы ' . $path . ' нет (композит выключен или страница ещё не кэширована)';
        }
        if ($iblockId > 0) {
            Loader::includeModule('iblock');
            if (!defined('BX_COMP_MANAGED_CACHE')) {
                $done[] = 'тегированный кэш на сайте выключен: кэш компонентов инфоблока № ' . $iblockId . ' обновится по своему времени';
            } else {
                \CIBlock::clearIblockTagCache($iblockId);
                $done[] = 'кэш компонентов инфоблока № ' . $iblockId . ' сброшен (списки, карточки, меню на его основе)';
            }
        }
        if (!$done) {
            throw new ToolError('Передайте url страницы или iblock_id.');
        }
        return $done;
    }
}

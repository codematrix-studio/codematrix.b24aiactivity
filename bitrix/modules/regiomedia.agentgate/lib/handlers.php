<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Regiomedia\AgentGate\Content\UrlSeo;
use Regiomedia\AgentGate\Shared\Log;

/**
 * Обработчики событий ядра.
 */
final class Handlers
{
    /** main:OnPageStart — переадресация 301 со старого адреса раздела, который агент перенёс или переименовал. */
    public static function onPageStart(): void
    {
        if (PHP_SAPI === 'cli' || (defined('ADMIN_SECTION') && ADMIN_SECTION === true) || !defined('SITE_ID') || !Config::isOwnSite() || !Config::redirectsEnabled()) {
            return;
        }
        try {
            $request = \Bitrix\Main\Context::getCurrent()->getRequest();
            if (!in_array($request->getRequestMethod(), ['GET', 'HEAD'], true)) {
                return;
            }
            $uri = (string) $request->getRequestUri();
            $target = \Regiomedia\AgentGate\Content\Redirects::match($uri);
            if ($target !== null) {
                $query = (string) parse_url($uri, PHP_URL_QUERY);
                // полный адрес от публичного имени сайта: иначе ядро допишет к нему порт (:443)
                LocalRedirect(Config::siteUrl() . \Regiomedia\AgentGate\Content\Redirects::encode($target) . ($query !== '' ? '?' . $query : ''), true, '301 Moved permanently');
            }
        } catch (\Throwable $e) {
            Log::error(Config::MODULE_ID, $e, 'Handlers::onPageStart');
        }
    }

    /** main:OnEpilog — подставить поля поиска, заданные для адреса страницы. */
    public static function onEpilog(): void
    {
        // только обычные страницы сайта: не админка, не запуск из командной строки
        if (PHP_SAPI === 'cli' || (defined('ADMIN_SECTION') && ADMIN_SECTION === true) || !defined('SITE_ID') || !Config::isOwnSite() || !Config::urlSeoEnabled()) {
            return;
        }
        try {
            UrlSeo::apply();
        } catch (\Throwable $e) {
            Log::error(Config::MODULE_ID, $e, 'Handlers::onEpilog');
        }
    }
}

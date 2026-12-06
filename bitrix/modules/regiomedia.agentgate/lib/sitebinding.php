<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Bitrix\Main\UrlRewriter;

/**
 * Привязка шлюза к сайту установки: правило служебных адресов окна согласия и шаблоны писем
 * владельцу есть только у сайта шлюза. Остальные сайты той же установки шлюз не трогает.
 */
final class SiteBinding
{
    /** Условие правила: служебные адреса, по которым программы ищут описание сервера авторизации. */
    public const REWRITE_CONDITION = '#^/\.well-known/oauth-(authorization-server|protected-resource)#';

    /**
     * Приводит правило адресов и шаблоны писем в соответствие с выбранным сайтом.
     * Файл правил сайта переписывается, только если в нём действительно что-то меняется.
     */
    public static function apply(): void
    {
        $own = Config::siteId();
        // файл правил принадлежит корню сайта: у сайтов с общим корнем он один на всех
        $ownRoot = self::root($own);
        foreach (array_keys(Config::sites()) as $siteId) {
            if ($siteId !== $own && self::root($siteId) !== $ownRoot && UrlRewriter::getList($siteId, ['ID' => Config::MODULE_ID])) {
                UrlRewriter::delete($siteId, ['ID' => Config::MODULE_ID]);
            }
        }
        if (!UrlRewriter::getList($own, ['ID' => Config::MODULE_ID])) {
            UrlRewriter::add($own, [
                'CONDITION' => self::REWRITE_CONDITION,
                'RULE' => '',
                'ID' => Config::MODULE_ID,
                'PATH' => dirname(Config::ENDPOINT) . '/wellknown.php',
                'SORT' => 10,
            ]);
        }

        foreach ([Notifier::EVENT_ALERT, Notifier::EVENT_DAILY] as $eventName) {
            $messages = \CEventMessage::GetList('id', 'asc', ['TYPE_ID' => $eventName]);
            while ($message = $messages->Fetch()) {
                $sites = [];
                $bound = \CEventMessage::GetSite($message['ID']);
                while ($row = $bound->Fetch()) {
                    $sites[] = (string) $row['LID'];
                }
                if ($sites !== [$own]) {
                    (new \CEventMessage())->Update((int) $message['ID'], ['LID' => [$own]]);
                }
            }
        }
    }

    private static function root(string $siteId): string
    {
        return rtrim((string) (\Bitrix\Main\SiteTable::getDocumentRoot($siteId) ?: $_SERVER['DOCUMENT_ROOT']), '/');
    }

    /** Убирает правило адресов со всех сайтов: при удалении модуля. */
    public static function remove(): void
    {
        foreach (\Bitrix\Main\SiteTable::getList(['select' => ['LID']])->fetchAll() as $site) {
            if (UrlRewriter::getList($site['LID'], ['ID' => Config::MODULE_ID])) {
                UrlRewriter::delete($site['LID'], ['ID' => Config::MODULE_ID]);
            }
        }
    }
}

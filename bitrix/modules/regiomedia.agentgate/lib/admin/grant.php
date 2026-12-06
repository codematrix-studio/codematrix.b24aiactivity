<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Admin;

use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;

/**
 * Ключ агента не может получить больше, чем есть у человека, который его настраивает.
 *
 * Доступ к шлюзу можно выдать не администратору (вкладка «Доступ» в настройках
 * модуля). Без этой проверки такой сотрудник выдал бы ключу правку инфоблока, цен
 * или файлов, которой у него самого нет, и сделал бы это руками агента.
 * Администратор сайта ограничений не получает.
 */
final class Grant
{
    /**
     * Урезает права до прав текущего пользователя.
     *
     * @return array{0:array, 1:string[]} права после проверки и что пришлось убрать
     */
    public static function limit(array $rules): array
    {
        global $USER, $APPLICATION;
        if (!is_object($USER) || $USER->IsAdmin()) {
            return [$rules, []];
        }
        Loader::includeModule('iblock');
        $dropped = [];
        foreach ((array) ($rules['iblocks'] ?? []) as $iblockId => $rule) {
            $own = (string) \CIBlock::GetPermission((int) $iblockId);
            $level = (string) ($rule['level'] ?? Key::NONE);
            $needWrite = Key::LEVELS[$level] ?? 0;
            if ($needWrite >= Key::LEVELS[Key::DRAFT] && $own < 'W') {
                $rules['iblocks'][$iblockId]['level'] = $own >= 'R' ? Key::READ : Key::NONE;
                $dropped[] = 'инфоблок № ' . (int) $iblockId . ': правка (у вас нет права записи в него)';
            } elseif ($needWrite >= Key::LEVELS[Key::READ] && $own < 'R') {
                $rules['iblocks'][$iblockId]['level'] = Key::NONE;
                $dropped[] = 'инфоблок № ' . (int) $iblockId . ': чтение (у вас нет к нему доступа)';
            }
            $sections = (string) ($rule['sections'] ?? Key::NONE);
            if (in_array($sections, [Key::EDIT, Key::STRUCTURE], true) && $own < 'W') {
                $rules['iblocks'][$iblockId]['sections'] = $own >= 'R' ? Key::READ : Key::NONE;
                $dropped[] = 'разделы инфоблока № ' . (int) $iblockId . ': правка';
            }
        }
        $checks = [
            'sales' => static fn(): bool => $APPLICATION->GetGroupRight('sale') >= 'R',
            'promo' => static fn(): bool => $APPLICATION->GetGroupRight('sale') >= 'R',
            'catalog' => static fn(): bool => $USER->CanDoOperation('catalog_read'),
            'margin' => static fn(): bool => $USER->CanDoOperation('catalog_purchas_info'),
            'diagnostics' => static fn(): bool => $USER->CanDoOperation('view_event_log') && $USER->CanDoOperation('view_other_settings'),
            'cache' => static fn(): bool => $USER->CanDoOperation('cache_control'),
        ];
        $titles = ['sales' => 'продажи', 'promo' => 'скидки и бонусы', 'catalog' => 'каталог: цены и остатки', 'margin' => 'закупочные цены и маржа', 'diagnostics' => 'служебные сведения', 'cache' => 'сброс кэша'];
        foreach ($checks as $name => $allowed) {
            if (!empty($rules[$name]) && !$allowed()) {
                $rules[$name] = false;
                $dropped[] = $titles[$name];
            }
        }
        if (!empty($rules['promo_write']['on']) && $APPLICATION->GetGroupRight('sale') < 'W') {
            $rules['promo_write']['on'] = false;
            $dropped[] = 'правка правил корзины и купоны (нужна запись в «Интернет-магазин»)';
        }
        if (!empty($rules['prices']['types']) && !$USER->CanDoOperation('catalog_price')) {
            $rules['prices']['types'] = [];
            $dropped[] = 'запись цен (нужно право менять цены в каталоге)';
        }
        // правка файлов сайта и писем — уровень администратора
        $files = $USER->CanDoOperation('edit_php');
        foreach (['includes' => 'включаемые области', 'pages' => 'страницы-файлы'] as $name => $title) {
            if (($rules[$name] ?? Key::NONE) === Key::EDIT && !$files) {
                $rules[$name] = Key::READ;
                $dropped[] = $title . ': правка (нужно право редактировать PHP-файлы)';
            }
        }
        $formRight = (string) $APPLICATION->GetGroupRight('form');
        if (($rules['forms'] ?? Key::NONE) === Key::EDIT && $formRight < 'W') {
            $rules['forms'] = $formRight >= 'R' ? Key::READ : Key::NONE;
            $dropped[] = 'веб-формы: правка надписей (нужна запись в модуль «Веб-формы»)';
        } elseif (($rules['forms'] ?? Key::NONE) === Key::READ && $formRight < 'R') {
            $rules['forms'] = Key::NONE;
            $dropped[] = 'веб-формы';
        }
        // поля поиска по любому адресу, переадресации 301 и карта сайта — у человека это запись в модуль SEO
        if ($APPLICATION->GetGroupRight('seo') < 'W') {
            foreach (['seo_urls' => 'поля поиска по адресу (title, description, H1, canonical)', 'redirects' => 'переадресации 301', 'sitemap' => 'пересборка карты сайта'] as $name => $title) {
                if (!empty($rules[$name])) {
                    $rules[$name] = false;
                    $dropped[] = $title . ' (нужна запись в модуль «Поисковая оптимизация»)';
                }
            }
        }
        if (($rules['mail'] ?? Key::NONE) === Key::EDIT && !$USER->CanDoOperation('edit_other_settings')) {
            $rules['mail'] = Key::READ;
            $dropped[] = 'почтовые шаблоны: правка';
        }
        // код в тексте страниц: встраивания, подключаемые скрипты, скрипты прямо в тексте, формы —
        // всё это меняет поведение страницы, а не её текст; у человека это уровень правки PHP-файлов
        if (!$files) {
            $codeTitles = ['embeds' => 'встраивания (iframe)', 'scripts' => 'подключаемые скрипты', 'inline_js' => 'скрипты прямо в тексте', 'forms' => 'формы в тексте', 'legacy_all' => 'полный доступ к коду прежних версий'];
            foreach ($codeTitles as $codeRight => $title) {
                if (!empty($rules['code'][$codeRight])) {
                    $rules['code'][$codeRight] = false;
                    $dropped[] = 'код в тексте: ' . $title . ' (нужно право редактировать PHP-файлы)';
                }
            }
            if (!empty($rules['raw_html'])) {
                $rules['raw_html'] = false;
                $dropped[] = 'код в тексте: полный доступ прежних версий (нужно право редактировать PHP-файлы)';
            }
        }
        return [$rules, $dropped];
    }

    /**
     * Может ли текущий пользователь сам вернуть то, что лежит в копии: откат из журнала
     * не должен давать больше, чем правка вручную.
     */
    public static function canRestore(array $backup): bool
    {
        global $USER, $APPLICATION;
        if (!is_object($USER)) {
            return false;
        }
        if ($USER->IsAdmin()) {
            return true;
        }
        Loader::includeModule('iblock');
        $target = (string) ($backup['TARGET'] ?: \Regiomedia\AgentGate\Model\BackupTable::ELEMENT);
        switch ($target) {
            case \Regiomedia\AgentGate\Model\BackupTable::ELEMENT:
            case \Regiomedia\AgentGate\Model\BackupTable::SECTION:
                return (string) \CIBlock::GetPermission((int) $backup['IBLOCK_ID']) >= 'W';
            case \Regiomedia\AgentGate\Model\BackupTable::PRICE:
                return $USER->CanDoOperation('catalog_price');
            case \Regiomedia\AgentGate\Model\BackupTable::DISCOUNT:
            case \Regiomedia\AgentGate\Model\BackupTable::COUPON:
                return $APPLICATION->GetGroupRight('sale') >= 'W';
            case \Regiomedia\AgentGate\Model\BackupTable::INCLUDE:
                return $USER->CanDoOperation('edit_php');
            case \Regiomedia\AgentGate\Model\BackupTable::MAIL:
                return $USER->CanDoOperation('edit_other_settings');
            case \Regiomedia\AgentGate\Model\BackupTable::FORM:
                return $APPLICATION->GetGroupRight('form') >= 'W';
            default:
                return true; // поля поиска и переадресации шлюза — права модуля достаточно
        }
    }
}

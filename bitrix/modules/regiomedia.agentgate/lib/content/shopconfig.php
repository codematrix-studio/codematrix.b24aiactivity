<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Config;

/**
 * Настройки магазина для аналитики агента: что показывать и как считать.
 *
 * Хранятся в настройках модуля в базе сайта. Без настроек шлюз ведёт себя
 * осторожно: показывает только цены, которые видит неавторизованный покупатель.
 */
final class ShopConfig
{
    public const ROLE_SHOW = 'show'; // агент видит цену
    public const ROLE_COST = 'cost'; // закупочная: только с правом на маржу
    public const ROLE_HIDE = 'hide'; // агент не видит

    private const GUEST_GROUP = 2;

    /**
     * Роли типов цен: номер типа => [role, label].
     *
     * @return array<int, array{role:string, label:string}>
     */
    public static function priceRoles(): array
    {
        static $roles = null;
        if ($roles !== null) {
            return $roles;
        }
        $saved = json_decode(Config::get('shop_price_types', ''), true);
        $roles = [];
        if (is_array($saved) && $saved) {
            foreach ($saved as $id => $item) {
                $role = (string) ($item['role'] ?? self::ROLE_HIDE);
                $roles[(int) $id] = ['role' => in_array($role, [self::ROLE_SHOW, self::ROLE_COST, self::ROLE_HIDE], true) ? $role : self::ROLE_HIDE, 'label' => mb_substr(trim((string) ($item['label'] ?? '')), 0, 100)];
            }
            return $roles;
        }
        return $roles = self::defaultRoles();
    }

    /** Можно ли показать агенту цены этого типа: «показывать» — да, «закупочная» — только с правом на маржу, «скрыть» — нет. */
    public static function visible(int $typeId, bool $withCost): bool
    {
        $role = self::priceRoles()[$typeId]['role'] ?? self::ROLE_HIDE;
        return $role === self::ROLE_SHOW || ($role === self::ROLE_COST && $withCost);
    }

    /** Без настройки: видна цена, доступная гостю; «закупочные» по названию — для маржи; остальное скрыто. */
    public static function defaultRoles(): array
    {
        $roles = [];
        if (!Loader::includeModule('catalog')) {
            return $roles;
        }
        $guest = [];
        foreach (\Bitrix\Catalog\GroupAccessTable::getList(['select' => ['CATALOG_GROUP_ID'], 'filter' => ['=GROUP_ID' => self::GUEST_GROUP, '=ACCESS' => \Bitrix\Catalog\GroupAccessTable::ACCESS_VIEW]])->fetchAll() as $row) {
            $guest[(int) $row['CATALOG_GROUP_ID']] = true;
        }
        foreach (Catalog::priceTypes() as $id => $type) {
            $name = $type['code'] . ' ' . ($type['name'] ?? '');
            if (preg_match('/закуп|purchas|себест|cost/iu', $name)) {
                $roles[$id] = ['role' => self::ROLE_COST, 'label' => ''];
            } elseif (isset($guest[$id]) || $type['base']) {
                $roles[$id] = ['role' => self::ROLE_SHOW, 'label' => ''];
            } else {
                $roles[$id] = ['role' => self::ROLE_HIDE, 'label' => ''];
            }
        }
        return $roles;
    }

    /** Статусы заказов, которые не считаются продажей (кроме отменённых — они не считаются всегда). @return string[] */
    public static function skipStatuses(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', Config::get('shop_skip_statuses')))));
    }

    /** Сайты, чьи заказы входят в аналитику. Без настройки — сайт шлюза. @return string[] */
    public static function sites(): array
    {
        $sites = array_values(array_filter(array_map('trim', explode(',', Config::get('shop_sites')))));
        return $sites ?: [Config::siteId()];
    }

    /**
     * Сегменты покупателей по группам пользователей: номер группы => подпись.
     * Например «Косметологи». Остальные покупатели — «прочие».
     *
     * @return array<int, string>
     */
    public static function segments(): array
    {
        $data = json_decode(Config::get('shop_segments', '{}'), true);
        $segments = [];
        foreach (is_array($data) ? $data : [] as $group => $label) {
            if ((int) $group > 0) {
                $segments[(int) $group] = mb_substr(trim((string) $label), 0, 60) ?: 'группа № ' . (int) $group;
            }
        }
        return $segments;
    }

    /**
     * Свойство «скрыт с витрины»: товар с этим значением агент считает невидимым.
     *
     * @return array{property:int, value:string}|null
     */
    public static function hiddenProperty(): ?array
    {
        $property = (int) Config::get('shop_hidden_property', '0');
        $value = trim(Config::get('shop_hidden_value'));
        return $property > 0 && $value !== '' ? ['property' => $property, 'value' => $value] : null;
    }

    /** Фильтр CIBlockElement, который отсекает скрытые с витрины товары. */
    public static function visibleFilter(): array
    {
        $hidden = self::hiddenProperty();
        return $hidden ? ['!PROPERTY_' . $hidden['property'] => $hidden['value']] : [];
    }

    public static function save(array $values): void
    {
        foreach ($values as $name => $value) {
            Option::set(Config::MODULE_ID, $name, (string) $value);
        }
    }
}

<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\RedirectTable;

/**
 * Переадресации 301 шлюза.
 *
 * Два вида правил. Раздел (SECTION_ID > 0): шлюз ставит сам, когда меняется адрес
 * раздела, и правило действует на начало адреса — всё, что лежало внутри, переезжает
 * вместе с разделом. Точное (SECTION_ID = 0): ставит агент инструментом redirect_set,
 * оно действует только на один адрес.
 *
 * Правила без петель: новый адрес раздела всегда живой (с него переадресация
 * снимается), цепочки схлопываются (старые адреса ведут сразу на последний).
 */
final class Redirects
{
    private const CACHE_TTL = 86400;
    private const CACHE_ID = 'op_ag_redirects2';

    /** Служебные адреса, с которых уводить нельзя. */
    private const RESERVED = ['/bitrix/', '/local/', '/upload/', '/.well-known/', '/rest/'];

    /** Поставить переадресацию с адреса раздела на новый. */
    public static function add(string $from, string $to, int $sectionId, int $keyId): void
    {
        $from = self::path($from);
        $to = self::path($to);
        if ($from === '' || $to === '' || $from === $to || $from === '/') {
            return;
        }
        $siteId = Config::siteId();
        // новый адрес живой: всё, что с него уводило, снимаем
        foreach (RedirectTable::getList(['filter' => ['=SITE_ID' => $siteId, '=FROM_PATH' => $to]])->fetchAll() as $row) {
            RedirectTable::delete($row['ID']);
        }
        // цепочки: то, что вело на старый адрес или внутрь него, теперь ведёт на новый
        foreach (RedirectTable::getList(['filter' => ['=SITE_ID' => $siteId]])->fetchAll() as $row) {
            if (strpos($row['TO_PATH'], $from) === 0) {
                $target = $to . substr($row['TO_PATH'], strlen($from));
                if ($target === $row['FROM_PATH']) {
                    RedirectTable::delete($row['ID']);
                } else {
                    RedirectTable::update($row['ID'], ['TO_PATH' => $target]);
                }
            }
        }
        $existing = RedirectTable::getList(['filter' => ['=SITE_ID' => $siteId, '=FROM_PATH' => $from]])->fetch();
        $fields = ['TO_PATH' => $to, 'SECTION_ID' => $sectionId, 'KEY_ID' => $keyId];
        if ($existing) {
            RedirectTable::update($existing['ID'], $fields);
        } else {
            RedirectTable::add($fields + ['SITE_ID' => $siteId, 'FROM_PATH' => $from]);
        }
        self::flush();
    }

    /**
     * Новый адрес для запрошенного пути или null. Точное правило важнее правила раздела,
     * среди правил разделов выигрывает самое длинное совпадение начала.
     */
    public static function match(string $path): ?string
    {
        $path = self::path($path);
        if ($path === '') {
            return null;
        }
        $best = null;
        foreach (self::all() as $from => [$to, $exact]) {
            if ($exact) {
                if ($path === $from || rtrim($path, '/') === rtrim($from, '/')) {
                    return $to;
                }
                continue;
            }
            if (($path === $from || strpos($path, $from) === 0) && ($best === null || strlen($from) > strlen($best))) {
                $best = $from;
            }
        }
        return $best === null ? null : self::all()[$best][0] . substr($path, strlen($best));
    }

    public static function remove(int $id): void
    {
        RedirectTable::delete($id);
        self::flush();
    }

    /** Правило с этого адреса, любого вида, или null. */
    public static function rule(string $from): ?array
    {
        $row = RedirectTable::getList(['filter' => ['=SITE_ID' => Config::siteId(), '=FROM_PATH' => self::path($from)]])->fetch();
        return $row ?: null;
    }

    /** Все правила сайта шлюза, новые сверху. */
    public static function rules(int $limit = 500): array
    {
        $result = [];
        foreach (RedirectTable::getList(['filter' => ['=SITE_ID' => Config::siteId()], 'order' => ['ID' => 'DESC'], 'limit' => $limit])->fetchAll() as $row) {
            $result[] = [
                'id' => (int) $row['ID'],
                'from' => (string) $row['FROM_PATH'],
                'to' => (string) $row['TO_PATH'],
                'kind' => (int) $row['SECTION_ID'] > 0 ? 'section' : 'exact',
                'section_id' => (int) $row['SECTION_ID'] ?: null,
                'created' => (string) $row['CREATED_AT'],
            ];
        }
        return $result;
    }

    /** Почему с этого адреса уводить нельзя; пусто — можно. */
    public static function forbiddenFrom(string $from): string
    {
        if ($from === '' || $from === '/') {
            return 'с главной страницы переадресацию ставить нельзя';
        }
        if (strpos($from, '..') !== false) {
            return 'в адресе не должно быть «..»';
        }
        foreach (array_merge(self::RESERVED, [dirname(Config::ENDPOINT) . '/']) as $prefix) {
            if (strpos($from, $prefix) === 0) {
                return 'служебные адреса (' . $prefix . ') уводить нельзя';
            }
        }
        if (strlen($from) > 255) {
            return 'адрес длиннее 255 знаков';
        }
        return '';
    }

    /**
     * Куда на деле приведёт переход на адрес с учётом уже стоящих правил шлюза.
     * Null — правила ведут по кругу.
     */
    public static function finalTarget(string $to, string $from = ''): ?string
    {
        $seen = [$from => true];
        $current = $to;
        for ($step = 0; $step < 10; $step++) {
            if (isset($seen[$current])) {
                return null;
            }
            $seen[$current] = true;
            $next = self::match($current);
            if ($next === null || $next === $current) {
                return $current;
            }
            $current = $next;
        }
        return null;
    }

    /**
     * Точная переадресация с адреса на адрес; пустой $to — снять точное правило.
     * Цепочки схлопываются: то, что вело на $from, теперь ведёт сразу на $to.
     */
    public static function set(string $from, string $to, int $keyId): void
    {
        $from = self::path($from);
        $existing = self::rule($from);
        if ($to === '') {
            if ($existing && (int) $existing['SECTION_ID'] === 0) {
                RedirectTable::delete($existing['ID']);
            }
            self::flush();
            return;
        }
        $to = self::path($to);
        foreach (RedirectTable::getList(['filter' => ['=SITE_ID' => Config::siteId(), '=TO_PATH' => $from, '=SECTION_ID' => 0]])->fetchAll() as $row) {
            if ($row['FROM_PATH'] !== $to) {
                RedirectTable::update($row['ID'], ['TO_PATH' => $to]);
            } else {
                RedirectTable::delete($row['ID']);
            }
        }
        $fields = ['TO_PATH' => $to, 'SECTION_ID' => 0, 'KEY_ID' => $keyId];
        if ($existing) {
            RedirectTable::update($existing['ID'], $fields);
        } else {
            RedirectTable::add($fields + ['SITE_ID' => Config::siteId(), 'FROM_PATH' => $from]);
        }
        self::flush();
    }

    /** Состояние правила с адреса для копии. */
    public static function snapshot(string $from): array
    {
        $rule = self::rule($from);
        return [
            'SITE_ID' => Config::siteId(),
            'FROM' => self::path($from),
            'RULE' => $rule ? ['TO_PATH' => (string) $rule['TO_PATH'], 'SECTION_ID' => (int) $rule['SECTION_ID'], 'KEY_ID' => (int) $rule['KEY_ID']] : null,
        ];
    }

    /** Возвращает правило с адреса к состоянию из копии: null — правила не было. */
    public static function restore(string $from, ?array $rule): void
    {
        $existing = self::rule($from);
        if ($rule === null) {
            if ($existing) {
                RedirectTable::delete($existing['ID']);
            }
        } else {
            $fields = ['TO_PATH' => (string) $rule['TO_PATH'], 'SECTION_ID' => (int) $rule['SECTION_ID'], 'KEY_ID' => (int) $rule['KEY_ID']];
            if ($existing) {
                RedirectTable::update($existing['ID'], $fields);
            } else {
                RedirectTable::add($fields + ['SITE_ID' => Config::siteId(), 'FROM_PATH' => self::path($from)]);
            }
        }
        self::flush();
    }

    /** @return array<string, array{0:string, 1:bool}> откуда => [куда, точное ли] для сайта шлюза, из кэша */
    private static ?array $map = null;

    private static function all(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }
        $cache = Application::getInstance()->getManagedCache();
        $id = self::CACHE_ID . '_' . Config::siteId();
        if ($cache->read(self::CACHE_TTL, $id)) {
            return self::$map = (array) $cache->get($id);
        }
        $map = [];
        foreach (RedirectTable::getList(['select' => ['FROM_PATH', 'TO_PATH', 'SECTION_ID'], 'filter' => ['=SITE_ID' => Config::siteId()]])->fetchAll() as $row) {
            $map[(string) $row['FROM_PATH']] = [(string) $row['TO_PATH'], (int) $row['SECTION_ID'] === 0];
        }
        $cache->set($id, $map);
        return self::$map = $map;
    }

    public static function flush(): void
    {
        Application::getInstance()->getManagedCache()->clean(self::CACHE_ID . '_' . Config::siteId());
        self::$map = null;
    }

    /** Путь для адресной строки: кириллица и пробелы закодированы. */
    public static function encode(string $path): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/u', static fn(array $m): string => rawurlencode($m[0]), $path);
    }

    /** Путь без домена и параметров; разделы — со слэшем в конце. */
    public static function path(string $url): string
    {
        // адрес из запроса приходит закодированным, от агента — как есть: сравниваем раскодированные
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        return $path === '' ? '' : '/' . ltrim($path, '/');
    }
}

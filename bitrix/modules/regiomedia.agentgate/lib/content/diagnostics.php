<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Служебные сведения о сайте для агента: обмен с 1С, журнал событий, агенты,
 * доставки и оплаты, robots.txt и карта сайта, поисковые запросы посетителей.
 *
 * Только чтение. Настройки служб доставки и платёжных систем не отдаются вовсе:
 * в них лежат ключи и пароли к чужим сервисам. В журнале событий и поисковых
 * запросах почта, телефоны и адреса маскируются.
 */
final class Diagnostics
{
    /** Состояние обмена с 1С: каталог и заказы. */
    public static function exchange(): array
    {
        $connection = Application::getConnection();
        $result = ['catalog' => [], 'orders' => [], 'warnings' => []];

        // каталог: файлы последней выгрузки и даты изменения цен и товаров
        $root = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/');
        $upload = trim((string) \Bitrix\Main\Config\Option::get('main', 'upload_dir', 'upload'), '/');
        $files = [];
        foreach (['1c_catalog', '1c_exchange'] as $dir) {
            foreach (glob($root . '/' . $upload . '/' . $dir . '/*') ?: [] as $file) {
                if (is_file($file) && basename($file) !== '.htaccess') {
                    $files[] = ['file' => $dir . '/' . basename($file), 'size' => filesize($file), 'time' => date('Y-m-d H:i', (int) filemtime($file))];
                }
            }
        }
        usort($files, static fn($a, $b) => strcmp($b['time'], $a['time']));
        $result['catalog']['last_files'] = array_slice($files, 0, 10);
        if (Loader::includeModule('catalog')) {
            $price = $connection->query('SELECT MAX(TIMESTAMP_X) AS T, SUM(TIMESTAMP_X > NOW() - INTERVAL 1 DAY) AS D1, SUM(TIMESTAMP_X > NOW() - INTERVAL 7 DAY) AS D7 FROM b_catalog_price')->fetch();
            $result['catalog']['prices'] = ['last_change' => self::time($price['T'] ?? null), 'changed_last_day' => (int) ($price['D1'] ?? 0), 'changed_last_week' => (int) ($price['D7'] ?? 0)];
            $iblocks = [];
            foreach (\Bitrix\Catalog\CatalogIblockTable::getList(['select' => ['IBLOCK_ID']])->fetchAll() as $row) {
                $iblocks[] = (int) $row['IBLOCK_ID'];
            }
            if ($iblocks) {
                $rows = $connection->query('SELECT IBLOCK_ID, MAX(TIMESTAMP_X) AS T, SUM(TIMESTAMP_X > NOW() - INTERVAL 1 DAY) AS D1, COUNT(*) AS N, SUM(XML_ID REGEXP \'^[0-9a-f]{8}-[0-9a-f]{4}-\') AS FROM1C FROM b_iblock_element WHERE IBLOCK_ID IN (' . implode(',', $iblocks) . ') GROUP BY IBLOCK_ID');
                while ($row = $rows->fetch()) {
                    $result['catalog']['iblocks'][] = ['iblock_id' => (int) $row['IBLOCK_ID'], 'elements' => (int) $row['N'], 'with_1c_codes' => (int) $row['FROM1C'], 'last_change' => self::time($row['T']), 'changed_last_day' => (int) $row['D1']];
                }
            }
        }
        $settings = [];
        foreach (['1C_ELEMENT_ACTION' => 'что делать с товарами, которых нет в выгрузке (N — ничего, A — выключать, D — удалять)', '1C_SECTION_ACTION' => 'то же для разделов', '1C_USE_ZIP' => 'архивы', '1C_INTERVAL' => 'шаг обмена, сек.'] as $name => $what) {
            $value = \Bitrix\Main\Config\Option::get('catalog', $name, '');
            if ($value !== '') {
                $settings[] = ['option' => $name, 'value' => $value, 'what' => $what];
            }
        }
        $result['catalog']['settings'] = $settings;

        // заказы: журнал обмена заказами
        if (Loader::includeModule('sale') && $connection->isTableExists('b_sale_exchange_log')) {
            $rows = $connection->query("SELECT DIRECTION, COUNT(*) AS N, MAX(DATE_INSERT) AS T, SUM(DATE_INSERT > NOW() - INTERVAL 7 DAY) AS D7, SUM(MESSAGE IS NOT NULL AND MESSAGE <> '') AS ERR FROM b_sale_exchange_log GROUP BY DIRECTION");
            while ($row = $rows->fetch()) {
                $result['orders']['by_direction'][] = [
                    'direction' => $row['DIRECTION'] === 'E' ? 'с сайта в 1С' : ($row['DIRECTION'] === 'I' ? 'из 1С на сайт' : (string) $row['DIRECTION']),
                    'records' => (int) $row['N'], 'last' => self::time($row['T']), 'last_week' => (int) $row['D7'], 'with_messages' => (int) $row['ERR'],
                ];
            }
            $rows = $connection->query("SELECT DATE_INSERT, DIRECTION, ENTITY_TYPE_ID, ENTITY_ID, MESSAGE FROM b_sale_exchange_log WHERE MESSAGE IS NOT NULL AND MESSAGE <> '' ORDER BY ID DESC LIMIT 10");
            while ($row = $rows->fetch()) {
                $result['orders']['last_messages'][] = ['time' => self::time($row['DATE_INSERT']), 'direction' => (string) $row['DIRECTION'], 'entity' => (int) $row['ENTITY_TYPE_ID'] . ':' . (int) $row['ENTITY_ID'], 'message' => self::mask(mb_substr((string) $row['MESSAGE'], 0, 300))];
            }
        }

        $lastFile = $files[0]['time'] ?? '';
        if ($lastFile !== '' && strtotime($lastFile) < time() - 2 * 86400) {
            $result['warnings'][] = 'Каталог из 1С не приходил больше двух суток (последний файл ' . $lastFile . ').';
        }
        foreach ($result['orders']['by_direction'] ?? [] as $row) {
            if ($row['direction'] === 'с сайта в 1С' && $row['last'] !== '' && strtotime($row['last']) < time() - 86400) {
                $result['warnings'][] = 'Заказы в 1С не выгружались больше суток (последняя запись ' . $row['last'] . ').';
            }
        }
        $result['note'] = 'Файлы выгрузки 1С удаляет после разбора, поэтому в папке — только последний обмен. Дата изменения цен и товаров показывает, когда обмен реально что-то записал. Содержимое файлов не отдаётся.';
        return $result;
    }

    /** Журнал событий Битрикса: последние записи с отбором; почта, телефоны и адреса скрыты. */
    public static function eventLog(string $severity, string $module, string $type, int $days, int $limit): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $where = ['TIMESTAMP_X > ' . $helper->convertToDbDateTime(DateTime::createFromTimestamp(time() - $days * 86400))];
        // только сайт шлюза; записи без сайта (агенты, cron) — только если сайт в установке один,
        // иначе по ним не понять, чьи они
        $site = "SITE_ID = '" . $helper->forSql(Config::siteId()) . "'";
        $sites = (int) ($connection->query('SELECT COUNT(*) AS N FROM b_lang')->fetch()['N'] ?? 0);
        $where[] = $sites <= 1 ? "({$site} OR SITE_ID IS NULL OR SITE_ID = '')" : $site;
        if ($severity !== '') {
            $where[] = "SEVERITY = '" . $helper->forSql(mb_strtoupper($severity)) . "'";
        }
        if ($module !== '') {
            $where[] = "MODULE_ID = '" . $helper->forSql($module) . "'";
        }
        if ($type !== '') {
            $where[] = "AUDIT_TYPE_ID = '" . $helper->forSql($type) . "'";
        }
        $summary = [];
        $rows = $connection->query('SELECT SEVERITY, MODULE_ID, AUDIT_TYPE_ID, COUNT(*) AS N, MAX(TIMESTAMP_X) AS T FROM b_event_log WHERE ' . implode(' AND ', $where) . ' GROUP BY SEVERITY, MODULE_ID, AUDIT_TYPE_ID ORDER BY N DESC LIMIT 30');
        while ($row = $rows->fetch()) {
            $summary[] = ['severity' => (string) $row['SEVERITY'], 'module' => (string) $row['MODULE_ID'], 'type' => (string) $row['AUDIT_TYPE_ID'], 'count' => (int) $row['N'], 'last' => self::time($row['T'])];
        }
        $items = [];
        $rows = $connection->query('SELECT TIMESTAMP_X, SEVERITY, AUDIT_TYPE_ID, MODULE_ID, ITEM_ID, REQUEST_URI, SITE_ID, USER_ID, DESCRIPTION FROM b_event_log WHERE ' . implode(' AND ', $where) . ' ORDER BY ID DESC LIMIT ' . $limit);
        while ($row = $rows->fetch()) {
            $items[] = [
                'time' => self::time($row['TIMESTAMP_X']),
                'severity' => (string) $row['SEVERITY'],
                'type' => (string) $row['AUDIT_TYPE_ID'],
                'module' => (string) $row['MODULE_ID'],
                'item' => self::mask((string) $row['ITEM_ID']),
                'page' => (string) parse_url((string) $row['REQUEST_URI'], PHP_URL_PATH),
                'site' => (string) $row['SITE_ID'],
                'by_user' => (int) $row['USER_ID'] > 0,
                'text' => self::mask(mb_substr(strip_tags((string) $row['DESCRIPTION']), 0, 500)),
            ];
        }
        return ['period_days' => $days, 'summary' => $summary, 'items' => $items, 'note' => 'Адреса посетителей, браузеры и номера пользователей не показываются; почта и телефоны в текстах скрыты.'];
    }

    /** Агенты Битрикса: зависшие, с повторами, просроченные. */
    public static function agents(): array
    {
        $now = time();
        $rows = Application::getConnection()->query('SELECT ID, MODULE_ID, NAME, ACTIVE, LAST_EXEC, NEXT_EXEC, DATE_CHECK, AGENT_INTERVAL, IS_PERIOD, RUNNING, RETRY_COUNT FROM b_agent ORDER BY NEXT_EXEC ASC LIMIT 500');
        $problems = [];
        $total = 0;
        $active = 0;
        while ($row = $rows->fetch()) {
            $total++;
            $active += $row['ACTIVE'] === 'Y' ? 1 : 0;
            $next = $row['NEXT_EXEC'] ? strtotime((string) $row['NEXT_EXEC']) : 0;
            $issues = [];
            if ($row['RUNNING'] === 'Y' && $row['DATE_CHECK'] && strtotime((string) $row['DATE_CHECK']) < $now - 3600) {
                $issues[] = 'помечен «выполняется» больше часа — похоже, завис';
            }
            if ((int) $row['RETRY_COUNT'] > 0) {
                $issues[] = 'повторов после ошибки: ' . (int) $row['RETRY_COUNT'];
            }
            if ($row['ACTIVE'] === 'Y' && $next > 0 && $next < $now - 6 * 3600) {
                $issues[] = 'должен был запуститься больше шести часов назад';
            }
            if ($issues) {
                $problems[] = ['id' => (int) $row['ID'], 'module' => (string) $row['MODULE_ID'], 'agent' => mb_substr((string) $row['NAME'], 0, 150), 'last_run' => self::time($row['LAST_EXEC']), 'next_run' => self::time($row['NEXT_EXEC']), 'interval_sec' => (int) $row['AGENT_INTERVAL'], 'issues' => $issues];
            }
        }
        $cron = \Bitrix\Main\Config\Option::get('main', 'agents_use_crontab', 'N') === 'Y' || (defined('BX_CRONTAB_SUPPORT') && BX_CRONTAB_SUPPORT === true);
        return [
            'agents_total' => $total,
            'active' => $active,
            'run_by' => $cron ? 'cron' : 'хиты посетителей',
            'problems' => array_slice($problems, 0, 50),
            'note' => 'Перезапускать и менять агентов шлюз не умеет: это делает человек в «Настройки» → «Инструменты» → «Агенты».' . ($cron ? '' : ' Агенты запускаются на хитах посетителей: ночью и на тихом сайте они опаздывают — лучше перевести их на cron.'),
        ];
    }

    /** Службы доставки и платёжные системы: названия, включённость, ограничения. Настройки — никогда. */
    public static function deliveryAndPayment(): array
    {
        if (!Loader::includeModule('sale')) {
            throw new ToolError('На сайте нет модуля «Интернет-магазин».');
        }
        $restrictions = [];
        $otherSite = [];
        foreach (\Bitrix\Sale\Internals\ServiceRestrictionTable::getList(['select' => ['SERVICE_ID', 'SERVICE_TYPE', 'CLASS_NAME', 'PARAMS']])->fetchAll() as $row) {
            $class = (string) $row['CLASS_NAME'];
            $short = substr($class, (int) strrpos($class, '\\') + 1);
            $params = (array) $row['PARAMS'];
            $text = $short;
            if (isset($params['MIN_VALUE']) || isset($params['MAX_VALUE'])) {
                $text .= ' от ' . ($params['MIN_VALUE'] ?? '—') . ' до ' . ($params['MAX_VALUE'] ?? '—');
            }
            $restrictions[(int) $row['SERVICE_TYPE']][(int) $row['SERVICE_ID']][] = $text;
            // служба, ограниченная другими сайтами, к сайту шлюза не относится
            if (preg_match('/Site$/', $short) && isset($params['SITE_ID']) && !in_array(Config::siteId(), (array) $params['SITE_ID'], true)) {
                $otherSite[(int) $row['SERVICE_TYPE']][(int) $row['SERVICE_ID']] = true;
            }
        }
        $deliveries = [];
        foreach (\Bitrix\Sale\Delivery\Services\Table::getList(['select' => ['ID', 'PARENT_ID', 'NAME', 'ACTIVE', 'CLASS_NAME', 'SORT', 'DESCRIPTION'], 'order' => ['SORT' => 'ASC', 'ID' => 'ASC']])->fetchAll() as $row) {
            if (isset($otherSite[0][(int) $row['ID']]) || isset($otherSite[0][(int) $row['PARENT_ID']])) {
                continue;
            }
            $class = (string) $row['CLASS_NAME'];
            $deliveries[] = [
                'id' => (int) $row['ID'], 'parent_id' => (int) $row['PARENT_ID'], 'name' => (string) $row['NAME'], 'active' => $row['ACTIVE'] === 'Y',
                'handler' => substr($class, (int) strrpos($class, '\\') + 1), 'description' => mb_substr(trim(strip_tags((string) $row['DESCRIPTION'])), 0, 200),
                'restrictions' => $restrictions[0][(int) $row['ID']] ?? [],
            ];
        }
        $payments = [];
        foreach (\Bitrix\Sale\Internals\PaySystemActionTable::getList(['select' => ['ID', 'NAME', 'ACTIVE', 'ACTION_FILE', 'SORT', 'IS_CASH', 'DESCRIPTION'], 'order' => ['SORT' => 'ASC', 'ID' => 'ASC']])->fetchAll() as $row) {
            if (isset($otherSite[1][(int) $row['ID']])) {
                continue;
            }
            $payments[] = [
                'id' => (int) $row['ID'], 'name' => (string) $row['NAME'], 'active' => $row['ACTIVE'] === 'Y', 'handler' => (string) $row['ACTION_FILE'],
                'cash' => $row['IS_CASH'] === 'Y', 'description' => mb_substr(trim(strip_tags((string) $row['DESCRIPTION'])), 0, 200),
                'restrictions' => $restrictions[1][(int) $row['ID']] ?? [],
            ];
        }
        return ['deliveries' => $deliveries, 'payments' => $payments, 'note' => 'Настройки служб (ключи, пароли, договоры) шлюз не показывает и не меняет. Стоимость доставки по направлениям смотрите в заказах (export_orders) или в админке.'];
    }

    /** robots.txt сайта шлюза и карты сайта модуля SEO. */
    public static function robots(): array
    {
        $root = Includes::siteRoot();
        $robots = is_file($root . '/robots.txt') ? (string) file_get_contents($root . '/robots.txt', false, null, 0, 32768) : '';
        $result = ['robots_txt' => $robots !== '' ? $robots : null, 'sitemaps' => [], 'warnings' => []];
        if ($robots === '') {
            $result['warnings'][] = 'robots.txt в корне сайта нет.';
        } else {
            if (!preg_match('/^\s*sitemap\s*:/mi', $robots)) {
                $result['warnings'][] = 'В robots.txt нет строки Sitemap.';
            }
            if (preg_match('/^\s*disallow\s*:\s*\/\s*$/mi', $robots)) {
                $result['warnings'][] = 'В robots.txt есть «Disallow: /» — сайт может быть закрыт от индексации целиком.';
            }
        }
        foreach (Sitemaps::list() as $map) {
            $result['sitemaps'][] = $map;
            if ($map['last_run'] !== '' && strtotime($map['last_run']) < time() - 30 * 86400) {
                $result['warnings'][] = 'Карта сайта «' . $map['name'] . '» пересобиралась больше месяца назад.';
            }
        }
        $result['note'] = 'Только чтение. robots.txt и настройки карт сайта меняет человек: «Маркетинг» → «Поисковая оптимизация». Пересобрать карту — sitemap_rebuild, если ключу это разрешено.';
        return $result;
    }

    /** Что посетители ищут на сайте: частые запросы и запросы без результатов. */
    public static function searchPhrases(int $days, int $limit): array
    {
        $connection = Application::getConnection();
        if (!$connection->isTableExists('b_search_phrase')) {
            throw new ToolError('Статистики поиска нет: модуль «Поиск» не установлен или не сохраняет фразы.');
        }
        $helper = $connection->getSqlHelper();
        $since = $helper->convertToDbDateTime(DateTime::createFromTimestamp(time() - $days * 86400));
        $site = "'" . $helper->forSql(Config::siteId()) . "'";
        $collect = static function (string $extra) use ($connection, $since, $site, $limit): array {
            $list = [];
            $rows = $connection->query("SELECT PHRASE, COUNT(*) AS N, MIN(RESULT_COUNT) AS RMIN, MAX(RESULT_COUNT) AS RMAX FROM b_search_phrase WHERE TIMESTAMP_X > {$since} AND SITE_ID = {$site} AND PHRASE <> ''{$extra} GROUP BY PHRASE ORDER BY N DESC LIMIT " . ($limit * 2));
            while ($row = $rows->fetch()) {
                $phrase = trim((string) $row['PHRASE']);
                // фразы, похожие на контакты, не отдаём
                if (preg_match('/@|\d{6,}|\+?\d[\d\s\-()]{8,}\d/u', $phrase)) {
                    continue;
                }
                $list[] = ['phrase' => mb_substr($phrase, 0, 100), 'searches' => (int) $row['N'], 'results' => (int) $row['RMAX']];
                if (count($list) >= $limit) {
                    break;
                }
            }
            return $list;
        };
        $total = (int) ($connection->query("SELECT COUNT(*) AS N FROM b_search_phrase WHERE TIMESTAMP_X > {$since} AND SITE_ID = {$site}")->fetch()['N'] ?? 0);
        return [
            'period_days' => $days,
            'searches_total' => $total,
            'top' => $collect(''),
            'not_found' => $collect(' AND RESULT_COUNT = 0'),
            'note' => 'not_found — чего нет на сайте или что поиск не понимает: темы для статей, кандидаты в ассортимент, синонимы. Фразы, похожие на телефоны и почту, скрыты.',
        ];
    }

    /** Веб-формы: формы и число заявок по статусам. Содержимое заявок — никогда. */
    public static function forms(int $days): array
    {
        if (!Loader::includeModule('form')) {
            throw new ToolError('На сайте нет модуля «Веб-формы».');
        }
        $connection = Application::getConnection();
        $since = $connection->getSqlHelper()->convertToDbDateTime(DateTime::createFromTimestamp(time() - $days * 86400));
        // только формы сайта шлюза
        $siteForms = "FORM_ID IN (SELECT FORM_ID FROM b_form_2_site WHERE SITE_ID = '" . $connection->getSqlHelper()->forSql(Config::siteId()) . "')";
        $statuses = [];
        foreach ($connection->query('SELECT ID, TITLE FROM b_form_status WHERE ' . $siteForms)->fetchAll() as $row) {
            $statuses[(int) $row['ID']] = (string) $row['TITLE'];
        }
        $counts = [];
        foreach ($connection->query("SELECT FORM_ID, STATUS_ID, COUNT(*) AS N, MAX(DATE_CREATE) AS T FROM b_form_result WHERE DATE_CREATE > {$since} AND {$siteForms} GROUP BY FORM_ID, STATUS_ID")->fetchAll() as $row) {
            $counts[(int) $row['FORM_ID']][] = ['status' => $statuses[(int) $row['STATUS_ID']] ?? (string) $row['STATUS_ID'], 'results' => (int) $row['N'], 'last' => self::time($row['T'])];
        }
        $forms = [];
        foreach ($connection->query('SELECT ID, NAME, SID FROM b_form WHERE ID IN (SELECT FORM_ID FROM b_form_2_site WHERE SITE_ID = \'' . $connection->getSqlHelper()->forSql(Config::siteId()) . '\') ORDER BY C_SORT, ID')->fetchAll() as $row) {
            $id = (int) $row['ID'];
            $forms[] = ['id' => $id, 'name' => (string) $row['NAME'], 'code' => (string) $row['SID'], 'results_by_status' => $counts[$id] ?? [], 'results_total' => array_sum(array_column($counts[$id] ?? [], 'results'))];
        }
        return ['period_days' => $days, 'forms' => $forms, 'note' => 'Только число заявок: ответы посетителей (имена, телефоны, почта, тексты) шлюз не отдаёт.'];
    }

    /** Почта, телефоны и адреса — скрыть. */
    public static function mask(string $text): string
    {
        // всё, что похоже на пароль, ключ или токен
        $text = (string) preg_replace('/\b(pass(word)?|passwd|pwd|token|secret|api[_\-]?key|key|auth(orization)?|bearer|sessid|PHPSESSID)\b(\s*[=:]\s*|\s+)["\']?[^\s"\'&,;]{4,}/iu', '$1=[скрыто]', $text);
        $text = (string) preg_replace('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/u', '[почта]', $text);
        $text = (string) preg_replace('/\+?\d[\d\s\-()]{8,}\d/u', '[телефон]', $text);
        return (string) preg_replace('/\b(\d{1,3}\.\d{1,3}\.\d{1,3})\.\d{1,3}\b/', '$1.x', $text);
    }

    private static function time($value): string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i');
        }
        $value = trim((string) $value);
        return $value === '' ? '' : date('Y-m-d H:i', (int) strtotime($value));
    }
}

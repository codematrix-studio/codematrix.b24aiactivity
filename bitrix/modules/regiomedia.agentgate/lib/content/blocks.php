<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Loader;
use Bitrix\Main\Web\HttpClient;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\BlockTable;

/**
 * Библиотека блоков темы.
 *
 * Источники, по убыванию точности:
 *  1. страница оформления на сайте (Аспро, Сотбит, INTEC ставят её с демоданными)
 *     и страницы-образцы владельца — разбираются по заголовкам;
 *  2. готовый набор модуля для известной темы — если страниц оформления нет;
 *  3. повторяющиеся куски разметки в текстах сайта.
 * Разрешения и описания владельца при повторном поиске сохраняются.
 */
final class Blocks
{
    /**
     * Где темы держат страницы оформления. Проверяются все адреса, не только своей
     * темы: так находятся и решения, которых нет в списке семейств.
     */
    public const KNOWN_PAGES = [
        '/info/more/typograpy/', '/info/more/elements/', '/info/more/buttons/', // Аспро
        '/about/ui/typography/', '/about/ui/elements/', '/about/ui/buttons/',  // Сотбит
        '/help/features/',                                                     // INTEC
    ];

    /** Семейства тем по коду шаблона сайта: для готового набора и подписи в админке. */
    public const FAMILIES = [
        'aspro' => '/^aspro[-_](premier|lite|allcorp3)/i',
        'aspro_old' => '/^aspro[-_](max|next)/i',
        'sotbit' => '/^sotbit/i',
        'intec' => '/^(intec|universe|kosmos)/i',
    ];

    /** Заголовки, после которых на страницах оформления начинается служебная часть. */
    private const STOP_TITLES = '/(другие решения|установите|покупателям|подпишитесь|политик)/iu';

    /** Признаки блоков, которым нужны скрипты темы. */
    private const SCRIPT_MARKS = '/data-(bs-)?toggle|data-fancybox|owl-|swiper|slick|fancybox|carousel|nav-tabs|tab-pane|collapse/i';

    private const MAX_SAMPLE = 8000;

    /** Код шаблона сайта шлюза. */
    public static function template(): string
    {
        $row = \Bitrix\Main\SiteTemplateTable::getList([
            'select' => ['TEMPLATE'],
            'filter' => ['=SITE_ID' => Config::siteId(), '=CONDITION' => ''],
            'order' => ['SORT' => 'ASC'],
            'limit' => 1,
        ])->fetch();
        return (string) ($row['TEMPLATE'] ?? '');
    }

    /** Семейство темы: выбранное владельцем, иначе по коду шаблона. Пусто — не распознано. */
    public static function family(): string
    {
        $chosen = Config::get('blocks_family', 'auto');
        if ($chosen !== 'auto') {
            return isset(self::FAMILIES[$chosen]) ? $chosen : '';
        }
        $template = self::template();
        foreach (self::FAMILIES as $family => $pattern) {
            if (preg_match($pattern, $template)) {
                return $family;
            }
        }
        return '';
    }

    /**
     * Найти блоки во всех источниках и обновить библиотеку.
     *
     * @return array{pages:array<string, int>, bundle:int, texts:int, total:int}
     */
    public static function discover(): array
    {
        $report = ['pages' => [], 'bundle' => 0, 'texts' => 0, 'total' => 0];
        $found = [];
        $pages = array_merge(self::KNOWN_PAGES, self::ownerPages());
        foreach (array_unique($pages) as $path) {
            $html = self::fetch($path);
            $blocks = $html !== '' ? self::parsePage($html, $path) : [];
            if ($blocks) {
                $report['pages'][$path] = count($blocks);
                $found = array_merge($found, $blocks);
            }
        }
        // нашлась страница оформления — готовый набор больше не нужен: снимаем из него то, что владелец не разрешал
        if ($found) {
            foreach (BlockTable::getList(['select' => ['ID'], 'filter' => ['=SOURCE' => BlockTable::SOURCE_BUNDLE, '!=ALLOWED' => 'Y']])->fetchAll() as $row) {
                BlockTable::delete($row['ID']);
            }
        }
        // описания «когда уместно» из готового набора — и блокам со страницы оформления
        $notes = array_column(self::bundle(self::family()), 'note', 'name');
        foreach ($found as &$block) {
            $block['note'] = $notes[$block['name']] ?? '';
        }
        unset($block);
        // страниц оформления нет (демоданные удалены) — готовый набор для известной темы
        if (!$found) {
            $bundle = self::bundle(self::family());
            $report['bundle'] = count($bundle);
            $found = array_merge($found, $bundle);
        }
        $texts = self::mineTexts();
        $report['texts'] = count($texts);
        $found = array_merge($found, $texts);

        // один и тот же блок из разных источников — по набору классов
        $seen = [];
        foreach ($found as $block) {
            $signature = $block['classes'];
            if ($signature === '' || isset($seen[$signature])) {
                continue;
            }
            $seen[$signature] = true;
            self::upsert($block);
            $report['total']++;
        }
        return $report;
    }

    /** Страницы-образцы, которые указал владелец. @return string[] */
    public static function ownerPages(): array
    {
        $pages = [];
        foreach (preg_split('/[\s,;]+/', Config::get('blocks_pages'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $path) {
            $path = '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');
            if ($path !== '/') {
                $pages[] = $path;
            }
        }
        return $pages;
    }

    /**
     * Блоки страницы оформления: заголовок — название, разметка до следующего
     * заголовка — образец. Без форм, скриптов и слишком больших кусков.
     *
     * @return array<int, array{code:string, name:string, source:string, from:string, html:string, classes:string, scripts:bool}>
     */
    public static function parsePage(string $html, string $from): array
    {
        $start = stripos($html, '<h1');
        if ($start === false) {
            return [];
        }
        $end = stripos($html, '<footer', $start);
        $content = substr($html, $start, $end !== false ? $end - $start : null);
        if (!preg_match_all('/<h([2-6])\b[^>]*>(.*?)<\/h\1>/is', $content, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $blocks = [];
        $count = count($m[0]);
        for ($i = 0; $i < $count; $i++) {
            $title = self::text($m[2][$i][0]);
            if ($title === '') {
                continue;
            }
            if (preg_match(self::STOP_TITLES, $title)) {
                break;
            }
            $from0 = $m[0][$i][1] + strlen($m[0][$i][0]);
            $to = $i + 1 < $count ? $m[0][$i + 1][1] : strlen($content);
            $sample = self::clean(substr($content, $from0, $to - $from0));
            if ($sample === null) {
                continue;
            }
            $blocks[] = self::block(BlockTable::SOURCE_PAGE, $title, $sample, $from);
        }
        return $blocks;
    }

    /**
     * Повторяющиеся блоки в текстах сайта: элемент с классами, который встречается
     * хотя бы в двух текстах.
     */
    public static function mineTexts(): array
    {
        if (!Loader::includeModule('iblock')) {
            return [];
        }
        $candidates = [];
        foreach (array_keys(Schema::iblocks()) as $iblockId) {
            $rows = \CIBlockElement::GetList(['TIMESTAMP_X' => 'DESC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y', 'DETAIL_TEXT_TYPE' => 'html', '!DETAIL_TEXT' => false, 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => 40], ['ID', 'IBLOCK_ID', 'NAME', 'DETAIL_TEXT', 'DETAIL_PAGE_URL']);
            while ($row = $rows->GetNext()) {
                $root = self::dom((string) $row['~DETAIL_TEXT']);
                if ($root === null) {
                    continue;
                }
                $inText = [];
                foreach ($root->childNodes as $node) {
                    if (!$node instanceof \DOMElement || !in_array(strtolower($node->nodeName), ['div', 'ul', 'ol', 'table', 'blockquote', 'dl', 'section', 'figure'], true)) {
                        continue;
                    }
                    $class = trim((string) preg_replace('/\s+/', ' ', $node->getAttribute('class')));
                    if ($class === '') {
                        continue;
                    }
                    $signature = strtolower($node->nodeName) . '.' . $class;
                    if (isset($inText[$signature])) {
                        continue;
                    }
                    $inText[$signature] = true;
                    if (!isset($candidates[$signature])) {
                        $candidates[$signature] = ['texts' => 0, 'html' => $root->ownerDocument->saveHTML($node), 'from' => (string) $row['~DETAIL_PAGE_URL'], 'name' => (string) $row['~NAME']];
                    }
                    $candidates[$signature]['texts']++;
                }
            }
        }
        $blocks = [];
        foreach ($candidates as $signature => $candidate) {
            if ($candidate['texts'] < 2) {
                continue;
            }
            $sample = self::clean($candidate['html']);
            if ($sample === null) {
                continue;
            }
            $blocks[] = self::block(BlockTable::SOURCE_TEXTS, $signature . ' — встречается в текстах: ' . $candidate['texts'], $sample, $candidate['from']);
        }
        return $blocks;
    }

    /** Готовый набор модуля для семейства тем. */
    public static function bundle(string $family): array
    {
        $file = dirname(__DIR__, 2) . '/install/blocks/' . preg_replace('/[^a-z_]/', '', $family) . '.json';
        if ($family === '' || !is_file($file)) {
            return [];
        }
        $blocks = [];
        foreach ((array) json_decode((string) file_get_contents($file), true) as $item) {
            $sample = self::clean((string) ($item['html'] ?? ''));
            if ($sample !== null) {
                $block = self::block(BlockTable::SOURCE_BUNDLE, (string) $item['name'], $sample, '');
                $block['note'] = (string) ($item['note'] ?? '');
                $blocks[] = $block;
            }
        }
        return $blocks;
    }

    // ---------- библиотека ----------

    /** @return array<int, array> блоки, разрешённые агенту (или все) */
    public static function list(bool $allowedOnly): array
    {
        $filter = $allowedOnly ? ['=ALLOWED' => 'Y'] : [];
        return BlockTable::getList(['filter' => $filter, 'order' => ['SORT' => 'ASC', 'ID' => 'ASC']])->fetchAll();
    }

    public static function get(string $code): ?array
    {
        $row = BlockTable::getList(['filter' => ['=CODE' => $code]])->fetch();
        return $row ?: null;
    }

    /** Классы разрешённых и запрещённых блоков: для проверки записи. @return array{allowed:array<string,bool>, denied:array<string,string>} */
    public static function classIndex(): array
    {
        static $index = null;
        if ($index !== null) {
            return $index;
        }
        $index = ['allowed' => [], 'denied' => []];
        try {
            foreach (self::list(false) as $row) {
                foreach (preg_split('/\s+/', trim((string) $row['CLASSES'])) ?: [] as $class) {
                    if ($class === '') {
                        continue;
                    }
                    if ($row['ALLOWED'] === 'Y') {
                        $index['allowed'][$class] = true;
                    } elseif (!isset($index['denied'][$class])) {
                        $index['denied'][$class] = (string) $row['NAME'];
                    }
                }
            }
        } catch (\Throwable $e) {
            // таблицы ещё нет (модуль обновлён без неё): библиотека просто пуста
        }
        foreach (array_keys($index['allowed']) as $class) {
            unset($index['denied'][$class]);
        }
        return $index;
    }

    private static function upsert(array $block): void
    {
        $existing = BlockTable::getList(['filter' => ['=CODE' => $block['code']]])->fetch();
        $fields = [
            'NAME' => mb_substr($block['name'], 0, 255),
            'SOURCE' => $block['source'],
            'FROM_URL' => mb_substr($block['from'], 0, 255),
            'HTML' => $block['html'],
            'CLASSES' => $block['classes'],
            'SCRIPTS' => $block['scripts'] ? 'Y' : 'N',
            'UPDATED_AT' => new \Bitrix\Main\Type\DateTime(),
        ];
        if ($existing) {
            // разрешение и описание владельца не трогаем
            BlockTable::update($existing['ID'], $fields);
        } else {
            BlockTable::add($fields + ['CODE' => $block['code'], 'ALLOWED' => 'N', 'NOTE' => (string) ($block['note'] ?? '')]);
        }
    }

    // ---------- разметка ----------

    private static function block(string $source, string $name, string $html, string $from): array
    {
        $classes = [];
        if (preg_match_all('/\sclass\s*=\s*"([^"]*)"/i', $html, $m)) {
            foreach ($m[1] as $list) {
                foreach (preg_split('/\s+/', trim($list)) ?: [] as $class) {
                    if ($class !== '') {
                        $classes[$class] = true;
                    }
                }
            }
        }
        $classList = implode(' ', array_keys($classes));
        return [
            'code' => $source . '-' . substr(md5($classList !== '' ? $classList : $html), 0, 10),
            'name' => $name,
            'source' => $source,
            'from' => $from,
            'html' => $html,
            'classes' => $classList,
            'scripts' => (bool) preg_match(self::SCRIPT_MARKS, $html),
        ];
    }

    /**
     * Образец, годный агенту: теги сбалансированы, без скриптов, обработчиков,
     * форм. Null — образец не годится (пустой, слишком большой, это форма).
     */
    private static function clean(string $html): ?string
    {
        $root = self::dom($html);
        if ($root === null) {
            return null;
        }
        $xpath = new \DOMXPath($root->ownerDocument);
        foreach (['script', 'style', 'noscript', 'iframe', 'link', 'meta'] as $tag) {
            foreach (iterator_to_array($root->getElementsByTagName($tag)) as $node) {
                $node->parentNode->removeChild($node);
            }
        }
        if ($xpath->query('.//form|.//input|.//select|.//textarea|.//button', $root)->length > 0) {
            return null; // формы и кнопки-элементы форм запрещены правами на код
        }
        foreach ($xpath->query('.//@*', $root) ?: [] as $attribute) {
            /** @var \DOMAttr $attribute */
            if (preg_match('/^on/i', $attribute->nodeName) || preg_match('/^\s*javascript:/i', $attribute->nodeValue)) {
                $attribute->ownerElement->removeAttribute($attribute->nodeName);
            }
        }
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $root->ownerDocument->saveHTML($child);
        }
        $out = trim((string) preg_replace("/\n\s*\n+/", "\n", $out));
        $hasStructure = (bool) $xpath->query('.//*[@class]|.//ul|.//ol|.//table|.//blockquote|.//dl', $root)->length;
        if ($out === '' || !$hasStructure || strlen($out) > self::MAX_SAMPLE) {
            return null;
        }
        return $out;
    }

    private static function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function dom(string $html): ?\DOMElement
    {
        if (trim($html) === '') {
            return null;
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $loaded = @$document->loadHTML('<?xml encoding="UTF-8"><html><body><div>' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;
        $root = $body ? $body->firstChild : null;
        return $root instanceof \DOMElement ? $root : null;
    }

    /** Страница своего сайта по публичному адресу. */
    private static function fetch(string $path): string
    {
        $http = new HttpClient(['redirect' => false, 'socketTimeout' => 10, 'streamTimeout' => 20, 'bodyLengthMax' => 4 * 1024 * 1024]);
        $http->setHeader('User-Agent', 'OverplanAgentGate/' . Config::version() . ' (blocks)');
        $site = Config::trustedUrl();
        if ($site === '' || !$http->query('GET', $site . $path) || (int) $http->getStatus() !== 200) {
            return '';
        }
        return (string) $http->getResult();
    }
}

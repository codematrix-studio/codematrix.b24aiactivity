<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Regiomedia\AgentGate\Access\Key;

/**
 * Что можно в тексте страницы. Запрещённое не вырезается молча: шлюз называет
 * проблему, а агент исправляет текст сам.
 *
 * Права на код в тексте раздельные (ключ, раздел «Код в тексте»): встраивания с
 * разрешённых сайтов, подключаемые скрипты с разрешённых адресов, скрипты прямо
 * в тексте и обработчики событий, формы. Код PHP запрещён всегда.
 *
 * Код, который уже был в тексте до правки (например, форма Битрикс24, вставленная
 * человеком), проверку проходит: агент его не добавлял, а без этого не смог бы
 * поправить ни слова на такой странице. Проверяется только новое.
 */
final class Sanitizer
{
    /**
     * @param string $current текст поля до правки: код, который в нём уже есть, не проверяется
     * @return string[] найденные проблемы; пусто — текст годится
     */
    public static function problems(string $html, Key $key, string $current = ''): array
    {
        $problems = [];
        if (preg_match('/<\?(php|=|\s)/i', $html)) {
            $problems[] = 'в тексте есть код PHP («<?»): он недопустим';
        }
        $rights = $key->codeRights();
        $old = self::normal($current);
        $isNew = static fn(string $snippet): bool => $old === '' || strpos($old, self::normal($snippet)) === false;

        // встраивания: <iframe src> только с разрешённых сайтов
        if (preg_match_all('/<\s*iframe\b([^>]*)>/i', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                if (!$isNew($match[0])) {
                    continue;
                }
                $host = self::srcHost($match[1]);
                if (!$rights['embeds']) {
                    $problems[] = 'в тексте есть встраивание <iframe>' . ($host !== '' ? ' с ' . $host : '') . ': этому ключу встраивания не разрешены';
                } elseif (!self::hostAllowed($host, $rights['embed_hosts'])) {
                    $problems[] = 'встраивание с ' . ($host !== '' ? $host : 'адреса без домена') . ' не разрешено: можно с ' . implode(', ', $rights['embed_hosts']);
                }
            }
        }
        // скрипты: подключаемые — с разрешённых адресов, прямо в тексте — отдельным правом
        if (preg_match_all('/<\s*script\b([^>]*)>(.*?)<\s*\/\s*script\s*>|<\s*script\b([^>]*)>/is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                if (!$isNew($match[0])) {
                    continue;
                }
                $attributes = ($match[1] ?? '') !== '' ? $match[1] : ($match[3] ?? '');
                $host = self::srcHost($attributes);
                if ($host === '' && !preg_match('/\ssrc\s*=/i', ' ' . $attributes)) {
                    if (!$rights['inline_js']) {
                        $problems[] = 'в тексте есть скрипт прямо в коде (<script> без src): этому ключу такое не разрешено';
                    }
                } elseif (!$rights['scripts']) {
                    $problems[] = 'в тексте есть подключаемый скрипт' . ($host !== '' ? ' с ' . $host : '') . ': этому ключу скрипты не разрешены';
                } elseif (!self::hostAllowed($host, $rights['script_hosts'])) {
                    $problems[] = 'скрипт с ' . ($host !== '' ? $host : 'адреса без домена') . ' не разрешён: можно с ' . ($rights['script_hosts'] ? implode(', ', $rights['script_hosts']) : 'никаких адресов — список пуст');
                }
            }
        }
        if (!$rights['inline_js']) {
            [$handlers, $schemes] = self::activeAttributes($html, $isNew, $current);
            if ($handlers) {
                $problems[] = 'в тексте есть обработчики событий или вложенные документы в тегах (' . implode(', ', array_unique($handlers)) . '): этому ключу такое не разрешено';
            }
            if ($schemes) {
                $problems[] = 'в тексте есть ссылки со схемой javascript:, vbscript: или data:text/html: этому ключу такое не разрешено';
            }
        }
        if (!$rights['forms'] && self::newTag('/<\s*(form|input|button|textarea|select)\b[^>]*>/i', $html, $isNew)) {
            $problems[] = 'в тексте есть элементы форм: этому ключу формы не разрешены';
        }
        // всё прочее, чем можно протащить чужое на страницу, — только при полном доступе прежних версий
        if (!$rights['legacy_all']) {
            if (self::newTag('/<\s*(object|embed|applet|frame|frameset|portal)\b[^>]*>/i', $html, $isNew)) {
                $problems[] = 'в тексте есть тег <object>, <embed>, <frame> или <portal>: используйте <iframe> с разрешённого сайта';
            }
            if (self::newTag('/<\s*(meta|link|base)\b[^>]*>/i', $html, $isNew)) {
                $problems[] = 'в тексте есть теги <meta>, <link> или <base>: они недопустимы в тексте страницы';
            }
        }
        return $problems;
    }

    /** Атрибуты, которые ссылаются на адрес: в них ищем исполняемые схемы. */
    private const URL_ATTRIBUTES = 'href|src|action|formaction|xlink:href|data|poster|background|srcdoc';

    /**
     * Обработчики событий и исполняемые ссылки в новых тегах. Разбор — по правилам браузера,
     * а не «как удобно»: разделителем атрибутов бывает и «/» (<svg/onload=…>), а значение
     * ссылки сначала раскрывается из сущностей HTML5 (jav&#x61;script&colon;) и очищается
     * от пробелов и переводов строки, которые браузер внутри схемы пропускает.
     *
     * @return array{0:string[], 1:bool} имена обработчиков; есть ли исполняемая ссылка
     */
    private static function activeAttributes(string $html, callable $isNew, string $current = ''): array
    {
        $handlers = [];
        $scheme = false;
        // второй разбор — деревом документа: ловит то, что браузер увидит, а регулярное выражение нет
        [$domHandlers, $domScheme] = self::domActive($html, $current);
        array_push($handlers, ...$domHandlers);
        $scheme = $domScheme;
        // тег кончается на «>» вне кавычек: <a title=">" href="javascript:…"> — один тег, а не два
        if (!preg_match_all('/<[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $tags)) {
            return [$handlers, $scheme];
        }
        foreach ($tags[0] as $tag) {
            if (!$isNew($tag)) {
                continue;
            }
            if (preg_match_all('/[\s\/"\'](on[a-z]+)\s*=/i', $tag, $m)) {
                array_push($handlers, ...array_map('strtolower', $m[1]));
            }
            // srcdoc — целый документ прямо в атрибуте: браузер исполнит его скрипты, а src не посмотрит
            if (preg_match('/[\s\/"\']srcdoc\s*=/i', $tag)) {
                $handlers[] = 'srcdoc';
            }
            if (preg_match_all('/[\s\/"\'](?:' . self::URL_ATTRIBUTES . ')\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', $tag, $m)) {
                foreach ($m[1] as $raw) {
                    $value = html_entity_decode(trim($raw, '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $value = mb_strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $value));
                    if (preg_match('/^(javascript|vbscript|data:text\/html)/', $value)) {
                        $scheme = true;
                    }
                }
            }
        }
        return [$handlers, $scheme];
    }

    /**
     * Обработчики и исполняемые ссылки по дереву документа. Новыми считаются атрибуты,
     * которых в прежнем тексте не было: сравниваются тройки «тег, атрибут, значение».
     *
     * @return array{0:string[], 1:bool}
     */
    private static function domActive(string $html, string $current): array
    {
        $handlers = [];
        $scheme = false;
        if (stripos($html, '<') === false) {
            return [$handlers, $scheme];
        }
        $old = [];
        if ($current !== '' && stripos($current, '<') !== false) {
            foreach (self::domAttributes($current) as [$tag, $name, $value]) {
                $old[$tag . '|' . $name . '|' . trim($value)] = true;
            }
        }
        foreach (self::domAttributes($html) as [$tag, $name, $value]) {
            if (isset($old[$tag . '|' . $name . '|' . trim($value)])) {
                continue; // такой атрибут уже был в тексте до правки
            }
            if ((strlen($name) > 2 && strncmp($name, 'on', 2) === 0) || $name === 'srcdoc') {
                $handlers[] = $name;
            }
            if (in_array($name, explode('|', self::URL_ATTRIBUTES), true)) {
                $clean = mb_strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (preg_match('/^(javascript|vbscript|data:text\/html)/', $clean)) {
                    $scheme = true;
                }
            }
        }
        return [$handlers, $scheme];
    }

    // граница тега — по правилам браузера, а не по первой угловой скобке
    /** @return array<int, array{0:string, 1:string, 2:string}> тег, атрибут, значение */
    private static function domAttributes(string $html): array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $result = [];
        foreach ($dom->getElementsByTagName('*') as $element) {
            if (!$element->attributes || !$element->attributes->length) {
                continue;
            }
            foreach ($element->attributes as $attribute) {
                $result[] = [strtolower($element->nodeName), strtolower($attribute->nodeName), (string) $attribute->nodeValue];
            }
        }
        return $result;
    }

    /** Есть ли в тексте такой тег, которого не было в прежнем тексте. */
    private static function newTag(string $pattern, string $html, callable $isNew): bool
    {
        if (!preg_match_all($pattern, $html, $m)) {
            return false;
        }
        foreach ($m[0] as $tag) {
            if ($isNew($tag)) {
                return true;
            }
        }
        return false;
    }

    /** Для сравнения с прежним текстом: пробелы схлопнуты, кавычки одинаковые. */
    private static function normal(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("'", '"', $html)));
    }

    /** Домен из src="…"; пусто — адреса нет или он относительный. */
    private static function srcHost(string $attributes): string
    {
        if (!preg_match('/\ssrc\s*=\s*(["\']?)([^"\'\s>]+)\1/i', ' ' . $attributes, $m)) {
            return '';
        }
        $url = $m[2];
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        return mb_strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** Домен разрешён, если он в списке или поддомен разрешённого; «*» — любой. */
    private static function hostAllowed(string $host, array $allowed): bool
    {
        if (in_array('*', $allowed, true)) {
            return true;
        }
        if ($host === '') {
            return false;
        }
        foreach ($allowed as $item) {
            if ($host === $item || substr($host, -strlen('.' . $item)) === '.' . $item) {
                return true;
            }
        }
        return false;
    }
}

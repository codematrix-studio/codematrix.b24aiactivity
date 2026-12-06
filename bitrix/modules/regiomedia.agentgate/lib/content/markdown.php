<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

/**
 * Markdown для текстов страниц: агенту в нём проще писать и читать, чем в HTML.
 * Markdown — только мост: в базе сайта всегда остаётся HTML.
 *
 * Поддерживается то, что есть в обычном Markdown: заголовки, абзацы, списки,
 * цитаты, ссылки, картинки, выделение, код, таблицы. Всё остальное (блоки темы,
 * формы, вставки) при чтении отдаётся как есть, кусками HTML внутри Markdown, и
 * при записи проходит насквозь — так страница не теряет разметку.
 *
 * Перевод HTML → Markdown принимается, только если обратный перевод даёт ту же
 * разметку; иначе вызывающий получает null и отдаёт агенту HTML.
 */
final class Markdown
{
    /** Теги, с которых начинается кусок HTML, проходящий через Markdown как есть. */
    private const BLOCK_TAGS = 'address|article|aside|blockquote|details|dialog|dd|div|dl|dt|fieldset|figcaption|figure|footer|form|h[1-6]|header|hr|iframe|li|main|nav|noscript|ol|p|pre|script|section|style|summary|table|tbody|td|tfoot|th|thead|tr|ul|video|audio|picture|center';

    /** Строчные теги Markdown и какие атрибуты у них допустимы. */
    private const INLINE = ['strong' => [], 'b' => [], 'em' => [], 'i' => [], 'del' => [], 's' => [], 'strike' => [], 'code' => [], 'a' => ['href', 'title'], 'img' => ['src', 'alt', 'title'], 'br' => []];

    private const ITEM = '/^( {0,3})([-*+]|\d{1,9}[.)])( +)(.*)$/';

    // ---------- с оформлением темы ----------

    /** Markdown → HTML с классами и обёртками профиля вёрстки сайта. */
    public static function toSiteHtml(string $markdown): string
    {
        return Style::apply(self::toHtml($markdown));
    }

    /** HTML сайта → Markdown: классы профиля сначала снимаются, иначе оформленный темой текст в Markdown не читается. */
    public static function fromSiteHtml(string $html): ?string
    {
        return self::fromHtml(Style::strip($html));
    }

    // ---------- Markdown → HTML ----------

    public static function toHtml(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $markdown);
        return trim(self::blocks(explode("\n", $markdown)));
    }

    private static function blocks(array $lines): string
    {
        $out = [];
        $count = count($lines);
        $i = 0;
        while ($i < $count) {
            $line = $lines[$i];
            if (trim($line) === '') {
                $i++;
                continue;
            }
            // блок кода
            if (preg_match('/^ {0,3}(`{3,}|~{3,})\s*([A-Za-z0-9_+-]*)\s*$/', $line, $m)) {
                $close = '/^ {0,3}' . preg_quote($m[1][0], '/') . '{' . strlen($m[1]) . ',}\s*$/';
                $code = [];
                $i++;
                while ($i < $count && !preg_match($close, $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;
                $out[] = '<pre><code' . ($m[2] !== '' ? ' class="language-' . $m[2] . '"' : '') . '>' . self::esc(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            if (preg_match('/^ {0,3}(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m)) {
                $level = strlen($m[1]);
                $out[] = "<h{$level}>" . self::inline($m[2]) . "</h{$level}>";
                $i++;
                continue;
            }
            if (self::isRule($line)) {
                $out[] = '<hr>';
                $i++;
                continue;
            }
            if (preg_match('/^ {0,3}>/', $line)) {
                $inner = [];
                while ($i < $count && preg_match('/^ {0,3}> ?(.*)$/', $lines[$i], $m)) {
                    $inner[] = $m[1];
                    $i++;
                }
                $out[] = "<blockquote>\n" . self::blocks($inner) . "\n</blockquote>";
                continue;
            }
            if (self::isTableStart($line, $lines[$i + 1] ?? '')) {
                $head = self::cells($line);
                $i += 2;
                $rows = [];
                while ($i < $count && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                    $rows[] = self::cells($lines[$i]);
                    $i++;
                }
                $html = "<table>\n<thead>\n<tr>" . implode('', array_map(static fn(string $c) => '<th>' . self::inline($c) . '</th>', $head)) . "</tr>\n</thead>\n<tbody>\n";
                foreach ($rows as $row) {
                    $row = array_slice(array_pad($row, count($head), ''), 0, count($head));
                    $html .= '<tr>' . implode('', array_map(static fn(string $c) => '<td>' . self::inline($c) . '</td>', $row)) . "</tr>\n";
                }
                $out[] = $html . "</tbody>\n</table>";
                continue;
            }
            if (preg_match(self::ITEM, $line)) {
                [$html, $i] = self::listBlock($lines, $i);
                $out[] = $html;
                continue;
            }
            // кусок HTML проходит как есть, до пустой строки
            if (self::isRawStart($line)) {
                $raw = [];
                while ($i < $count && trim($lines[$i]) !== '') {
                    $raw[] = $lines[$i];
                    $i++;
                }
                $out[] = implode("\n", $raw);
                continue;
            }
            $paragraph = [ltrim($line)];
            $i++;
            while ($i < $count && trim($lines[$i]) !== '' && !self::startsBlock($lines[$i], $lines[$i + 1] ?? '')) {
                $paragraph[] = ltrim($lines[$i]);
                $i++;
            }
            $out[] = '<p>' . self::inline(implode("\n", $paragraph)) . '</p>';
        }
        return implode("\n", $out);
    }

    /** @return array{0:string, 1:int} разметка списка и номер строки после него */
    private static function listBlock(array $lines, int $i): array
    {
        $count = count($lines);
        preg_match(self::ITEM, $lines[$i], $first);
        $ordered = ctype_digit($first[2][0]);
        $start = $ordered ? (int) $first[2] : 1;
        $items = [];
        $loose = false;

        while ($i < $count && preg_match(self::ITEM, $lines[$i], $m) && $ordered === ctype_digit($m[2][0])) {
            $indent = strlen($m[1]) + strlen($m[2]) + min(strlen($m[3]), 4);
            $item = [$m[4]];
            $i++;
            while ($i < $count) {
                $line = $lines[$i];
                if (trim($line) === '') {
                    $next = $i;
                    while ($next < $count && trim($lines[$next]) === '') {
                        $next++;
                    }
                    if ($next < $count && self::indentOf($lines[$next]) >= $indent) {
                        $item[] = ''; // пустая строка внутри пункта: дальше его же продолжение
                        $i++;
                        continue;
                    }
                    if ($next < $count && preg_match(self::ITEM, $lines[$next], $n) && $ordered === ctype_digit($n[2][0])) {
                        $loose = true; // пункты разделены пустой строкой
                    }
                    $i = $next;
                    break;
                }
                if (self::indentOf($line) >= $indent) {
                    $item[] = substr($line, $indent);
                    $i++;
                    continue;
                }
                if (preg_match(self::ITEM, $line) || self::startsBlock($line, $lines[$i + 1] ?? '')) {
                    break;
                }
                $item[] = ltrim($line); // продолжение абзаца без отступа
                $i++;
            }
            $items[] = $item;
        }

        $html = $ordered ? '<ol' . ($start !== 1 ? ' start="' . $start . '"' : '') . '>' : '<ul>';
        foreach ($items as $item) {
            $inner = self::blocks($item);
            // в плотном списке текст пункта без обёртки абзаца
            if (!$loose && preg_match('/^<p>(.*?)<\/p>(.*)$/s', $inner, $m) && strpos($m[2], '<p>') === false) {
                $inner = $m[1] . ($m[2] !== '' ? "\n" . ltrim($m[2]) : '');
            }
            $html .= "\n<li>" . $inner . '</li>';
        }
        return [$html . "\n" . ($ordered ? '</ol>' : '</ul>'), $i];
    }

    private static function inline(string $text): string
    {
        $stash = [];
        $keep = static function (string $html) use (&$stash): string {
            $stash[] = $html;
            return "\x1A" . (count($stash) - 1) . "\x1A";
        };
        $attr = static fn(string $value): string => str_replace('"', '&quot;', $value);

        // код, экранирование, готовые теги и сущности — в сторону, чтобы разметка их не задела
        $text = (string) preg_replace_callback('/(`+)(.+?)\1(?!`)/s', static fn(array $m) => $keep('<code>' . self::esc(trim($m[2])) . '</code>'), $text);
        $text = (string) preg_replace_callback('/\\\\([\\\\`*_{}\[\]()#+\-.!|<>~&])/', static fn(array $m) => $keep(self::esc($m[1])), $text);
        $text = (string) preg_replace_callback('/<(https?:\/\/[^\s<>]+)>/', static fn(array $m) => $keep('<a href="' . self::esc($m[1]) . '">' . self::esc($m[1]) . '</a>'), $text);
        $text = (string) preg_replace_callback('/<!--.*?-->|<\/?[A-Za-z][A-Za-z0-9-]*(?:\s[^<>]*)?\/?>/s', static fn(array $m) => $keep($m[0]), $text);
        $text = (string) preg_replace_callback('/&(?:[A-Za-z][A-Za-z0-9]{1,31}|#\d{1,7}|#x[0-9A-Fa-f]{1,6});/', static fn(array $m) => $keep($m[0]), $text);
        $text = self::esc($text);

        $text = (string) preg_replace_callback('/!\[([^\]]*)\]\(\s*(\S+?)(?:\s+"(.*?)")?\s*\)/', static function (array $m) use ($keep, $attr): string {
            return $keep('<img src="' . $attr($m[2]) . '" alt="' . $attr($m[1]) . '"' . (($m[3] ?? '') !== '' ? ' title="' . $attr($m[3]) . '"' : '') . '>');
        }, $text);
        $text = (string) preg_replace_callback('/\[((?:[^\[\]]|\[[^\[\]]*\])*)\]\(\s*(\S+?)(?:\s+"(.*?)")?\s*\)/', static function (array $m) use ($keep, $attr): string {
            return $keep('<a href="' . $attr($m[2]) . '"' . (($m[3] ?? '') !== '' ? ' title="' . $attr($m[3]) . '"' : '') . '>') . $m[1] . $keep('</a>');
        }, $text);

        $text = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '<strong>$1</strong>', $text);
        $text = (string) preg_replace('/(?<![\p{L}\p{N}_])__(?=\S)(.+?)(?<=\S)__(?![\p{L}\p{N}_])/su', '<strong>$1</strong>', $text);
        $text = (string) preg_replace('/\*(?=\S)(.+?)(?<=\S)\*/s', '<em>$1</em>', $text);
        $text = (string) preg_replace('/(?<![\p{L}\p{N}_])_(?=\S)(.+?)(?<=\S)_(?![\p{L}\p{N}_])/su', '<em>$1</em>', $text);
        $text = (string) preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/s', '<del>$1</del>', $text);
        $text = (string) preg_replace('/(?: {2,}|\\\\)\n/', "<br>\n", $text);

        return (string) preg_replace_callback('/\x1A(\d+)\x1A/', static fn(array $m) => $stash[(int) $m[1]], $text);
    }

    private static function isRule(string $line): bool
    {
        return (bool) preg_match('/^ {0,3}([-*_])( ?\1){2,}\s*$/', $line);
    }

    private static function isTableStart(string $line, string $next): bool
    {
        return strpos($line, '|') !== false && strpos($next, '-') !== false
            && preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $next);
    }

    private static function isRawStart(string $line): bool
    {
        return (bool) preg_match('/^ {0,3}(?:<!--|<\/?(?:' . self::BLOCK_TAGS . ')(?:[\s>\/]|$))/i', $line);
    }

    /** Начинает ли строка новый блок, прерывая абзац. */
    private static function startsBlock(string $line, string $next): bool
    {
        return preg_match('/^ {0,3}(?:`{3,}|~{3,}|#{1,6}\s|>)/', $line) || self::isRule($line) || preg_match(self::ITEM, $line)
            || self::isRawStart($line) || self::isTableStart($line, $next);
    }

    private static function indentOf(string $line): int
    {
        return strlen($line) - strlen(ltrim($line, ' '));
    }

    /** @return string[] */
    private static function cells(string $row): array
    {
        $row = trim($row);
        $row = (string) preg_replace('/^\||(?<!\\\\)\|$/', '', $row);
        return array_map(static fn(string $cell) => str_replace('\|', '|', trim($cell)), preg_split('/(?<!\\\\)\|/', $row) ?: []);
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // ---------- HTML → Markdown ----------

    /**
     * @return string|null Markdown либо null, если разметка не восстанавливается из него без потерь
     */
    public static function fromHtml(string $html): ?string
    {
        if (trim($html) === '') {
            return '';
        }
        $root = self::dom($html);
        if ($root === null) {
            return null;
        }
        $markdown = trim(self::blocksToMd($root));
        return self::canon($html) === self::canon(self::toHtml($markdown)) ? $markdown : null;
    }

    private static function dom(string $html): ?\DOMElement
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $loaded = @$document->loadHTML('<?xml encoding="UTF-8"><html><body><div>' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;
        $root = $body ? $body->firstChild : null;
        return $root instanceof \DOMElement ? $root : null;
    }

    private static function blocksToMd(\DOMNode $parent): string
    {
        $out = [];
        $run = '';
        $flush = static function () use (&$out, &$run): void {
            $text = trim($run);
            if ($text !== '') {
                $out[] = self::guardLineStart((string) preg_replace('/\\\\\n +/', "\\\n", $text));
            }
            $run = '';
        };
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText || ($node instanceof \DOMElement && self::isInline($node))) {
                $run .= self::inlineToMd($node);
                continue;
            }
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $flush();
            $out[] = self::blockToMd($node);
        }
        $flush();
        return implode("\n\n", array_filter($out, static fn(string $block) => $block !== ''));
    }

    private static function blockToMd(\DOMElement $node): string
    {
        $name = strtolower($node->nodeName);
        $plain = !$node->hasAttributes();
        if ($plain && preg_match('/^h([1-6])$/', $name, $m)) {
            return str_repeat('#', (int) $m[1]) . ' ' . trim(self::childrenInline($node));
        }
        if ($plain && $name === 'p' && self::onlyInline($node)) {
            return self::guardLineStart(trim(self::childrenInline($node)));
        }
        if ($plain && $name === 'hr') {
            return '---';
        }
        if ($plain && $name === 'blockquote') {
            return (string) preg_replace('/^/m', '> ', self::blocksToMd($node));
        }
        if ($plain && $name === 'pre') {
            $code = $node->firstChild instanceof \DOMElement && strtolower($node->firstChild->nodeName) === 'code' && $node->childNodes->length === 1 ? $node->firstChild : null;
            if ($code !== null) {
                $class = (string) $code->getAttribute('class');
                $language = preg_match('/^language-([A-Za-z0-9_+-]+)$/', $class, $m) ? $m[1] : '';
                if (($class === '' || $language !== '') && $code->attributes->length <= 1) {
                    $text = rtrim((string) $code->textContent, "\n");
                    $fence = strpos($text, '```') === false ? '```' : '~~~~';
                    return $fence . $language . "\n" . $text . "\n" . $fence;
                }
            }
        }
        if (($name === 'ul' && $plain) || ($name === 'ol' && self::onlyAttributes($node, ['start']))) {
            $list = self::listToMd($node);
            if ($list !== null) {
                return $list;
            }
        }
        if ($plain && $name === 'table') {
            $table = self::tableToMd($node);
            if ($table !== null) {
                return $table;
            }
        }
        // всё остальное — как есть: без пустых строк внутри, чтобы кусок не развалился
        return (string) preg_replace('/\n\s*\n+/', "\n", trim((string) $node->ownerDocument->saveHTML($node)));
    }

    private static function listToMd(\DOMElement $list): ?string
    {
        $ordered = strtolower($list->nodeName) === 'ol';
        $number = $ordered && $list->hasAttribute('start') ? (int) $list->getAttribute('start') : 1;
        $items = [];
        $loose = false;
        foreach ($list->childNodes as $child) {
            if ($child instanceof \DOMText && trim($child->nodeValue) === '') {
                continue;
            }
            if (!$child instanceof \DOMElement || strtolower($child->nodeName) !== 'li' || $child->hasAttributes()) {
                return null;
            }
            $marker = $ordered ? $number++ . '. ' : '- ';
            $body = self::blocksToMd($child);
            foreach ($child->childNodes as $inner) {
                $loose = $loose || ($inner instanceof \DOMElement && strtolower($inner->nodeName) === 'p');
            }
            // вложенные блоки пункта идут с отступом на ширину метки; в плотном списке — без пустых строк
            $body = (string) preg_replace('/\n(?!\n)/', "\n" . str_repeat(' ', strlen($marker)), $body);
            $items[] = $marker . $body;
        }
        if (!$items) {
            return null;
        }
        if (!$loose) {
            $items = array_map(static fn(string $item) => (string) preg_replace('/\n\n+/', "\n", $item), $items);
        }
        return implode($loose ? "\n\n" : "\n", $items);
    }

    private static function tableToMd(\DOMElement $table): ?string
    {
        $head = null;
        $rows = [];
        foreach ($table->childNodes as $part) {
            if ($part instanceof \DOMText && trim($part->nodeValue) === '') {
                continue;
            }
            if (!$part instanceof \DOMElement || $part->hasAttributes() || !in_array(strtolower($part->nodeName), ['thead', 'tbody'], true)) {
                return null;
            }
            foreach ($part->childNodes as $row) {
                if ($row instanceof \DOMText && trim($row->nodeValue) === '') {
                    continue;
                }
                if (!$row instanceof \DOMElement || strtolower($row->nodeName) !== 'tr' || $row->hasAttributes()) {
                    return null;
                }
                $cells = [];
                $expected = strtolower($part->nodeName) === 'thead' ? 'th' : 'td';
                foreach ($row->childNodes as $cell) {
                    if ($cell instanceof \DOMText && trim($cell->nodeValue) === '') {
                        continue;
                    }
                    if (!$cell instanceof \DOMElement || strtolower($cell->nodeName) !== $expected || $cell->hasAttributes() || !self::onlyInline($cell)) {
                        return null;
                    }
                    $cell = trim(self::childrenInline($cell));
                    if (strpos($cell, "\n") !== false) {
                        return null; // перенос строки в ячейке таблицей Markdown не передать
                    }
                    $cells[] = str_replace('|', '\|', $cell);
                }
                if ($expected === 'th') {
                    if ($head !== null) {
                        return null;
                    }
                    $head = $cells;
                } else {
                    $rows[] = $cells;
                }
            }
        }
        if (!$head) {
            return null;
        }
        foreach ($rows as $row) {
            if (count($row) !== count($head)) {
                return null;
            }
        }
        $line = static fn(array $cells): string => '| ' . implode(' | ', $cells) . ' |';
        return implode("\n", array_merge([$line($head), $line(array_fill(0, count($head), '---'))], array_map($line, $rows)));
    }

    private static function inlineToMd(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            $text = (string) preg_replace('/\s+/', ' ', (string) $node->nodeValue);
            // амперсанд и знак «меньше» прячем, только когда их можно принять за сущность или тег
            $text = (string) preg_replace('/&(?=[A-Za-z][A-Za-z0-9]{1,31};|#\d{1,7};|#x[0-9A-Fa-f]{1,6};)/', '&amp;', $text);
            $text = (string) preg_replace('/<(?=[A-Za-z\/!?])/', '&lt;', $text);
            $text = (string) preg_replace('/([\\\\`*\[\]])/', '\\\\$1', $text);
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\_', $text);
            return str_replace('~~', '\~\~', $text);
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }
        $name = strtolower($node->nodeName);
        $inner = self::childrenInline($node);
        if (isset(self::INLINE[$name]) && self::onlyAttributes($node, self::INLINE[$name])) {
            switch ($name) {
                case 'strong':
                case 'b':
                    return trim($inner) === '' ? $inner : '**' . $inner . '**';
                case 'em':
                case 'i':
                    return trim($inner) === '' ? $inner : '*' . $inner . '*';
                case 'del':
                case 's':
                case 'strike':
                    return '~~' . $inner . '~~';
                case 'code':
                    return '`' . (string) $node->textContent . '`';
                case 'br':
                    return "\\\n";
                case 'img':
                    return '![' . $node->getAttribute('alt') . '](' . $node->getAttribute('src') . ($node->getAttribute('title') !== '' ? ' "' . $node->getAttribute('title') . '"' : '') . ')';
                case 'a':
                    if ($node->getAttribute('href') !== '' && !preg_match('/\s/', $node->getAttribute('href'))) {
                        return '[' . $inner . '](' . $node->getAttribute('href') . ($node->getAttribute('title') !== '' ? ' "' . $node->getAttribute('title') . '"' : '') . ')';
                    }
            }
        }
        // строчный тег, которого нет в Markdown, — как есть
        $attributes = '';
        foreach ($node->attributes as $attribute) {
            $attributes .= ' ' . $attribute->nodeName . '="' . htmlspecialchars((string) $attribute->nodeValue, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }
        if (in_array($name, ['img', 'br', 'input', 'wbr'], true)) {
            return '<' . $name . $attributes . '>';
        }
        return '<' . $name . $attributes . '>' . $inner . '</' . $name . '>';
    }

    private static function childrenInline(\DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::inlineToMd($child);
        }
        // после переноса строки пробел в начале следующей не нужен
        return (string) preg_replace('/\\\\\n +/', "\\\n", $text);
    }

    private static function isInline(\DOMElement $node): bool
    {
        return !preg_match('/^(?:' . self::BLOCK_TAGS . ')$/i', $node->nodeName);
    }

    private static function onlyInline(\DOMElement $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && !self::isInline($child)) {
                return false;
            }
        }
        return true;
    }

    private static function onlyAttributes(\DOMElement $node, array $allowed): bool
    {
        foreach ($node->attributes as $attribute) {
            if (!in_array(strtolower($attribute->nodeName), $allowed, true)) {
                return false;
            }
        }
        return true;
    }

    /** Строка абзаца, которая начинается как заголовок, список или цитата, — с защитой от такого прочтения. */
    private static function guardLineStart(string $text): string
    {
        return (string) preg_replace('/^(#{1,6}\s|[-+]\s|\d{1,9}[.)]\s|>|\|)/m', '\\\\$1', (string) preg_replace('/^(\d{1,9})([.)]\s)/m', '$1\\\\$2', $text));
    }

    /** Разметка в едином виде для сравнения: без различий в пробелах и равнозначных тегах. */
    private static function canon(string $html): string
    {
        $root = self::dom($html);
        if ($root === null) {
            return "\0" . $html;
        }
        $text = self::canonNode($root);
        $text = (string) preg_replace('/\s*(<\/?(?:' . self::BLOCK_TAGS . '|br)(?:\s[^>]*)?>)\s*/i', '$1', $text);
        return trim($text);
    }

    private static function canonNode(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= htmlspecialchars((string) preg_replace('/\s+/', ' ', (string) $child->nodeValue), ENT_NOQUOTES, 'UTF-8');
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $name = strtolower($child->nodeName);
            $name = ['b' => 'strong', 'i' => 'em', 's' => 'del', 'strike' => 'del'][$name] ?? $name;
            if (in_array($name, ['thead', 'tbody', 'tfoot'], true) && !$child->hasAttributes()) {
                $out .= self::canonNode($child);
                continue;
            }
            $attributes = [];
            foreach ($child->attributes as $attribute) {
                $attributes[strtolower($attribute->nodeName)] = (string) $attribute->nodeValue;
            }
            ksort($attributes);
            $out .= '<' . $name;
            foreach ($attributes as $key => $value) {
                $out .= ' ' . $key . '="' . htmlspecialchars($value, ENT_COMPAT, 'UTF-8') . '"';
            }
            $out .= '>' . self::canonNode($child) . '</' . $name . '>';
        }
        return $out;
    }
}

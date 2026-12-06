<?php
namespace Mcp\Gateway\Service;

/**
 * Active content in text that ends up on a page: scripts, frames, plugins, SVG/MathML, event handlers,
 * script URLs, meta http-equiv, a <base>, HTML imports, forms and CSS that runs code.
 *
 * The assistant edits texts. It may keep what a page already has (a counter in the footer, a map widget,
 * a search form), but it never adds new active content: that is the site developer's job. Every write of
 * text that can reach a page compares the old and the new value with assertNoneAdded().
 *
 * The check is context-free on purpose: it does not try to tell a tag from text or an attribute value from
 * the tag around it (every such guess can be fooled: <img title="<a>" onerror=...>). Every occurrence of a
 * dangerous piece anywhere in the text counts, after the text is normalised the way a browser could read it
 * (entities with and without ';', control characters dropped). Plain text that only looks like such a
 * piece ("online = ...") counts too; that does no harm, because only new occurrences are refused and the
 * existing ones stay. Every <script> counts, whatever its type: a type the browser does not read (a control
 * character in the attribute name) makes "structured data" plain JavaScript. A tag with a control character
 * inside counts as well, because a browser keeps that character where this check drops it.
 */
class ActiveContent
{
    /** Tags that run code or load another document by themselves. */
    private const TAGS = ['script', 'style', 'link', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'base', 'svg', 'math', 'portal'];

    /**
     * Attributes of client frameworks that run code when the template loads Vue, Alpine, htmx or Angular:
     * '@click', 'x-init', 'hx-get', 'data-hx-get', any 'v-...' ('v-if', 'v-model'), any ':...' (the Vue and
     * Alpine short form of a bound attribute, ':title' runs an expression too), 'ng-click', 'ng:init',
     * 'ng_bind', 'data-ng-click', 'data-ng:init', Vue's '.prop' short form. A browser starts an attribute name after whitespace, '/' or a quote.
     */
    private const FRAMEWORK_ATTR = '~(?:(?<=[\s/"\'`])|^)(?:@|:|\.|x-|v-|hx-|data-hx-|(?:data-|x-)?ng[-:_])[^\s=>/"\']*\s*=\s*("[^"]*"?|\'[^\']*\'?|[^\s>]*)~';

    /** A template expression of Vue (in-DOM) or AngularJS: '{{constructor.constructor(...)()}}' runs code. */
    private const TEMPLATE_EXPR = '~\{\{.*?(?:\}\}|$)~s';

    /** A style attribute (its value is checked for CSS that loads or runs something). */
    private const STYLE_ATTR = '~(?:(?<=[\s/"\'`])|^)style\s*=\s*("[^"]*"?|\'[^\']*\'?|[^\s>]*)~';

    /** CSS in a style attribute that loads another resource or runs code. */
    private const CSS_ACTIVE = '~url\(|image-set\(|expression|behavior|-moz-binding|@import~';

    /** Control characters a browser drops or reads as U+FFFD; HTML whitespace (\t \n \f \r) stays. */
    private const CONTROL = '~[\x00-\x08\x0B\x0E-\x1F\x7F]+~';

    /** Characters browsers drop or ignore inside a URL scheme: 'java\tscript:', '&#10;javascript:'. */
    private const URL_NOISE = '~[\x00-\x20\x7F]+~';

    /** Stands for a quote or angle bracket written as such (not as an entity): where an attribute value ends. */
    private const EDGE = "\u{E000}";

    /**
     * Every piece of active content of a text, normalised (lower case, whitespace squeezed), one entry per
     * occurrence: the same counter twice is two entries.
     *
     * @return string[]
     */
    public static function occurrences(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $found = [];
        // tag and attribute names cannot be written with entities: the raw text is what the browser parses
        $raw = strtolower((string)preg_replace(self::CONTROL, '', $text));

        // a tag with a control character inside: the browser reads another name than this check does
        if (preg_match_all('~<[^<>]*[\x00-\x08\x0B\x0E-\x1F\x7F][^<>]*>?~', strtolower($text), $m)) {
            foreach ($m[0] as $tag) {
                $found[] = 'ctl:' . bin2hex($tag);
            }
        }

        $tagRe = '~<\s*(' . implode('|', self::TAGS) . ')(?=[\s/>]|$)[^>]*>?~';
        if (preg_match_all($tagRe, $raw, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $i => [$open, $offset]) {
                $name = $m[1][$i][0];
                $piece = $open;
                if ($name === 'script' || $name === 'style') {
                    // the whole script or style sheet, so that a changed inline one or another src is a new one
                    $end = strpos($raw, '</' . $name, $offset + strlen($open));
                    $piece = substr($raw, $offset, ($end === false ? strlen($raw) : $end) - $offset);
                }
                $found[] = 'tag:' . self::squeeze($piece);
            }
        }

        // every form: what visitors type goes where its action says
        if (preg_match_all('~<\s*form(?=[\s/>]|$)[^>]*>?~', $raw, $m)) {
            foreach ($m[0] as $tag) {
                $found[] = 'form:' . self::squeeze($tag);
            }
        }

        // event handlers: on...= anywhere, inside a tag or not. A browser starts an attribute name after
        // whitespace, '/' or a quote; line breaks inside the name count too (an editor may join the lines).
        if (preg_match_all('~(?:(?<=[\s/"\'`])|^)on[\t\n\r\f\v]*[a-z]{3,}\s*=\s*("[^"]*"?|\'[^\']*\'?|[^\s>]*)~', $raw, $m)) {
            foreach ($m[0] as $attr) {
                $found[] = 'on:' . self::squeeze((string)preg_replace('~^on\s+~', 'on', $attr));
            }
        }

        // attributes of client frameworks that run code
        if (preg_match_all(self::FRAMEWORK_ATTR, $raw, $m)) {
            foreach ($m[0] as $attr) {
                $found[] = 'fw:' . self::squeeze($attr);
            }
        }

        // template expressions of client frameworks
        if (preg_match_all(self::TEMPLATE_EXPR, $raw, $m)) {
            foreach ($m[0] as $expr) {
                $found[] = 'tpl:' . self::squeeze($expr);
            }
        }
        // the same written with entities ('&#123;&#123;', '&lbrace;'): frameworks read the decoded text
        $decoded = self::normalise($text);
        if ($decoded !== $raw && preg_match_all(self::TEMPLATE_EXPR, $decoded, $m)) {
            foreach ($m[0] as $expr) {
                $found[] = 'tpl-enc:' . self::squeeze($expr);
            }
        }

        // style attributes with CSS that loads something or runs code (CSS selectors and url() carry
        // the values of hidden fields to another host)
        if (preg_match_all(self::STYLE_ATTR, $raw, $m)) {
            foreach ($m[1] as $value) {
                $css = self::cssFlat($value);
                if (preg_match(self::CSS_ACTIVE, $css)) {
                    $found[] = 'css:' . $css;
                }
            }
        }

        // dangling markup: a quoted attribute value that never ends, or runs over other markup, swallows
        // the page after it (hidden fields, tokens) into a URL
        foreach (self::dangling($raw) as [$at, $end]) {
            $found[] = 'dangle:' . self::squeeze(substr($raw, $at, min($end - $at, 200)));
        }

        // attributes that load a document or send a form by themselves, wherever they stand
        if (preg_match_all('~(srcdoc|formaction|http-equiv)(\s*=\s*("[^"]*"?|\'[^\']*\'?|[^\s>]*))?~', $raw, $m)) {
            foreach ($m[0] as $attr) {
                $found[] = 'attr:' . self::squeeze($attr);
            }
        }
        if (preg_match_all('~\brel\s*=\s*["\']?[^"\'>]*\bimport\b~', $raw, $m)) {
            foreach ($m[0] as $attr) {
                $found[] = 'attr:' . self::squeeze($attr);
            }
        }

        // script URLs and CSS that runs code, written with entities, CSS escapes, tabs or line breaks. The key
        // of a script URL is the whole of it up to the quote or bracket that ends the attribute value (one
        // written as an entity is part of the URL): 'javascript:void(0)' rewritten to run code is a new one,
        // so is a changed data: URL or CSS expression.
        $edged = strtr($text, ['"' => self::EDGE, "'" => self::EDGE, '<' => self::EDGE, '>' => self::EDGE]);
        $flat = (string)preg_replace(self::URL_NOISE, '', self::cssUnescape(self::normalise($edged)));
        $schemes = '~xlink:href=(?:["\']|' . self::EDGE . ')?(?=javascript:|vbscript:|livescript:|data:)'
            . '|(javascript|vbscript|livescript):'
            . '|data:(text/html|image/svg|application/xhtml\+xml|text/xml|application/xml)|expression\(|-moz-binding~';
        if (preg_match_all($schemes, $flat, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$scheme, $offset]) {
                $rest = substr($flat, $offset + strlen($scheme));
                $stop = strpos($rest, self::EDGE);
                $scheme = str_replace(self::EDGE, '"', $scheme);
                $found[] = 'url:' . $scheme . ($stop === false ? $rest : substr($rest, 0, $stop));
            }
        }

        sort($found);
        return $found;
    }

    /** How far from active content an edit must stay: changes closer than that are the developer's. */
    public const NEAR = 64;

    /**
     * What the new text has that the old one did not (counted: a second copy of an existing script is new,
     * so is a changed one), or ['near:active'] when the changed part of the text lies next to active content.
     *
     * Keys alone can be fooled (a browser may end a URL where this check does not), so an edit inside or
     * within NEAR characters of a script, an active tag, an event handler or a script URL of the old or the
     * new text is refused as a whole: the site developer makes it.
     *
     * @return string[]
     */
    public static function added(string $old, string $new): array
    {
        $added = self::grown($old, $new);
        if ($added || $old === $new || $old === '') {
            return $added; // a new text has nothing of its own to keep: only what it brings counts
        }
        return self::near($old, $new) ? ['near:active'] : [];
    }

    /**
     * added() for a text where every $find becomes $replace (str_replace): each replaced occurrence is
     * checked on its own, so that a counter between two replaced phone numbers stays out of the way.
     *
     * @return string[]
     */
    public static function addedByReplace(string $old, string $find, string $replace): array
    {
        if ($find === '' || $find === $replace || strpos($old, $find) === false) {
            return [];
        }
        $added = self::grown($old, str_replace($find, $replace, $old));
        if ($added) {
            return $added;
        }
        // each replaced piece against the old text and, where it ends up, against the result
        $oldSpans = self::rawSpans($old);
        $newSpans = self::rawSpans(str_replace($find, $replace, $old));
        $len = strlen($find);
        $shift = strlen($replace) - $len;
        $pos = 0;
        $i = 0;
        while (($at = strpos($old, $find, $pos)) !== false) {
            $to = $at + $i * $shift;
            if (self::touches($oldSpans, $at, $at + $len) || self::touches($newSpans, $to, $to + strlen($replace))) {
                return ['near:active'];
            }
            $pos = $at + $len;
            $i++;
        }
        return [];
    }

    /**
     * Only the count: what the new text has that the old one did not. For a text that changes all over
     * (what a sanitizer leaves) after its edits were checked with added() or addedByReplace().
     *
     * @return string[]
     */
    public static function grown(string $old, string $new): array
    {
        if ($new === '' || $old === $new) {
            return [];
        }
        $left = array_count_values(self::occurrences($old));
        $added = [];
        foreach (self::occurrences($new) as $piece) {
            if (!empty($left[$piece])) {
                $left[$piece]--;
                continue;
            }
            $added[] = $piece;
        }
        return $added;
    }

    /**
     * Whether the changed part of the text (longest common prefix and suffix cut off, widened by NEAR on
     * each side) touches active content of the old or the new text.
     */
    private static function near(string $old, string $new): bool
    {
        $lo = strlen($old);
        $ln = strlen($new);
        $prefix = self::commonPrefix($old, $new);
        $suffix = min(self::commonPrefix(strrev($old), strrev($new)), min($lo, $ln) - $prefix);
        return self::touches(self::rawSpans($old), $prefix, $lo - $suffix)
            || self::touches(self::rawSpans($new), $prefix, $ln - $suffix);
    }

    /**
     * Active content of a text as byte ranges of the text as written. Read twice: as written (lower case)
     * and the way a browser may read it (entities decoded, control characters dropped), so neither
     * '&#106;avascript:' nor a raw quote hides it; ranges found in the decoded text are mapped back.
     *
     * @return array<int, array{0:int, 1:int}>
     */
    private static function rawSpans(string $text): array
    {
        $lower = strtolower($text);
        $spans = self::spans($lower);
        $pieces = [];
        $norm = '';
        $last = 0;
        if (preg_match_all('~&(?:#(?:x[0-9a-f]+|[0-9]+)|[a-z][a-z0-9]{0,31});?|[\x00-\x08\x0B\x0E-\x1F\x7F]+~i', $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$piece, $at]) {
                $norm .= substr($lower, $last, $at - $last);
                $read = $piece[0] === '&'
                    ? strtolower((string)preg_replace(self::CONTROL, '', self::decodeEntities($piece)))
                    : '';
                if ($read === strtolower($piece)) {
                    $norm .= $read;
                } else {
                    // [where it starts in the decoded text, its length there, where it starts as written, its length]
                    $pieces[] = [strlen($norm), strlen($read), $at, strlen($piece)];
                    $norm .= $read;
                }
                $last = $at + strlen($piece);
            }
        }
        if (!$pieces) {
            return $spans;
        }
        $norm .= substr($lower, $last);
        foreach (self::spans($norm) as [$start, $end]) {
            $spans[] = [self::writtenAt($pieces, $start, false), self::writtenAt($pieces, $end, true)];
        }
        return $spans;
    }

    /** A byte offset of the decoded text as an offset of the text as written. */
    private static function writtenAt(array $pieces, int $at, bool $end): int
    {
        $lo = 0;
        $hi = count($pieces) - 1;
        $found = -1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($pieces[$mid][0] <= $at) {
                $found = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        if ($found < 0) {
            return $at;
        }
        [$normStart, $normLen, $rawStart, $rawLen] = $pieces[$found];
        if ($at < $normStart + $normLen || ($at === $normStart + $normLen && $normLen === 0 && $end)) {
            return $end ? $rawStart + $rawLen : $rawStart;
        }
        return $rawStart + $rawLen + ($at - $normStart - $normLen);
    }

    private static function commonPrefix(string $a, string $b): int
    {
        $lo = 0;
        $hi = min(strlen($a), strlen($b));
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if (strncmp($a, $b, $mid) === 0) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }
        return $lo;
    }

    /** @param array<int, array{0:int, 1:int}> $spans */
    private static function touches(array $spans, int $from, int $to): bool
    {
        $from -= self::NEAR;
        $to += self::NEAR;
        foreach ($spans as [$start, $end]) {
            if ($start <= $to && $end >= $from) {
                return true;
            }
        }
        return false;
    }

    /**
     * Where active content sits in a (lower case) text, as [start, end) byte ranges: a <script> to its
     * closing tag or the end of the text; an active tag; the tag around an event handler or a script URL
     * (from the last '<' before it to the first '>' after it, or after the closing quote of its value).
     *
     * @return array<int, array{0:int, 1:int}>
     */
    private static function spans(string $v): array
    {
        $len = strlen($v);
        $spans = [];
        if (preg_match_all('~<\s*(script|style)(?=[\s/>]|$)~', $v, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $i => [, $at]) {
                $close = strpos($v, '</' . $m[1][$i][0], $at + 1);
                $gt = $close === false ? false : strpos($v, '>', $close);
                $spans[] = [$at, $gt === false ? $len : $gt + 1];
            }
        }
        $tags = 'iframe|frame|frameset|object|embed|applet|svg|math|base|meta|form|link|portal';
        if (preg_match_all('~<\s*(?:' . $tags . ')(?=[\s/>]|$)~', $v, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [, $at]) {
                $spans[] = [$at, self::tagEnd($v, $at, null)];
            }
        }
        // framework attributes and style attributes with active CSS: the tag around them
        foreach ([self::FRAMEWORK_ATTR, self::STYLE_ATTR] as $k => $attrRe) {
            if (preg_match_all($attrRe, $v, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    if ($k === 1 && !preg_match(self::CSS_ACTIVE, self::cssFlat($match[1][0]))) {
                        continue;
                    }
                    $at = $match[0][1];
                    $lt = $at > 0 ? strrpos(substr($v, 0, $at), '<') : false;
                    $spans[] = [$lt === false ? $at : $lt, self::tagEnd($v, $at + strlen($match[0][0]), null)];
                }
            }
        }
        if (preg_match_all(self::TEMPLATE_EXPR, $v, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$expr, $at]) {
                $spans[] = [$at, $at + strlen($expr)];
            }
        }
        foreach (self::dangling($v) as $span) {
            $spans[] = $span;
        }
        // a scheme may hold tabs, line breaks and other noise a browser drops: 'java&#9;script:'
        $noise = '[\x00-\x20\x7f]*';
        $scheme = static fn(string $w): string => implode($noise, str_split($w)) . $noise . ':';
        $re = '~(?:(?<=[\s/"\'`])|^)on' . $noise . '[a-z]{3,}\s*=\s*(["\'`]?)'
            . '|(["\'`]?)' . $noise . '(?:' . $scheme('javascript') . '|' . $scheme('vbscript') . '|' . $scheme('livescript') . ')'
            . '|[=(]\s*(["\'`]?)' . $noise . $scheme('data') . '~';
        if (preg_match_all($re, $v, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $at = $match[0][1];
                $quote = '';
                for ($i = 1; $i <= 3; $i++) {
                    if (isset($match[$i]) && $match[$i][0] !== '') {
                        $quote = $match[$i][0];
                    }
                }
                $lt = $at > 0 ? strrpos(substr($v, 0, $at), '<') : false;
                if ($lt === false) {
                    $nl = $at > 0 ? strrpos(substr($v, 0, $at), "\n") : false;
                    $start = $nl === false ? 0 : $nl + 1;
                } else {
                    $start = $lt;
                }
                $spans[] = [$start, self::tagEnd($v, $at + strlen($match[0][0]), $quote === '' ? null : $quote)];
            }
        }
        return $spans;
    }

    /** A CSS value the way a browser reads it: entities and CSS escapes decoded, noise dropped. */
    private static function cssFlat(string $value): string
    {
        return (string)preg_replace(self::URL_NOISE, '', self::cssUnescape(self::normalise($value)));
    }

    /**
     * Quoted attribute values inside tags that never end or run over other markup ('<' before the closing
     * quote): [start of the tag, end of the value or of the text].
     *
     * @return array<int, array{0:int, 1:int}>
     */
    private static function dangling(string $v): array
    {
        $len = strlen($v);
        $out = [];
        $pos = 0;
        while (($lt = strpos($v, '<', $pos)) !== false) {
            $pos = $lt + 1;
            if ($pos >= $len || !preg_match('~[a-z]~', $v[$pos])) {
                continue;
            }
            $i = $pos;
            while ($i < $len && $v[$i] !== '>') {
                $c = $v[$i];
                if ($c === '<') {
                    break; // a new tag starts: this one was never closed, the next one is read on its own
                }
                if ($c === '=') {
                    $j = $i + 1;
                    while ($j < $len && strpos(" \t\n\r\f", $v[$j]) !== false) {
                        $j++;
                    }
                    if ($j < $len && ($v[$j] === '"' || $v[$j] === "'" || $v[$j] === '`')) {
                        $close = strpos($v, $v[$j], $j + 1);
                        $body = $close === false ? substr($v, $j + 1) : substr($v, $j + 1, $close - $j - 1);
                        // PHP inside a value (an echo of SITE_TEMPLATE_PATH) is the page's own, not markup
                        if ($close === false || strpos((string)preg_replace('~<\?.*?(?:\?>|$)~s', '', $body), '<') !== false) {
                            $out[] = [$lt, $close === false ? $len : $close + 1];
                        }
                        if ($close === false) {
                            return $out;
                        }
                        $i = $close + 1;
                        continue;
                    }
                }
                $i++;
            }
            $pos = max($pos, $i);
        }
        return $out;
    }

    /**
     * Where a tag that holds active content ends: after the first '>' from $from, or, inside a quoted value,
     * after the first '>' past its closing quote (the end of the text when it is never closed). Without
     * any '>' the end of the line.
     */
    private static function tagEnd(string $v, int $from, ?string $quote): int
    {
        $len = strlen($v);
        if ($quote !== null) {
            $close = $from < $len ? strpos($v, $quote, $from) : false;
            if ($close === false) {
                return $len;
            }
            $from = $close + 1;
        }
        $gt = $from < $len ? strpos($v, '>', $from) : false;
        if ($gt !== false) {
            return $gt + 1;
        }
        $nl = $from < $len ? strpos($v, "\n", $from) : false;
        return $nl === false ? $len : $nl;
    }

    /** Refuse a change that adds active content; $where names the page, element or field in the answer. */
    public static function assertNoneAdded(string $old, string $new, string $where = ''): void
    {
        self::refuseAdded(self::added($old, $new), $where);
    }

    /** Only the count (see grown()): for what a sanitizer left of a text whose edit was checked already. */
    public static function assertNoneGrown(string $old, string $new, string $where = ''): void
    {
        self::refuseAdded(self::grown($old, $new), $where);
    }

    /** assertNoneAdded() for a text where every $find becomes $replace. */
    public static function assertNoneAddedByReplace(string $old, string $find, string $replace, string $where = ''): void
    {
        self::refuseAdded(self::addedByReplace($old, $find, $replace), $where);
    }

    /** @param string[] $added */
    private static function refuseAdded(array $added, string $where): void
    {
        if ($added === ['near:active']) {
            BulkGuard::refuse(
                'active_content_near',
                'Edits next to scripts, frames, event handlers and javascript: links are made by the site developer'
                . ($where !== '' ? " ({$where})" : '') . '. Nothing was changed.',
                ['where' => $where]
            );
        }
        if ($added) {
            BulkGuard::refuse(
                'active_content',
                'Scripts, styles, frames, SVG, event handlers, framework attributes, javascript: links, meta http-equiv, forms and unclosed attribute quotes are not added through the assistant'
                . ($where !== '' ? " ({$where})" : '') . ': the site developer adds them. Nothing was changed.',
                ['where' => $where, 'found' => self::describe($added)]
            );
        }
    }

    /** What was found, in short words for the answer: "<script>", "onerror", "javascript:". */
    public static function describe(array $added): array
    {
        $out = [];
        foreach ($added as $piece) {
            [$kind, $rest] = explode(':', $piece, 2) + [1 => ''];
            if ($kind === 'near') {
                $out[] = 'an edit next to active content';
            } elseif ($kind === 'ctl') {
                $out[] = 'control character in a tag';
            } elseif ($kind === 'tag' || $kind === 'form') {
                preg_match('~^<\s*([a-z]+)~', $rest, $m);
                $out[] = '<' . ($m[1] ?? $kind) . '>';
            } elseif ($kind === 'dangle') {
                $out[] = 'unclosed attribute quote';
            } elseif ($kind === 'css') {
                $out[] = 'style with url()/expression';
            } elseif ($kind === 'on' || $kind === 'attr' || $kind === 'fw') {
                $out[] = (string)strtok($rest, '= ');
            } elseif (preg_match('~^[a-z:\-]+[:(]?~', $rest, $m)) {
                $out[] = $m[0];
            } else {
                $out[] = $kind;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Text as a browser may read it: named and numeric entities decoded, with or without the closing ';'
     * ('&#58', '&#x3a', '&colon', '&Tab', '&NewLine'), control characters dropped, lower case. Unknown
     * names stay as they are. Decodes more than a browser may: that only makes the checks stricter.
     */
    public static function normalise(string $s): string
    {
        return strtolower((string)preg_replace(self::CONTROL, '', self::decodeEntities($s)));
    }

    /** Entities decoded, with or without ';' (case kept: '&Tab' and '&tab' are different names). */
    public static function decodeEntities(string $s): string
    {
        if (strpos($s, '&') === false) {
            return $s;
        }
        return (string)preg_replace_callback(
            '~&(?:#(x[0-9a-f]+|[0-9]+)|([a-z][a-z0-9]{0,31}));?~i',
            static function (array $m): string {
                if (($m[1] ?? '') !== '') {
                    $code = strncasecmp($m[1], 'x', 1) === 0 ? hexdec(substr($m[1], 1)) : (float)$m[1];
                    if ($code <= 0 || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
                        return "\u{FFFD}";
                    }
                    return self::utf8Char((int)$code);
                }
                $name = $m[2];
                // the longest known name at the start: '&notit;' reads as '¬it;'
                for ($len = strlen($name); $len >= 2; $len--) {
                    $entity = '&' . substr($name, 0, $len) . ';';
                    $char = html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($char !== $entity) {
                        // the whole name eats its ';', a known start leaves the rest of the letters
                        return $char . ($len === strlen($name) ? '' : substr($m[0], $len + 1));
                    }
                }
                return $m[0];
            },
            $s
        );
    }

    /** CSS escapes ('\65 xpression', '\2d moz-binding') read as the characters they stand for. */
    private static function cssUnescape(string $s): string
    {
        if (strpos($s, '\\') === false) {
            return $s;
        }
        $s = (string)preg_replace_callback('~\\\\([0-9a-f]{1,6})\s?~i', static function (array $m): string {
            $code = hexdec($m[1]);
            return ($code > 0 && $code <= 0x10FFFF) ? strtolower(self::utf8Char((int)$code)) : '';
        }, $s);
        return (string)preg_replace('~\\\\(.)~s', '$1', $s);
    }

    private static function utf8Char(int $code): string
    {
        if (function_exists('mb_chr')) {
            $c = mb_chr($code, 'UTF-8');
            return $c === false ? "\u{FFFD}" : $c;
        }
        return html_entity_decode('&#' . $code . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function squeeze(string $s): string
    {
        return trim((string)preg_replace('~\s+~', ' ', $s));
    }
}

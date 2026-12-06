<?php



namespace Hardcode\AiContentGenerator\Helper;



use DOMDocument;

use DOMElement;

use DOMXPath;



/**

 * Санитизация AI-сгенерированного HTML перед сохранением в инфоблок.

 */

final class GeneratedHtmlSanitizer

{

    private const ALLOWED_TAGS = [

        'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i',

        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',

        'a', 'table', 'tr', 'td', 'th', 'thead', 'tbody',

        'span', 'div',

    ];



    private const DROP_TAGS = [

        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'meta', 'link', 'base',

    ];



    /** @var array<string, list<string>> */

    private const TAG_ATTRS = [

        'a' => ['href', 'title', 'target', 'rel', 'class', 'id'],

        'table' => ['class', 'id', 'width', 'border', 'cellpadding', 'cellspacing'],

        'tr' => ['class', 'id'],

        'td' => ['colspan', 'rowspan', 'align', 'valign', 'width', 'height', 'class', 'id'],

        'th' => ['colspan', 'rowspan', 'align', 'valign', 'width', 'height', 'scope', 'class', 'id'],

        'thead' => ['class', 'id'],

        'tbody' => ['class', 'id'],

    ];



    private const GLOBAL_ATTRS = ['class', 'id', 'style'];



    private const ALLOWED_TARGETS = ['_blank', '_self', '_parent', '_top'];



    public static function sanitize(string $content): string

    {

        $content = trim($content);

        if ($content === '') {

            return '';

        }



        $previous = libxml_use_internal_errors(true);



        $dom = new DOMDocument('1.0', 'UTF-8');

        $wrapper = '<div id="ai-sanitize-root">' . $content . '</div>';

        $loaded = $dom->loadHTML(

            '<?xml encoding="UTF-8">' . $wrapper,

            LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING

        );



        libxml_clear_errors();

        libxml_use_internal_errors($previous);



        if (!$loaded) {

            return self::fallbackStripTags($content);

        }



        $root = self::locateRoot($dom);

        if (!$root instanceof DOMElement) {

            return self::fallbackStripTags($content);

        }



        self::sanitizeElement($root);



        $html = '';

        foreach ($root->childNodes as $child) {

            $html .= $dom->saveHTML($child);

        }



        $html = trim($html);



        return $html !== '' ? $html : self::fallbackStripTags($content);

    }



    private static function locateRoot(DOMDocument $dom): ?DOMElement

    {

        $root = $dom->getElementById('ai-sanitize-root');

        if ($root instanceof DOMElement) {

            return $root;

        }



        $xpath = new DOMXPath($dom);

        $nodes = $xpath->query("//*[@id='ai-sanitize-root']");

        if ($nodes !== false) {

            foreach ($nodes as $node) {

                if ($node instanceof DOMElement) {

                    return $node;

                }

            }

        }



        $body = $dom->getElementsByTagName('body')->item(0);

        if ($body instanceof DOMElement) {

            foreach ($body->childNodes as $child) {

                if ($child instanceof DOMElement) {

                    return $child;

                }

            }

        }



        return null;

    }



    private static function fallbackStripTags(string $content): string

    {

        $allowed = '<' . implode('><', self::ALLOWED_TAGS) . '>';



        return trim(strip_tags($content, $allowed));

    }



    private static function sanitizeElement(DOMElement $element): void

    {

        $child = $element->firstChild;

        while ($child) {

            $next = $child->nextSibling;

            if ($child instanceof DOMElement) {

                $tag = strtolower($child->tagName);

                if (in_array($tag, self::DROP_TAGS, true)) {

                    $element->removeChild($child);

                } elseif (!in_array($tag, self::ALLOWED_TAGS, true)) {

                    self::unwrapElement($child);

                } else {

                    self::sanitizeElement($child);

                }

            }

            $child = $next;

        }



        if ($element->getAttribute('id') === 'ai-sanitize-root') {

            return;

        }



        self::sanitizeAttributes($element);

    }



    private static function unwrapElement(DOMElement $element): void

    {

        $parent = $element->parentNode;

        if (!$parent) {

            return;

        }



        while ($element->firstChild) {

            $parent->insertBefore($element->firstChild, $element);

        }

        $parent->removeChild($element);

    }



    private static function sanitizeAttributes(DOMElement $element): void

    {

        $tag = strtolower($element->tagName);

        $allowed = array_unique(array_merge(

            self::GLOBAL_ATTRS,

            self::TAG_ATTRS[$tag] ?? []

        ));



        if ($element->hasAttributes()) {

            $toRemove = [];

            foreach ($element->attributes as $attribute) {

                $name = strtolower($attribute->name);

                if (str_starts_with($name, 'on') || !in_array($name, $allowed, true)) {

                    $toRemove[] = $name;

                    continue;

                }



                $value = self::sanitizeAttributeValue($name, (string)$attribute->value, $tag);

                if ($value === null) {

                    $toRemove[] = $name;

                } else {

                    $element->setAttribute($name, $value);

                }

            }



            foreach ($toRemove as $name) {

                $element->removeAttribute($name);

            }

        }

    }



    private static function sanitizeAttributeValue(string $name, string $value, string $tag): ?string

    {

        $value = trim($value);

        if ($value === '') {

            return null;

        }



        if ($name === 'href' && $tag === 'a') {

            return self::isSafeUrl($value) ? $value : null;

        }



        if ($name === 'target') {

            $normalized = strtolower($value);



            return in_array($normalized, self::ALLOWED_TARGETS, true) ? $normalized : null;

        }



        if ($name === 'rel') {

            return preg_match('/^[a-z0-9\s\-]+$/i', $value) ? $value : null;

        }



        if (in_array($name, ['colspan', 'rowspan'], true)) {

            return preg_match('/^\d+$/', $value) ? $value : null;

        }



        if (in_array($name, ['width', 'height'], true)) {

            return preg_match('/^(\d+(\.\d+)?)(%|px)?$/i', $value) ? $value : null;

        }



        if (in_array($name, ['align', 'valign'], true)) {

            return preg_match('/^[a-z]+$/i', $value) ? strtolower($value) : null;

        }



        if (in_array($name, ['border', 'cellpadding', 'cellspacing'], true)) {

            return preg_match('/^\d+$/', $value) ? $value : null;

        }



        if ($name === 'scope') {

            return in_array(strtolower($value), ['col', 'row', 'colgroup', 'rowgroup'], true) ? strtolower($value) : null;

        }



        if ($name === 'class') {

            return preg_match('/^[a-z0-9_\-\s]+$/i', $value) ? $value : null;

        }



        if ($name === 'id') {

            return preg_match('/^[a-zA-Z][\w\-\.:]*$/', $value) ? $value : null;

        }



        if ($name === 'style') {

            return self::isSafeStyle($value) ? $value : null;

        }



        if ($name === 'title') {

            return preg_match('/[<>&\x00-\x1f]/', $value) ? null : $value;

        }



        return null;

    }



    private static function isSafeUrl(string $url): bool

    {

        $url = trim($url);

        if ($url === '') {

            return false;

        }



        if ($url[0] === '#' || $url[0] === '/' || $url[0] === '?') {

            return !preg_match('/[\x00-\x1f\x7f]/', $url);

        }



        if (preg_match('/^(?:\.\.?\/|[^:\s]+\/)/i', $url) && !str_contains($url, ':')) {

            return true;

        }



        $scheme = parse_url($url, PHP_URL_SCHEME);

        if ($scheme === null || $scheme === '') {

            return !str_contains($url, ':');

        }



        $scheme = strtolower($scheme);



        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);

    }



    private static function isSafeStyle(string $style): bool

    {

        $lower = strtolower($style);

        $blocked = [

            'expression(',

            'javascript:',

            'vbscript:',

            'behavior:',

            '-moz-binding',

            '@import',

            'binding:',

        ];



        foreach ($blocked as $pattern) {

            if (str_contains($lower, $pattern)) {

                return false;

            }

        }



        if (preg_match('/url\s*\(\s*[\'"]?\s*(?:javascript|data|vbscript):/i', $style)) {

            return false;

        }



        return true;

    }

}



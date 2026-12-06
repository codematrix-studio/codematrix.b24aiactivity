<?php


namespace Despi\Aiconnector\Main\Provider\Yandex\WebSearch;

use Despi\Aiconnector\Main\Services\Module\LangMsg;




final class YandexSearchResults
{
    
    public const ERROR_NOTHING_FOUND = 15;

    
    public const TEXT_MAX_LENGTH = 3000;

    



    private function __construct(
        public readonly array $items,
        public readonly string $error,
    ) {}

    public static function empty(string $error = ''): self
    {
        return new self([], $error);
    }

    


    public static function fromResponse(array $response, int $limit): self
    {
        $raw = $response['rawData'] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            return self::empty(LangMsg::get('YANDEX_SEARCH_RESULTS_EMPTY_RAW'));
        }

        $xml = base64_decode($raw, true);
        if ($xml === false) {
            
            $xml = $raw;
        }

        return self::fromXml($xml, $limit);
    }

    public static function fromXml(string $xml, int $limit): self
    {
        $xpath = self::load($xml);
        if ($xpath === null) {
            return self::empty(LangMsg::get('YANDEX_SEARCH_RESULTS_BAD_XML'));
        }

        $error = self::nodes($xpath, '/yandexsearch/response/error')[0] ?? null;
        if ($error instanceof \DOMElement) {
            $code = (int)$error->getAttribute('code');

            return $code === self::ERROR_NOTHING_FOUND
                ? self::empty()
                : self::empty(LangMsg::get('YANDEX_SEARCH_RESULTS_ERROR', ['#CODE#' => $code, '#MESSAGE#' => self::text($error)]));
        }

        $items = [];
        foreach (self::nodes($xpath, '//results/grouping/group/doc') as $node) {
            $item = $node instanceof \DOMElement ? self::item($xpath, $node) : null;
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return new self(array_slice($items, 0, max(0, $limit)), '');
    }

    



    private static function load(string $xml): ?\DOMXPath
    {
        $xml = trim($xml);
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        } catch (\Throwable) {
            $loaded = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded === false ? null : new \DOMXPath($doc);
    }

    




    private static function nodes(\DOMXPath $xpath, string $expression, ?\DOMNode $context = null): array
    {
        $list = $xpath->query($expression, $context);
        $nodes = [];
        foreach ($list === false ? [] : $list as $node) {
            if ($node instanceof \DOMNode) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    




    public function annotations(): array
    {
        $annotations = [];
        foreach ($this->items as $item) {
            $annotations[] = [
                'type' => 'url_citation',
                'url_citation' => [
                    'url' => $item['url'],
                    'title' => $item['title'],
                    'content' => $item['snippet'],
                ],
            ];
        }

        return $annotations;
    }

    




    private static function item(\DOMXPath $xpath, \DOMElement $doc): ?array
    {
        $url = self::childText($xpath, $doc, 'url');
        if ($url === '') {
            return null;
        }

        $passages = [];
        foreach (self::nodes($xpath, 'passages/passage', $doc) as $passage) {
            $text = self::text($passage);
            if ($text !== '') {
                $passages[] = $text;
            }
        }
        if ($passages === []) {
            $headline = self::childText($xpath, $doc, 'headline');
            if ($headline !== '') {
                $passages[] = $headline;
            }
        }

        $title = self::childText($xpath, $doc, 'title');

        return [
            'title' => $title !== '' ? $title : $url,
            'url' => $url,
            'snippet' => $passages[0] ?? '',
            'text' => mb_substr(implode(' … ', $passages), 0, self::TEXT_MAX_LENGTH),
        ];
    }

    private static function childText(\DOMXPath $xpath, \DOMElement $doc, string $name): string
    {
        $node = self::nodes($xpath, $name, $doc)[0] ?? null;

        return $node !== null ? self::text($node) : '';
    }

    


    private static function text(\DOMNode $node): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $node->textContent));
    }
}

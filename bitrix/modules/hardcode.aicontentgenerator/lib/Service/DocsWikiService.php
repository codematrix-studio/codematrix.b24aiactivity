<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Data\Cache;
use Bitrix\Main\Web\HttpClient;
use SimpleXMLElement;

final class DocsWikiService
{
    private const WIKI_XML_URL = 'https://bot-gena.ru/wiki.xml';
    private const CACHE_TTL = 300;
    private const CACHE_DIR = '/hcaig/docs/';

    /**
     * @return list<array{name: string, loc: string, children?: list<array{name: string, loc: string}>}>
     */
    public static function getTree(): array
    {
        $cache = Cache::createInstance();
        $cacheId = 'wiki_tree_v1';

        if ($cache->initCache(self::CACHE_TTL, $cacheId, self::CACHE_DIR)) {
            $vars = $cache->getVars();

            return is_array($vars['tree'] ?? null) ? $vars['tree'] : [];
        }

        if (!$cache->startDataCache()) {
            return [];
        }

        try {
            $tree = self::fetchAndParseTree();
            $cache->endDataCache(['tree' => $tree]);

            return $tree;
        } catch (\Throwable $e) {
            $cache->abortDataCache();
            throw $e;
        }
    }

    /**
     * @return list<array{name: string, loc: string, children?: list<array{name: string, loc: string}>}>
     */
    private static function fetchAndParseTree(): array
    {
        $client = new HttpClient([
            'socketTimeout' => 8,
            'streamTimeout' => 8,
            'disableSslVerification' => false,
        ]);
        $client->setHeader('Accept', 'application/xml, text/xml, */*');
        $client->setHeader('User-Agent', 'HardcodeAiContentGenerator/1.0');

        $body = $client->get(self::WIKI_XML_URL);
        if ($body === false || $body === '') {
            throw new \RuntimeException('Не удалось загрузить wiki.xml');
        }

        if ($client->getStatus() !== 200) {
            throw new \RuntimeException('wiki.xml недоступен (HTTP ' . $client->getStatus() . ')');
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$xml instanceof SimpleXMLElement) {
            throw new \RuntimeException('Некорректный формат wiki.xml');
        }

        $tree = [];
        foreach ($xml->url as $urlNode) {
            $section = self::parseUrlNode($urlNode);
            if ($section !== null) {
                $tree[] = $section;
            }
        }

        return $tree;
    }

    /**
     * @return array{name: string, loc: string, children?: list<array{name: string, loc: string}>}|null
     */
    private static function parseUrlNode(SimpleXMLElement $node): ?array
    {
        $name = trim((string)($node->name ?? ''));
        $loc = self::normalizeLoc((string)($node->loc ?? ''));

        $childNodes = [];
        foreach ($node->url as $childNode) {
            $childNodes[] = $childNode;
        }

        if ($childNodes === []) {
            if ($name === '' || $loc === '') {
                return null;
            }

            return [
                'name' => $name,
                'loc' => $loc,
            ];
        }

        $children = [];
        foreach ($childNodes as $childNode) {
            $child = self::parseUrlNode($childNode);
            if ($child === null || !empty($child['children'])) {
                continue;
            }
            if ($child['name'] === '' || $child['loc'] === '') {
                continue;
            }
            $children[] = [
                'name' => $child['name'],
                'loc' => $child['loc'],
            ];
        }

        if ($name === '' && $children === []) {
            return null;
        }

        $item = [
            'name' => $name,
            'loc' => $loc,
        ];
        if ($children !== []) {
            $item['children'] = $children;
        }

        return $item;
    }

    private static function normalizeLoc(string $loc): string
    {
        $loc = trim($loc);
        if ($loc === '') {
            return '';
        }

        if (!preg_match('#^https?://#i', $loc)) {
            return '';
        }

        return $loc;
    }
}

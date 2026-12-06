<?php


namespace Despi\Aiconnector\Main\Provider\Yandex\WebSearch;

use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;

final class YandexWebSearchConfig implements WebSearchConfigInterface
{
    public const DEFAULT_MAX_RESULTS = 5;
    public const MAX_RESULTS_MIN = 1;
    public const MAX_RESULTS_MAX = 20;

    
    public const QUERY_MAX_LENGTH = 400;

    
    public const QUERY_MIN_BUDGET = 20;

    
    public const SEARCH_TYPE = 'SEARCH_TYPE_RU';

    
    public const RESPONSE_FORMAT = 'FORMAT_XML';

    
    private const REGION_PATTERN = '/^\d{1,10}$/';

    
    private const DOMAIN_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N}.\-\/]*$/u';

    public readonly int $maxResults;

    
    public readonly array $includeDomains;

    
    public readonly array $excludeDomains;

    
    public readonly string $region;

    
    public readonly array $droppedDomains;

    





    public function __construct(
        int $maxResults = self::DEFAULT_MAX_RESULTS,
        array $includeDomains = [],
        array $excludeDomains = [],
        string $region = '',
    ) {
        $this->maxResults = max(self::MAX_RESULTS_MIN, min(self::MAX_RESULTS_MAX, $maxResults));
        $this->region = self::normalizeRegion($region) ?? '';

        $include = self::normalizeDomains($includeDomains);
        $exclude = array_values(array_diff(self::normalizeDomains($excludeDomains), $include));
        $dropped = [];

        while (self::QUERY_MAX_LENGTH - mb_strlen(self::buildSuffix($include, $exclude)) < self::QUERY_MIN_BUDGET) {
            if ($include !== []) {
                $dropped[] = (string)array_pop($include);
            } elseif ($exclude !== []) {
                $dropped[] = '-' . array_pop($exclude);
            } else {
                break;
            }
        }

        $this->includeDomains = $include;
        $this->excludeDomains = $exclude;
        $this->droppedDomains = $dropped;
    }

    






    public static function fromArray(array $raw): self
    {
        $maxResults = self::DEFAULT_MAX_RESULTS;
        $rawMax = $raw['maxResults'] ?? null;
        if (is_numeric($rawMax)) {
            $maxResults = (int)round((float)$rawMax);
        }

        return new self(
            maxResults: $maxResults,
            includeDomains: self::extractStringList($raw['includeDomains'] ?? null),
            excludeDomains: self::extractStringList($raw['excludeDomains'] ?? null),
            region: self::normalizeRegion($raw['region'] ?? null) ?? '',
        );
    }

    


    public static function normalizeRegion(mixed $value): ?string
    {
        $region = is_int($value) || is_string($value) ? trim((string)$value) : '';

        return preg_match(self::REGION_PATTERN, $region) === 1 ? $region : null;
    }

    



    public function operatorsSuffix(): string
    {
        return self::buildSuffix($this->includeDomains, $this->excludeDomains);
    }

    


    public function queryBudget(): int
    {
        return self::QUERY_MAX_LENGTH - mb_strlen($this->operatorsSuffix());
    }

    


    public function buildQuery(string $query): string
    {
        return $query . $this->operatorsSuffix();
    }

    





    public function toSearchBody(string $query, string $folderId): array
    {
        $body = [
            'query' => [
                'searchType' => self::SEARCH_TYPE,
                'queryText' => $this->buildQuery($query),
            ],
            'groupSpec' => [
                'groupsOnPage' => (string)$this->maxResults,
            ],
            'folderId' => $folderId,
            'responseFormat' => self::RESPONSE_FORMAT,
        ];
        if ($this->region !== '') {
            $body['region'] = $this->region;
        }

        return $body;
    }

    



    private static function buildSuffix(array $include, array $exclude): string
    {
        $parts = [];
        $sites = array_map(static fn(string $domain): string => 'site:' . $domain, $include);
        if (count($sites) === 1) {
            $parts[] = $sites[0];
        } elseif ($sites !== []) {
            $parts[] = '(' . implode(' | ', $sites) . ')';
        }
        foreach ($exclude as $domain) {
            $parts[] = '-site:' . $domain;
        }

        return $parts === [] ? '' : ' ' . implode(' ', $parts);
    }

    






    private static function normalizeDomains(array $domains): array
    {
        $result = [];
        foreach ($domains as $domain) {
            $domain = mb_strtolower(trim($domain));
            $domain = (string)preg_replace('#^[a-z][a-z0-9+.\-]*://#', '', $domain);
            $domain = rtrim($domain, '/');
            if ($domain === '' || preg_match(self::DOMAIN_PATTERN, $domain) !== 1) {
                continue;
            }
            if (!in_array($domain, $result, true)) {
                $result[] = $domain;
            }
        }

        return $result;
    }

    




    private static function extractStringList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,;]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $result = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}

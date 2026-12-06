<?php


namespace Despi\Aiconnector\Main\Provider\Deepseek\WebSearch;

use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;

final class DeepseekWebSearchConfig implements WebSearchConfigInterface
{
    public const DEFAULT_MAX_RESULTS = 5;
    public const MAX_RESULTS_MIN = 1;
    public const MAX_RESULTS_MAX = 50;

    public const DEFAULT_MIN_SCORE = 1.5;
    public const MIN_SCORE_MIN = 0.0;
    public const MIN_SCORE_MAX = 3.0;

    
    public const QUERY_MAX_LENGTH = 128;

    
    public const QUERY_MIN_BUDGET = 20;

    
    public const LANGUAGES_MAX = 5;

    
    private const DOMAIN_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N}.\-\/]*$/u';

    
    private const LANGUAGE_PATTERN = '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/';

    public readonly int $maxResults;
    public readonly float $minScore;

    
    public readonly array $includeDomains;

    
    public readonly array $excludeDomains;

    
    public readonly array $languages;

    
    public readonly array $droppedDomains;

    







    public function __construct(
        int $maxResults = self::DEFAULT_MAX_RESULTS,
        float $minScore = self::DEFAULT_MIN_SCORE,
        public readonly bool $needContent = false,
        array $includeDomains = [],
        array $excludeDomains = [],
        string $language = '',
    ) {
        $this->maxResults = max(self::MAX_RESULTS_MIN, min(self::MAX_RESULTS_MAX, $maxResults));
        $this->minScore = is_finite($minScore)
            ? max(self::MIN_SCORE_MIN, min(self::MIN_SCORE_MAX, $minScore))
            : self::DEFAULT_MIN_SCORE;
        $this->languages = self::normalizeLanguages($language);

        $include = self::normalizeDomains($includeDomains);
        $exclude = array_values(array_diff(self::normalizeDomains($excludeDomains), $include));
        $dropped = [];

        while (self::QUERY_MAX_LENGTH - mb_strlen(self::buildSuffix($include, $exclude, $this->languages)) < self::QUERY_MIN_BUDGET) {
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

        $minScore = self::DEFAULT_MIN_SCORE;
        $rawScore = $raw['minScore'] ?? null;
        if (is_numeric($rawScore)) {
            $minScore = (float)$rawScore;
        }

        $language = $raw['language'] ?? null;
        if (is_array($language)) {
            $language = implode(',', self::extractStringList($language));
        }

        return new self(
            maxResults: $maxResults,
            minScore: $minScore,
            needContent: self::toBool($raw['needContent'] ?? null),
            includeDomains: self::extractStringList($raw['includeDomains'] ?? null),
            excludeDomains: self::extractStringList($raw['excludeDomains'] ?? null),
            language: is_string($language) ? $language : '',
        );
    }

    



    public function operatorsSuffix(): string
    {
        return self::buildSuffix($this->includeDomains, $this->excludeDomains, $this->languages);
    }

    


    public function queryBudget(): int
    {
        return self::QUERY_MAX_LENGTH - mb_strlen($this->operatorsSuffix());
    }

    


    public function buildQuery(string $query): string
    {
        return $query . $this->operatorsSuffix();
    }

    




    public function toSearchBody(string $query): array
    {
        return [
            'query' => $this->buildQuery($query),
            'count' => $this->maxResults,
            'need_content' => $this->needContent,
        ];
    }

    




    private static function buildSuffix(array $include, array $exclude, array $languages): string
    {
        $parts = [];
        if ($include !== []) {
            $parts[] = implode(' OR ', array_map(static fn(string $domain): string => 'site:' . $domain, $include));
        }
        foreach ($exclude as $domain) {
            $parts[] = '-site:' . $domain;
        }
        if ($languages !== []) {
            $parts[] = 'lang:' . implode(',', $languages);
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

    





    public static function normalizeLanguages(string $language): array
    {
        $result = [];
        foreach (preg_split('/[\s,;]+/', strtolower($language)) ?: [] as $code) {
            if ($code === '' || preg_match(self::LANGUAGE_PATTERN, $code) !== 1 || in_array($code, $result, true)) {
                continue;
            }
            $result[] = $code;
            if (count($result) >= self::LANGUAGES_MAX) {
                break;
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

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'y', 'yes'], true);
        }

        return false;
    }
}

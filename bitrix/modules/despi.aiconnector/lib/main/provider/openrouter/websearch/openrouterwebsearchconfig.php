<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter\WebSearch;

use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchUserLocation;

class OpenrouterWebSearchConfig implements WebSearchConfigInterface
{
    public const DEFAULT_MAX_RESULTS = 5;
    public const DEFAULT_MAX_USES = 3;

    






    public function __construct(
        public readonly ?OpenrouterWebSearchEngine $engine = null,
        public readonly array $includeDomains = [],
        public readonly array $excludeDomains = [],
        public readonly int $maxResults = self::DEFAULT_MAX_RESULTS,
        public readonly int $maxUses = self::DEFAULT_MAX_USES,
        public readonly ?string $searchPrompt = null,
        public readonly ?WebSearchUserLocation $userLocation = null,
    ) {}

    




    public function toPluginConfig(): array
    {
        $plugin = ['id' => 'web'];

        if ($this->engine !== null) {
            $plugin['engine'] = $this->engine->value;
        }
        if ($this->includeDomains !== []) {
            $plugin['include_domains'] = $this->includeDomains;
        }
        if ($this->excludeDomains !== []) {
            $plugin['exclude_domains'] = $this->excludeDomains;
        }
        $plugin['max_results'] = $this->maxResults;
        $plugin['max_uses'] = $this->maxUses;
        if ($this->searchPrompt !== null && $this->searchPrompt !== '') {
            $plugin['search_prompt'] = $this->searchPrompt;
        }
        if ($this->userLocation !== null) {
            $plugin['user_location'] = $this->userLocation->toRequestArray();
        }

        return $plugin;
    }

    







    public static function fromRaw(array $raw): self
    {
        $engineRaw = $raw['engine'] ?? null;
        $engine = is_string($engineRaw) && $engineRaw !== ''
            ? OpenrouterWebSearchEngine::tryFrom($engineRaw)
            : null;

        $maxResults = is_numeric($raw['maxResults'] ?? null)
            ? (int)$raw['maxResults']
            : self::DEFAULT_MAX_RESULTS;
        $maxUses = is_numeric($raw['maxUses'] ?? null)
            ? (int)$raw['maxUses']
            : self::DEFAULT_MAX_USES;
        $searchPromptRaw = $raw['searchPrompt'] ?? null;
        $searchPrompt = is_string($searchPromptRaw) && $searchPromptRaw !== '' ? $searchPromptRaw : null;

        $includeDomains = self::extractStringList($raw['includeDomains'] ?? null);
        $excludeDomains = self::extractStringList($raw['excludeDomains'] ?? null);

        $userLocation = self::buildUserLocation($raw['userLocation'] ?? null);

        return new self(
            engine: $engine,
            includeDomains: $includeDomains,
            excludeDomains: $excludeDomains,
            maxResults: $maxResults,
            maxUses: $maxUses,
            searchPrompt: $searchPrompt,
            userLocation: $userLocation,
        );
    }

    


    private static function extractStringList(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $result = [];
        foreach ($raw as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }
        return $result;
    }

    private static function buildUserLocation(mixed $raw): ?WebSearchUserLocation
    {
        if (!is_array($raw)) {
            return null;
        }
        $city = is_string($raw['city'] ?? null) && $raw['city'] !== '' ? $raw['city'] : null;
        $country = is_string($raw['country'] ?? null) && $raw['country'] !== '' ? $raw['country'] : null;
        $region = is_string($raw['region'] ?? null) && $raw['region'] !== '' ? $raw['region'] : null;
        $timezone = is_string($raw['timezone'] ?? null) && $raw['timezone'] !== '' ? $raw['timezone'] : null;

        if ($city === null && $country === null && $region === null && $timezone === null) {
            return null;
        }

        return new WebSearchUserLocation($city, $country, $region, $timezone);
    }
}

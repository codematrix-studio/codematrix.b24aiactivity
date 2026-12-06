<?php


namespace Despi\Aiconnector\Main\Provider\Polza\WebSearch;

use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;

class PolzaWebSearchConfig implements WebSearchConfigInterface
{
    public const DEFAULT_MAX_RESULTS = 5;

    




    public function __construct(
        public readonly ?PolzaWebSearchEngine $engine = null,
        public readonly int $maxResults = self::DEFAULT_MAX_RESULTS,
        public readonly ?string $searchPrompt = null,
    ) {}

    




    public function toPluginConfig(): array
    {
        $plugin = ['id' => 'web'];

        if ($this->engine !== null) {
            $plugin['engine'] = $this->engine->value;
        }
        $plugin['max_results'] = $this->maxResults;
        if ($this->searchPrompt !== null && $this->searchPrompt !== '') {
            $plugin['search_prompt'] = $this->searchPrompt;
        }

        return $plugin;
    }
}

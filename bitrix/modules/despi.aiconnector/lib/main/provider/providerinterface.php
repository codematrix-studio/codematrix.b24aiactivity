<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;

interface ProviderInterface
{
    public function __construct(ProviderConfig $config);

    



    public function chat(string $prompt, string $systemPrompt = '', string $modelOverride = ''): ProviderResponse;

    






    public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse;

    
    public function listModels(): array;

    public function getConfig(): ProviderConfig;

    




    public function enableWebSearch(?WebSearchConfigInterface $config = null): void;

    public function disableWebSearch(): void;

    public function isWebSearchEnabled(): bool;

    







    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface;
}

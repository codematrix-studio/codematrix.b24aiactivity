<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Prompt\AssistantProviderException;
use Despi\Aiconnector\Main\Prompt\AssistantProviderFactory;
use Despi\Aiconnector\Main\Prompt\PromptAssistant;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;






class PromptImproverActions
{
    public const ACTION_MAP = [
        'improvePrompt' => [
            'params' => [
                'prompt' => 'string',
                'profileId' => 'int',
                'context' => 'array',
            ],
        ],
        'generatePrompt' => [
            'params' => [
                'description' => 'string',
                'profileId' => 'int',
                'context' => 'array',
            ],
        ],
    ];

    



    public function improvePrompt(string $prompt, array $context = []): array
    {
        if (trim($prompt) === '') {
            return ['success' => false, 'error' => LangMsg::get('PROMPT_IMPROVER_ACTIONS_PROMPT_EMPTY')];
        }

        $provider = $this->createProvider();
        if (is_string($provider)) {
            return ['success' => false, 'error' => $provider];
        }

        return (new PromptAssistant())->improve($provider, $prompt, $context);
    }

    



    public function generatePrompt(string $description, array $context = []): array
    {
        if (trim($description) === '') {
            return ['success' => false, 'error' => LangMsg::get('PROMPT_IMPROVER_ACTIONS_DESCRIPTION_EMPTY')];
        }

        $provider = $this->createProvider();
        if (is_string($provider)) {
            return ['success' => false, 'error' => $provider];
        }

        return (new PromptAssistant())->generate($provider, $description, $context);
    }

    


    private function createProvider(): ProviderInterface|string
    {
        try {
            return (new AssistantProviderFactory())->create()->provider;
        } catch (AssistantProviderException $e) {
            return $e->getMessage();
        }
    }
}

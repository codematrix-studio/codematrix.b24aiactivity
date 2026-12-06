<?php



namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;








class PromptAssistant
{
    public const MAX_PLACEHOLDERS = 300;
    public const MAX_NAME_LENGTH = 200;

    private const ALLOWED_TYPES = [
        ModernPlaceholderResolver::TYPE_FIELD,
        ModernPlaceholderResolver::TYPE_PROPERTY,
        ModernPlaceholderResolver::TYPE_SEO,
        ModernPlaceholderResolver::TYPE_USERFIELD,
        ModernPlaceholderResolver::TYPE_SECTION,
        ModernPlaceholderResolver::TYPE_STEP,
    ];

    





    public function generate(ProviderInterface $provider, string $description, array $context = []): array
    {
        $description = trim($description);
        if ($description === '') {
            return $this->error(LangMsg::get('PROMPT_IMPROVER_ACTIONS_DESCRIPTION_EMPTY'));
        }

        $placeholders = $this->normalizeContext($context);
        $systemPrompt = $this->appendContextBlock(
            LangMsg::get('PROMPT_IMPROVER_ACTIONS_GENERATOR_SYSTEM_PROMPT'),
            $placeholders,
        );

        $response = $this->chat($provider, $description, $systemPrompt);
        if (is_string($response)) {
            return $this->error($response);
        }

        $parsed = $this->parseGenerated($response->content);
        $removed = [];
        $userPrompt = $parsed['user_prompt'];
        $generatedSystem = $parsed['system_prompt'];
        if ($placeholders !== []) {
            $allowed = $this->tokenSet($placeholders);
            $userPrompt = $this->stripUnknownTokens($userPrompt, $allowed, $removed);
            $generatedSystem = $this->stripUnknownTokens($generatedSystem, $allowed, $removed);
        }

        if ($userPrompt === '') {
            return $this->error(LangMsg::get('PROMPT_IMPROVER_ACTIONS_EMPTY_RESPONSE'));
        }

        return [
            'success' => true,
            'user_prompt' => $userPrompt,
            'system_prompt' => $generatedSystem,
            'removed_tokens' => array_values(array_unique($removed)),
            'model' => $response->model,
            'tokens' => $this->tokens($response),
        ];
    }

    





    public function improve(ProviderInterface $provider, string $prompt, array $context = []): array
    {
        $prompt = trim($prompt);
        if ($prompt === '') {
            return $this->error(LangMsg::get('PROMPT_IMPROVER_ACTIONS_PROMPT_EMPTY'));
        }

        $placeholders = $this->normalizeContext($context);
        $systemPrompt = $this->appendContextBlock(
            LangMsg::get('PROMPT_IMPROVER_ACTIONS_SYSTEM_PROMPT'),
            $placeholders,
        );

        $response = $this->chat($provider, $prompt, $systemPrompt);
        if (is_string($response)) {
            return $this->error($response);
        }

        $result = trim($response->content);
        $removed = [];
        if ($placeholders !== []) {
            $allowed = $this->tokenSet($placeholders) + $this->tokenSet($this->extractTokens($prompt));
            $result = $this->stripUnknownTokens($result, $allowed, $removed);
        }

        if ($result === '') {
            return $this->error(LangMsg::get('PROMPT_IMPROVER_ACTIONS_EMPTY_RESPONSE'));
        }

        return [
            'success' => true,
            'prompt' => $result,
            'removed_tokens' => array_values(array_unique($removed)),
            'model' => $response->model,
            'tokens' => $this->tokens($response),
        ];
    }

    







    public function normalizeContext(array $context, bool $withImages = false): array
    {
        $raw = $context['placeholders'] ?? null;
        if (!is_array($raw)) {
            return [];
        }

        
        $unique = [];
        foreach ($raw as $item) {
            if (count($unique) >= self::MAX_PLACEHOLDERS) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }

            $type = $this->scalarString($item['type'] ?? null);
            $key = $this->scalarString($item['key'] ?? null);
            $type = strtolower(trim($type));
            $key = strtoupper(trim($key));
            if (!$this->isKnownToken($type, $key, $withImages) || str_contains($key, '{') || str_contains($key, '}')) {
                continue;
            }

            $hash = $type . ':' . $key;
            if (isset($unique[$hash])) {
                continue;
            }

            $name = trim($this->scalarString($item['name'] ?? null));
            $unique[$hash] = [
                'type' => $type,
                'key' => $key,
                'name' => mb_substr($name, 0, self::MAX_NAME_LENGTH),
            ];
        }

        return array_values($unique);
    }

    


    private function isKnownToken(string $type, string $key, bool $withImages): bool
    {
        if ($type === ModernPlaceholderResolver::TYPE_IMAGE) {
            return $withImages && (new ModernPlaceholderResolver())->imageSource($type, $key) !== null;
        }

        return $type !== '' && $key !== '' && in_array($type, self::ALLOWED_TYPES, true);
    }

    




    public function buildContextBlock(array $placeholders): string
    {
        $fields = [];
        $images = [];
        $steps = [];
        foreach ($placeholders as $placeholder) {
            $line = '- ' . $this->token($placeholder['type'], $placeholder['key']);
            if ($placeholder['name'] !== '') {
                $line .= ' - ' . $placeholder['name'];
            }
            if ($placeholder['type'] === ModernPlaceholderResolver::TYPE_STEP) {
                $steps[] = $line;
            } elseif ($placeholder['type'] === ModernPlaceholderResolver::TYPE_IMAGE) {
                $images[] = $line;
            } else {
                $fields[] = $line;
            }
        }

        $parts = [];
        if ($fields !== []) {
            $parts[] = LangMsg::get('PROMPT_ASSISTANT_CONTEXT_FIELDS_HEADER') . "\n" . implode("\n", $fields);
        }
        if ($images !== []) {
            $parts[] = LangMsg::get('PROMPT_ASSISTANT_CONTEXT_IMAGES_HEADER') . "\n" . implode("\n", $images);
        }
        if ($steps !== []) {
            $parts[] = LangMsg::get('PROMPT_ASSISTANT_CONTEXT_STEPS_HEADER') . "\n" . implode("\n", $steps);
        }
        if ($parts === []) {
            return '';
        }

        return LangMsg::get('PROMPT_ASSISTANT_CONTEXT_RULE') . "\n\n" . implode("\n\n", $parts);
    }

    





    public function parseGenerated(string $content): array
    {
        $content = trim($content);

        foreach ($this->jsonCandidates($content) as $candidate) {
            $decoded = json_decode($candidate, true);
            if (!is_array($decoded) || !isset($decoded['user_prompt']) || !is_string($decoded['user_prompt'])) {
                continue;
            }
            $system = $decoded['system_prompt'] ?? '';

            return [
                'user_prompt' => trim($decoded['user_prompt']),
                'system_prompt' => is_string($system) ? trim($system) : '',
            ];
        }

        return ['user_prompt' => $content, 'system_prompt' => ''];
    }

    





    public function jsonCandidates(string $content): array
    {
        $content = trim($content);
        $candidates = [$content];
        if (preg_match('/```(?:json)?\s*(.*?)```/is', $content, $m)) {
            $candidates[] = trim($m[1]);
        }
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidates[] = substr($content, $start, $end - $start + 1);
        }

        return $candidates;
    }

    





    public function stripUnknownTokens(string $text, array $allowed, array &$removed): string
    {
        $result = preg_replace_callback(
            ModernPlaceholderResolver::PATTERN,
            static function (array $m) use ($allowed, &$removed): string {
                $hash = strtolower($m[1]) . ':' . strtoupper(trim($m[2]));
                if (isset($allowed[$hash])) {
                    return $m[0];
                }
                $removed[] = $m[0];

                return '';
            },
            $text,
        );

        return trim((string) $result);
    }

    




    public function extractTokens(string $text): array
    {
        $list = [];
        foreach ((new ModernPlaceholderResolver())->extractPlaceholders($text) as $placeholder) {
            $list[] = ['type' => $placeholder['type'], 'key' => $placeholder['key']];
        }

        return $list;
    }

    





    public function tokenSet(array $placeholders): array
    {
        $set = [];
        foreach ($placeholders as $placeholder) {
            $set[$placeholder['type'] . ':' . $placeholder['key']] = true;
        }

        return $set;
    }

    


    private function appendContextBlock(string $systemPrompt, array $placeholders): string
    {
        $block = $this->buildContextBlock($placeholders);

        return $block === '' ? $systemPrompt : $systemPrompt . "\n\n" . $block;
    }

    


    private function chat(ProviderInterface $provider, string $message, string $systemPrompt): ProviderResponse|string
    {
        try {
            return $provider->chat($message, $systemPrompt);
        } catch (\Throwable $e) {
            return LangMsg::get('PROMPT_IMPROVER_ACTIONS_PROVIDER_ERROR', ['#MESSAGE#' => $e->getMessage()]);
        }
    }

    


    private function tokens(ProviderResponse $response): array
    {
        return [
            'prompt_tokens' => $response->tokenUsage->promptTokens,
            'completion_tokens' => $response->tokenUsage->completionTokens,
            'total' => $response->tokenUsage->total,
        ];
    }

    


    public function token(string $type, string $key): string
    {
        if ($type === ModernPlaceholderResolver::TYPE_IMAGE) {
            $key = (new ModernPlaceholderResolver())->imageSource($type, $key) ?? $key;
        }

        return '{{' . $type . ':' . $key . '}}';
    }

    private function scalarString(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    


    private function error(string $message): array
    {
        return ['success' => false, 'error' => $message];
    }
}

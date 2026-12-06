<?php


namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PromptReconstructor
{
    
    private const FILE_VALUE_PATTERN = '/^file:\d+(,\d+)*$/';

    
    private const IF_PATTERN = '/\{IF\s+(\{\{\s*[a-z_][a-z_0-9]*\s*:\s*[^}\s][^}]*?\s*\}\})\s*\}((?:(?!\{IF\s).)*?)\{\/IF\}/si';

    private const PLACEHOLDER_PATTERN = '/\{\{\s*[a-z_][a-z_0-9]*\s*:[^}]+\}\}/i';

    









    public function reconstruct(string $template, array $map): string
    {
        $normalized = $this->normalizeMap($map);

        $afterIf = $this->resolveIfBlocks($template, $normalized);
        $substituted = $this->substitutePlaceholders($afterIf, $normalized);
        $cleaned = $this->cleanUnresolved($substituted);

        return trim($cleaned);
    }

    










    private function normalizeMap(array $map): array
    {
        $result = [];
        foreach ($map as $raw => $value) {
            $canonical = $this->canonicalizeRaw((string) $raw);
            if ($canonical === '') {
                continue;
            }
            $result[$canonical] = (string) $value;
        }
        return $result;
    }

    private function canonicalizeRaw(string $raw): string
    {
        if (!preg_match('/\{\{\s*([a-z_][a-z_0-9]*)\s*:\s*([^}\s][^}]*?)\s*\}\}/i', $raw, $m)) {
            return '';
        }
        $type = strtolower($m[1]);
        $key = strtoupper(trim($m[2]));
        return '{{' . $type . ':' . $key . '}}';
    }

    






    private function resolveIfBlocks(string $template, array $map): string
    {
        $maxIterations = 32;
        for ($i = 0; $i < $maxIterations; $i++) {
            $next = preg_replace_callback(
                self::IF_PATTERN,
                function (array $matches) use ($map): string {
                    $canonical = $this->canonicalizeRaw($matches[1]);
                    if ($canonical === '' || !array_key_exists($canonical, $map) || $map[$canonical] === '') {
                        return '';
                    }
                    return $matches[2];
                },
                $template,
            );

            if (!is_string($next) || $next === $template) {
                return $template;
            }
            $template = $next;
        }
        return $template;
    }

    


    private function substitutePlaceholders(string $template, array $map): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            function (array $matches) use ($map): string {
                $canonical = $this->canonicalizeRaw($matches[0]);
                if ($canonical === '' || !array_key_exists($canonical, $map)) {
                    return $matches[0];
                }
                return $this->imageLabel($canonical, $map[$canonical]) ?? $map[$canonical];
            },
            $template,
        );
    }

    



    private function imageLabel(string $canonical, string $value): ?string
    {
        if (preg_match(self::FILE_VALUE_PATTERN, $value) !== 1
            || preg_match('/^\{\{([a-z_][a-z_0-9]*):(.*)\}\}$/s', $canonical, $m) !== 1
        ) {
            return null;
        }

        $type = $m[1];
        if ($type !== ModernPlaceholderResolver::TYPE_IMAGE && $type !== ModernPlaceholderResolver::TYPE_STEP) {
            return null;
        }

        $source = (new ModernPlaceholderResolver())->imageSource($type, $m[2]);
        if ($source === null) {
            return null;
        }

        return LangMsg::get('PROMPT_ENGINE_IMAGE_LABEL', ['#SOURCE#' => $source]);
    }

    private function cleanUnresolved(string $text): string
    {
        $text = (string) preg_replace(self::PLACEHOLDER_PATTERN, '', $text);
        $text = (string) preg_replace('/\{IF\s+[^{}]*\}/', '', $text);
        $text = (string) preg_replace('/\{IF\s+/', '', $text);
        $text = (string) preg_replace('/\{\/IF\}/', '', $text);
        return $text;
    }
}

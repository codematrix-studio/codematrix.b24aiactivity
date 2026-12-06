<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

final class ModelMaskList
{
    
    private array $patterns;

    
    private array $masks;

    


    public function __construct(string $raw)
    {
        $this->masks = self::parse($raw);
        $this->patterns = array_map(self::toPattern(...), $this->masks);
    }

    


    public function matches(string $modelId): bool
    {
        $modelId = trim($modelId);
        if ($modelId === '') {
            return false;
        }

        foreach ($this->patterns as $pattern) {
            if (preg_match($pattern, $modelId) === 1) {
                return true;
            }
        }

        return false;
    }

    


    public function masks(): array
    {
        return $this->masks;
    }

    


    private static function parse(string $raw): array
    {
        $masks = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $line) {
            $mask = mb_strtolower(trim($line));
            if ($mask === '' || str_starts_with($mask, '#')) {
                continue;
            }
            if (!in_array($mask, $masks, true)) {
                $masks[] = $mask;
            }
        }

        return $masks;
    }

    private static function toPattern(string $mask): string
    {
        $parts = array_map(static fn(string $part): string => preg_quote($part, '~'), explode('*', $mask));

        return '~^' . implode('.*', $parts) . '$~iu';
    }
}

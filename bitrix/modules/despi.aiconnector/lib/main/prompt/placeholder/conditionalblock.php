<?php


namespace Despi\Aiconnector\Main\Prompt\Placeholder;

class ConditionalBlock
{
    




    private const PATTERN = '/\{IF\s+\{\{\s*([a-z_][a-z_0-9]*)\s*:\s*([^}\s][^}]*?)\s*\}\}\s*\}((?:(?!\{IF\s).)*?)\{\/IF\}/si';

    public function __construct(
        private readonly ModernPlaceholderResolver $resolver = new ModernPlaceholderResolver(),
    ) {}

    









    public function process(string $template, array $data): string
    {
        $maxIterations = 32;
        for ($i = 0; $i < $maxIterations; $i++) {
            $next = preg_replace_callback(
                self::PATTERN,
                function (array $matches) use ($data): string {
                    $value = $this->resolver->resolveValue($matches[1], $matches[2], $data);
                    if ($value === null || $value === '') {
                        return '';
                    }
                    return $matches[3];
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
}

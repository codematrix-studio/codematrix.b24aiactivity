<?php


namespace Despi\Aiconnector\Main\Postprocessor;

class CodeFenceStripper implements PostprocessorInterface
{
    




    public function __construct(
        private readonly array $languages = [],
        private readonly bool $stripOnlyFullWrap = true,
    ) {}

    public function process(string $content): string
    {
        $trimmed = trim($content);
        if ($trimmed === '') {
            return $content;
        }

        if (preg_match('/\A```([A-Za-z0-9_+\-]*)[ \t]*\R(.*?)\R?[ \t]*```\z/su', $trimmed, $matches) === 1) {
            if ($this->languageAllowed($matches[1])) {
                return $matches[2];
            }
            return $content;
        }

        if ($this->stripOnlyFullWrap) {
            return $content;
        }

        if (preg_match('/```([A-Za-z0-9_+\-]*)[ \t]*\R(.*?)\R?[ \t]*```/su', $content, $matches) === 1) {
            if ($this->languageAllowed($matches[1])) {
                return $matches[2];
            }
        }

        return $content;
    }

    public function getName(): string
    {
        return 'code_fence_strip';
    }

    private function languageAllowed(string $language): bool
    {
        if ($this->languages === []) {
            return true;
        }
        $needle = strtolower($language);
        foreach ($this->languages as $allowed) {
            if (strtolower($allowed) === $needle) {
                return true;
            }
        }
        return false;
    }
}

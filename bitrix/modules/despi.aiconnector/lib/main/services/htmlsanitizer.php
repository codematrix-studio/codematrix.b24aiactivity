<?php


namespace Despi\Aiconnector\Main\Services;

class HtmlSanitizer
{
    
    private const MARKUP_PATTERN = '/<[a-z][a-z0-9]*(\s[^>]*)?\s*\/?>/i';

    public function containsMarkup(string $value): bool
    {
        return preg_match(self::MARKUP_PATTERN, $value) === 1;
    }

    public function sanitize(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $sanitizer = new \CBXSanitizer();
        $sanitizer->SetLevel(\CBXSanitizer::SECURE_LEVEL_MIDDLE);
        
        
        $sanitizer->DeleteSanitizedTags(true);
        
        
        $sanitizer->ApplyDoubleEncode(false);

        return $sanitizer->SanitizeHtml($html);
    }
}

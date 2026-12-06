<?php


namespace Despi\Aiconnector\Main\Iblock;

use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Services\HtmlSanitizer;

final class HtmlTextComposer
{
    

















    public static function compose(
        string $newValue,
        mixed $previousValue,
        string $previousTextType,
        \Closure $merge,
        TargetTextType $textType,
        bool $sanitizeHtml = true,
    ): ?array {
        $finalValue = $merge($newValue, $previousValue);
        if ($finalValue === null) {
            return null;
        }

        $type = self::resolveTextType($finalValue, $textType);
        if ($type === 'html' && $sanitizeHtml) {
            $previousForHtml = $previousValue;
            if ($previousTextType !== 'html' && is_string($previousValue) && $previousValue !== '') {
                $previousForHtml = htmlspecialcharsbx($previousValue);
            }

            $finalValue = $merge((new HtmlSanitizer())->sanitize($newValue), $previousForHtml);
            if ($finalValue === null) {
                return null;
            }
        }

        return ['value' => $finalValue, 'type' => $type];
    }

    



    public static function resolveTextType(string $value, TargetTextType $textType): string
    {
        return match ($textType) {
            TargetTextType::Text => 'text',
            TargetTextType::Html => 'html',
            TargetTextType::Auto => (new HtmlSanitizer())->containsMarkup($value) ? 'html' : 'text',
        };
    }
}

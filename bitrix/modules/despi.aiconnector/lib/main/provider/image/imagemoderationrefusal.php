<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageModerationRefusal
{
    
    public const REASON_MAX_LENGTH = 500;

    





    public const MODERATION_CODES = [
        'moderation_blocked',
        'content_policy_violation',
        'content_filter',
        'refusal',
        'moderation',
        'guardrail',
        'guard_blocked',
    ];

    
    private const MODERATION_TEXT_PATTERN = '/moderat|content[\s_-]*polic|content[\s_-]*filter|nsfw|censor|guard[\s_-]*blocked|guardrail|safety[\s_-]*(?:system|filter|check)/i';

    





    public static function exception(string $reason = '', int $httpStatus = 0): ProviderException
    {
        return new ProviderException($httpStatus, self::message($reason), ProviderErrorScope::StepFatal);
    }

    


    public static function message(string $reason = ''): string
    {
        $reason = self::clip($reason);

        return $reason !== ''
            ? LangMsg::get('IMAGE_MODERATION_REFUSAL_WITH_REASON', ['#REASON#' => $reason])
            : LangMsg::get('IMAGE_MODERATION_REFUSAL_NO_REASON');
    }

    


    public static function clip(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            $reason = mb_substr($reason, 0, self::REASON_MAX_LENGTH) . '…';
        }

        return $reason;
    }

    


    public static function isModerationCode(mixed $code): bool
    {
        return is_string($code) && in_array(strtolower(trim($code)), self::MODERATION_CODES, true);
    }

    


    public static function isModerationText(string $text): bool
    {
        return $text !== '' && preg_match(self::MODERATION_TEXT_PATTERN, $text) === 1;
    }
}

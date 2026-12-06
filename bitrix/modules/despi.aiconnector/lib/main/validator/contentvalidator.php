<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ContentValidator implements ValidatorInterface
{
    
    public const ALLOWED_DELIMITERS = ['/', '#', '~'];

    
    public const ALLOWED_MODIFIERS = ['i', 'm', 's', 'x', 'u', 'U', 'D', 'A'];

    
    public const BACKTRACK_LIMIT = 100000;

    
    private const LIMIT_ERRORS = [
        PREG_BACKTRACK_LIMIT_ERROR,
        PREG_RECURSION_LIMIT_ERROR,
        PREG_JIT_STACKLIMIT_ERROR,
    ];

    




    public function __construct(
        private readonly array $forbiddenPhrases = [],
        private readonly array $requiredPhrases = [],
        private readonly array $patterns = [],
    ) {}

    




    public static function checkPattern(string $pattern): ?string
    {
        $delimiter = substr($pattern, 0, 1);
        if ($delimiter === '' || !in_array($delimiter, self::ALLOWED_DELIMITERS, true)) {
            return LangMsg::get('CONTENT_VALIDATOR_PATTERN_BAD_DELIMITER', ['#PATTERN#' => $pattern]);
        }

        $closing = strrpos($pattern, $delimiter);
        if ($closing === false || $closing === 0) {
            return LangMsg::get('CONTENT_VALIDATOR_PATTERN_BAD_DELIMITER', ['#PATTERN#' => $pattern]);
        }
        if ($closing === 1) {
            return LangMsg::get('CONTENT_VALIDATOR_PATTERN_EMPTY_BODY', ['#PATTERN#' => $pattern]);
        }

        $modifiers = substr($pattern, $closing + 1);
        $length = strlen($modifiers);
        for ($i = 0; $i < $length; $i++) {
            $modifier = $modifiers[$i];
            if (!in_array($modifier, self::ALLOWED_MODIFIERS, true)) {
                return LangMsg::get('CONTENT_VALIDATOR_PATTERN_BAD_MODIFIER', [
                    '#PATTERN#' => $pattern,
                    '#MODIFIER#' => $modifier,
                ]);
            }
        }

        if (@preg_match($pattern, '') === false) {
            return LangMsg::get('CONTENT_VALIDATOR_PATTERN_NOT_COMPILED', ['#PATTERN#' => $pattern]);
        }

        return null;
    }

    public static function isSafePattern(string $pattern): bool
    {
        return self::checkPattern($pattern) === null;
    }

    public function validate(string $content): ValidationResult
    {
        $contentLower = mb_strtolower($content);

        foreach ($this->forbiddenPhrases as $phrase) {
            if (mb_strpos($contentLower, mb_strtolower($phrase)) !== false) {
                return ValidationResult::failure(
                    $this->getName(),
                    LangMsg::get('CONTENT_VALIDATOR_FORBIDDEN_PHRASE', ['#PHRASE#' => $phrase]),
                );
            }
        }

        foreach ($this->requiredPhrases as $phrase) {
            if (mb_strpos($contentLower, mb_strtolower($phrase)) === false) {
                return ValidationResult::failure(
                    $this->getName(),
                    LangMsg::get('CONTENT_VALIDATOR_REQUIRED_PHRASE', ['#PHRASE#' => $phrase]),
                );
            }
        }

        foreach ($this->patterns as $pattern) {
            $problem = self::checkPattern($pattern);
            if ($problem !== null) {
                return ValidationResult::failure($this->getName(), $problem);
            }

            $matched = self::matchLimited($pattern, $content);
            if ($matched === false) {
                $phraseId = in_array(preg_last_error(), self::LIMIT_ERRORS, true)
                    ? 'CONTENT_VALIDATOR_PATTERN_TOO_COMPLEX'
                    : 'CONTENT_VALIDATOR_PATTERN_EXEC_ERROR';
                return ValidationResult::failure(
                    $this->getName(),
                    LangMsg::get($phraseId, ['#PATTERN#' => $pattern]),
                );
            }
            if ($matched !== 1) {
                return ValidationResult::failure(
                    $this->getName(),
                    LangMsg::get('CONTENT_VALIDATOR_PATTERN_MISMATCH', ['#PATTERN#' => $pattern]),
                );
            }
        }

        return ValidationResult::success($this->getName());
    }

    public function getName(): string
    {
        return 'content';
    }

    




    private static function matchLimited(string $pattern, string $content): int|false
    {
        $previous = ini_get('pcre.backtrack_limit');
        $current = is_string($previous) && is_numeric($previous) ? (int)$previous : 0;
        $lowered = $current <= 0 || $current > self::BACKTRACK_LIMIT;

        if ($lowered) {
            ini_set('pcre.backtrack_limit', (string)self::BACKTRACK_LIMIT);
        }

        try {
            return @preg_match($pattern, $content);
        } finally {
            if ($lowered && is_string($previous)) {
                ini_set('pcre.backtrack_limit', $previous);
            }
        }
    }
}

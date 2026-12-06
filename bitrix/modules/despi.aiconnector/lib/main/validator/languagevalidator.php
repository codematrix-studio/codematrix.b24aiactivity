<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class LanguageValidator implements ValidatorInterface
{
    public const LANG_RU = 'ru';
    public const LANG_EN = 'en';

    public const DEFAULT_MIN_PERCENT = 50;

    private const ALPHABET_PATTERNS = [
        self::LANG_RU => '/\p{Cyrillic}/u',
        self::LANG_EN => '/[A-Za-z]/u',
    ];

    public function __construct(
        private readonly string $expectedLanguage,
        private readonly int $minPercent = self::DEFAULT_MIN_PERCENT,
    ) {}

    public function validate(string $content): ValidationResult
    {
        $pattern = self::ALPHABET_PATTERNS[$this->expectedLanguage] ?? null;
        if ($pattern === null) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LANGUAGE_VALIDATOR_UNSUPPORTED_LANGUAGE', ['#LANG#' => $this->expectedLanguage]),
            );
        }

        $stripped = strip_tags($content);
        $lettersOnly = preg_replace('/[\s\d\p{P}\p{S}]+/u', '', $stripped);
        if ($lettersOnly === null || mb_strlen($lettersOnly) === 0) {
            return ValidationResult::failure($this->getName(), LangMsg::get('LANGUAGE_VALIDATOR_NO_LETTERS'));
        }

        $totalLetters = mb_strlen($lettersOnly);
        preg_match_all($pattern, $lettersOnly, $matches);
        $matchedLetters = count($matches[0]);

        $percent = (int) round(($matchedLetters / $totalLetters) * 100);

        if ($percent < $this->minPercent) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LANGUAGE_VALIDATOR_LANGUAGE_MISMATCH', [
                    '#LANG#' => $this->expectedLanguage,
                    '#PERCENT#' => (string)$percent,
                    '#MIN_PERCENT#' => (string)$this->minPercent,
                ]),
            );
        }

        return ValidationResult::success($this->getName());
    }

    public function getName(): string
    {
        return 'language';
    }
}

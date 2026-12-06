<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class LengthValidator implements ValidatorInterface
{
    public function __construct(
        private readonly ?int $minChars = null,
        private readonly ?int $maxChars = null,
        private readonly ?int $minWords = null,
        private readonly ?int $maxWords = null,
    ) {}

    public function validate(string $content): ValidationResult
    {
        $charCount = mb_strlen($content);
        $words = preg_split('/\s+/u', trim($content), -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = $words !== false ? count($words) : 0;

        if ($this->minChars !== null && $charCount < $this->minChars) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LENGTH_VALIDATOR_TOO_SHORT_CHARS', [
                    '#COUNT#' => (string)$charCount,
                    '#MIN#' => (string)$this->minChars,
                ]),
            );
        }

        if ($this->maxChars !== null && $charCount > $this->maxChars) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LENGTH_VALIDATOR_TOO_LONG_CHARS', [
                    '#COUNT#' => (string)$charCount,
                    '#MAX#' => (string)$this->maxChars,
                ]),
            );
        }

        if ($this->minWords !== null && $wordCount < $this->minWords) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LENGTH_VALIDATOR_TOO_FEW_WORDS', [
                    '#COUNT#' => (string)$wordCount,
                    '#MIN#' => (string)$this->minWords,
                ]),
            );
        }

        if ($this->maxWords !== null && $wordCount > $this->maxWords) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('LENGTH_VALIDATOR_TOO_MANY_WORDS', [
                    '#COUNT#' => (string)$wordCount,
                    '#MAX#' => (string)$this->maxWords,
                ]),
            );
        }

        return ValidationResult::success($this->getName());
    }

    public function getName(): string
    {
        return 'length';
    }
}

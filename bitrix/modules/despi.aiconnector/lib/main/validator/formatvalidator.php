<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class FormatValidator implements ValidatorInterface
{
    public const FORMAT_PLAIN_TEXT = 'plain_text';
    public const FORMAT_HTML = 'html';
    public const FORMAT_JSON = 'json';

    public function __construct(
        private readonly string $expectedFormat = self::FORMAT_PLAIN_TEXT,
    ) {}

    public function validate(string $content): ValidationResult
    {
        return match ($this->expectedFormat) {
            self::FORMAT_PLAIN_TEXT => $this->validatePlainText($content),
            self::FORMAT_HTML => $this->validateHtml($content),
            self::FORMAT_JSON => $this->validateJson($content),
            default => ValidationResult::failure(
                $this->getName(),
                LangMsg::get('FORMAT_VALIDATOR_UNKNOWN_FORMAT', ['#FORMAT#' => $this->expectedFormat]),
            ),
        };
    }

    public function getName(): string
    {
        return 'format';
    }

    private function validatePlainText(string $content): ValidationResult
    {
        if (preg_match('/<[a-z][a-z0-9]*(\s[^>]*)?\s*\/?>/i', $content) === 1) {
            return ValidationResult::failure($this->getName(), LangMsg::get('FORMAT_VALIDATOR_HTML_PRESENT'));
        }

        if (preg_match('/^#{1,6}\s|^\*{1,3}[^*]|\[.*?\]\(.*?\)|```/m', $content) === 1) {
            return ValidationResult::failure($this->getName(), LangMsg::get('FORMAT_VALIDATOR_MARKDOWN_PRESENT'));
        }

        return ValidationResult::success($this->getName());
    }

    private function validateHtml(string $content): ValidationResult
    {
        if (preg_match('/<[a-z][a-z0-9]*(\s[^>]*)?\s*\/?>/i', $content) !== 1) {
            return ValidationResult::failure($this->getName(), LangMsg::get('FORMAT_VALIDATOR_HTML_MISSING'));
        }

        return ValidationResult::success($this->getName());
    }

    private function validateJson(string $content): ValidationResult
    {
        json_decode($content);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ValidationResult::failure(
                $this->getName(),
                LangMsg::get('FORMAT_VALIDATOR_INVALID_JSON', ['#ERROR#' => json_last_error_msg()]),
            );
        }

        return ValidationResult::success($this->getName());
    }
}

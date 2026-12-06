<?php


namespace Despi\Aiconnector\Core\Settings\Core\Validators;

use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\ArgumentOutOfRangeException;

use Despi\Aiconnector\Core\Settings\Core\SettingsTypes;

class SettingsValidator
{
    private ValueValidator $valueValidator;

    public function __construct(ValueValidator $valueValidator = null)
    {
        $this->valueValidator = $valueValidator ?? new ValueValidator();
    }

    
    public function validateValue(mixed $value, SettingsTypes $type): bool|int|float|string|array|\stdClass|null
    {
        return $this->valueValidator->validate($value, $type);
    }

    public function validateCode(string $code): void
    {
        if (empty($code)) {
            throw new ArgumentNullException('code');
        }
    }

    public function validateProfileId(int $profileId): void
    {
        if ($profileId <= 0) {
            throw new ArgumentOutOfRangeException('profileId');
        }
    }
}

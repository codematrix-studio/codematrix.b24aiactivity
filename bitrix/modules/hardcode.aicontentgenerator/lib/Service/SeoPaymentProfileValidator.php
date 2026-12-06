<?php

namespace Hardcode\AiContentGenerator\Service;

class SeoPaymentProfileValidator
{
    public const TYPE_LEGAL = 'legal_entity';
    public const TYPE_IE = 'individual_entrepreneur';
    public const TYPE_INDIVIDUAL = 'individual';

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function sanitize(array $fields): array
    {
        $sanitized = [];
        foreach ($fields as $key => $value) {
            $sanitized[(string)$key] = trim((string)$value);
        }

        foreach (['inn', 'kpp', 'bank_bik', 'bank_account'] as $numericKey) {
            if (!isset($sanitized[$numericKey])) {
                continue;
            }
            $sanitized[$numericKey] = preg_replace('/\D+/', '', $sanitized[$numericKey]) ?? '';
        }

        if (isset($sanitized['phone'])) {
            $sanitized['phone'] = self::normalizePhone((string)$sanitized['phone']);
        }

        foreach (['contact_email', 'email'] as $emailKey) {
            if (isset($sanitized[$emailKey])) {
                $sanitized[$emailKey] = mb_strtolower($sanitized[$emailKey]);
            }
        }

        return $sanitized;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function assertValid(array $fields, ?string $type = null): void
    {
        $fields = self::sanitize($fields);
        $type = $type ?? (string)($fields['type'] ?? self::TYPE_LEGAL);
        $errors = self::collectErrors($fields, $type);

        if ($errors !== []) {
            throw new \RuntimeException(implode(' ', $errors));
        }
    }

    /**
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function collectErrors(array $fields, ?string $type = null): array
    {
        $type = $type ?? (string)($fields['type'] ?? self::TYPE_LEGAL);

        return match ($type) {
            self::TYPE_IE => self::collectLegalEntityErrors($fields, true),
            self::TYPE_INDIVIDUAL => self::collectIndividualErrors($fields),
            default => self::collectLegalEntityErrors($fields, false),
        };
    }

    /**
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    private static function collectLegalEntityErrors(array $fields, bool $isIe): array
    {
        $errors = [];

        foreach (['legal_name', 'legal_address', 'bank_name'] as $required) {
            if (($fields[$required] ?? '') === '') {
                $errors[] = self::label($required) . ': поле обязательно для заполнения.';
            }
        }

        $inn = $fields['inn'] ?? '';
        if ($inn === '') {
            $errors[] = self::label('inn') . ': поле обязательно для заполнения.';
        } elseif (!preg_match($isIe ? '/^\d{12}$/' : '/^\d{10}$/', $inn)) {
            $errors[] = self::label('inn') . ': укажите ' . ($isIe ? '12' : '10') . ' цифр.';
        }

        if (!$isIe) {
            $kpp = $fields['kpp'] ?? '';
            if ($kpp === '') {
                $errors[] = self::label('kpp') . ': поле обязательно для заполнения.';
            } elseif (!preg_match('/^\d{9}$/', $kpp)) {
                $errors[] = self::label('kpp') . ': укажите ровно 9 цифр.';
            }
        }

        foreach (['bank_bik' => 9, 'bank_account' => 20] as $key => $length) {
            $value = $fields[$key] ?? '';
            if ($value === '') {
                $errors[] = self::label($key) . ': поле обязательно для заполнения.';
            } elseif (!preg_match('/^\d{' . $length . '}$/', $value)) {
                $errors[] = self::label($key) . ': укажите ровно ' . $length . ' цифр.';
            }
        }

        $email = $fields['contact_email'] ?? '';
        if ($email === '') {
            $errors[] = self::label('contact_email') . ': поле обязательно для заполнения.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = self::label('contact_email') . ': укажите корректный email.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    private static function collectIndividualErrors(array $fields): array
    {
        $errors = [];

        if (($fields['full_name'] ?? '') === '') {
            $errors[] = 'ФИО: поле обязательно для заполнения.';
        }

        $email = $fields['email'] ?? '';
        if ($email === '') {
            $errors[] = 'Email: поле обязательно для заполнения.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email: укажите корректный адрес.';
        }

        if (($fields['phone'] ?? '') === '') {
            $errors[] = 'Телефон: поле обязательно для заполнения.';
        } elseif (!self::isValidPhone((string)$fields['phone'])) {
            $errors[] = 'Телефон: укажите номер в формате +7 (9XX) XXX-XX-XX.';
        }

        return $errors;
    }

    private static function isValidPhone(string $phone): bool
    {
        $phone = preg_replace('/[\s()-]+/', '', trim($phone)) ?? '';

        return (bool)preg_match('/^\+7\d{10}$/', $phone);
    }

    private static function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }

        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        if ($hasPlus) {
            return '+' . $digits;
        }

        if (str_starts_with($digits, '8') && strlen($digits) === 11) {
            return '+7' . substr($digits, 1);
        }

        if (str_starts_with($digits, '7') && strlen($digits) === 11) {
            return '+' . $digits;
        }

        if (strlen($digits) === 10) {
            return '+7' . $digits;
        }

        return '+' . $digits;
    }

    private static function label(string $field): string
    {
        return match ($field) {
            'legal_name' => 'Наименование',
            'inn' => 'ИНН',
            'kpp' => 'КПП',
            'legal_address' => 'Юридический адрес',
            'contact_email' => 'Email',
            'bank_name' => 'Банк',
            'bank_bik' => 'БИК',
            'bank_account' => 'Расчётный счёт',
            default => $field,
        };
    }
}

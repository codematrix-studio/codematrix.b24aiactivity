<?php

namespace Hardcode\AiContentGenerator\Service;

class SeoPayerLegalValidator
{
    private const FIELD_LABELS = [
        'legal_name' => 'Наименование',
        'inn' => 'ИНН',
        'kpp' => 'КПП',
        'legal_address' => 'Юридический адрес',
        'contact_email' => 'Email',
        'bank_name' => 'Банк',
        'bank_bik' => 'БИК',
        'bank_account' => 'Расчётный счёт',
    ];

    /**
     * @param array<string, mixed> $fields
     * @return array<string, string>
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

        if (isset($sanitized['contact_email'])) {
            $sanitized['contact_email'] = mb_strtolower($sanitized['contact_email']);
        }

        return $sanitized;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function assertValid(array $fields): void
    {
        $fields = self::sanitize($fields);
        $errors = self::collectErrors($fields);

        if ($errors !== []) {
            throw new \RuntimeException(implode(' ', $errors));
        }
    }

    /**
     * @param array<string, string> $fields
     * @return list<string>
     */
    public static function collectErrors(array $fields): array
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
        } elseif (!preg_match('/^\d{10}$/', $inn)) {
            $errors[] = self::label('inn') . ': укажите 10 цифр (для юридического лица).';
        }

        $kpp = $fields['kpp'] ?? '';
        if ($kpp === '') {
            $errors[] = self::label('kpp') . ': поле обязательно для заполнения.';
        } elseif (!preg_match('/^\d{9}$/', $kpp)) {
            $errors[] = self::label('kpp') . ': укажите ровно 9 цифр.';
        }

        $bik = $fields['bank_bik'] ?? '';
        if ($bik === '') {
            $errors[] = self::label('bank_bik') . ': поле обязательно для заполнения.';
        } elseif (!preg_match('/^\d{9}$/', $bik)) {
            $errors[] = self::label('bank_bik') . ': укажите ровно 9 цифр.';
        }

        $account = $fields['bank_account'] ?? '';
        if ($account === '') {
            $errors[] = self::label('bank_account') . ': поле обязательно для заполнения.';
        } elseif (!preg_match('/^\d{20}$/', $account)) {
            $errors[] = self::label('bank_account') . ': укажите ровно 20 цифр.';
        }

        $email = $fields['contact_email'] ?? '';
        if ($email === '') {
            $errors[] = self::label('contact_email') . ': поле обязательно для заполнения.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = self::label('contact_email') . ': укажите корректный email (например, billing@company.ru).';
        }

        return $errors;
    }

    private static function label(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? $field;
    }
}

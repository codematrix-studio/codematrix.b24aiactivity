<?php

namespace Hardcode\AiContentGenerator\Service;

use Hardcode\AiContentGenerator\Config\Options;

class SeoApiCatalogService
{
    private const CACHE_TTL_SEC = 86400;

    public static function getLocale(): string
    {
        if (defined('LANGUAGE_ID') && LANGUAGE_ID !== '') {
            return LANGUAGE_ID === 'en' ? 'en' : 'ru';
        }

        return 'ru';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getErrorCatalog(bool $forceRefresh = false): array
    {
        return self::loadCatalog('seo_error_catalog_cache', 'seo_error_catalog_cache_ts', '/api/external/meta/error-catalog', $forceRefresh);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getSuccessCatalog(bool $forceRefresh = false): array
    {
        return self::loadCatalog('seo_success_catalog_cache', 'seo_success_catalog_cache_ts', '/api/external/meta/success-catalog', $forceRefresh);
    }

    public static function translateErrorCode(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '';
        }

        foreach (self::getErrorCatalog() as $entry) {
            if ((string)($entry['code'] ?? '') === $code) {
                $message = trim((string)($entry['message'] ?? ''));

                return $message !== '' ? $message : $code;
            }
        }

        return self::fallbackErrorLabel($code);
    }

    public static function translateSuccessCode(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '';
        }

        foreach (self::getSuccessCatalog() as $entry) {
            if ((string)($entry['code'] ?? '') === $code) {
                $message = trim((string)($entry['message'] ?? ''));

                return $message !== '' ? $message : $code;
            }
        }

        return '';
    }

    /**
     * @param list<string> $codes
     */
    public static function translateValidationCodes(array $codes): string
    {
        $parts = [];
        foreach ($codes as $code) {
            $code = trim((string)$code);
            if ($code === '') {
                continue;
            }
            $parts[] = self::translateErrorCode($code);
        }

        return implode('; ', array_values(array_filter($parts)));
    }

    /**
     * @param array<string, mixed> $decoded
     */
    public static function formatHttpError(array $decoded, int $status): string
    {
        $code = trim((string)($decoded['code'] ?? ''));
        $message = trim((string)($decoded['message'] ?? ''));
        if ($message === '' && $code !== '') {
            $message = self::translateErrorCode($code);
        }

        $errors = $decoded['errors'] ?? null;
        $fieldPart = '';
        if (is_array($errors) && $errors !== []) {
            $fieldPart = self::formatFieldErrors($errors);
        }
        if ($fieldPart === '') {
            $validation = $decoded['validation'] ?? null;
            if (is_array($validation) && ($validation['missing'] ?? $validation['invalid'] ?? null)) {
                $fieldPart = self::formatValidation($validation);
            }
        }

        $hint = trim((string)($decoded['hint'] ?? ''));
        if ($message !== '' && $fieldPart !== '') {
            if ($hint !== '') {
                $message .= ' ' . $hint;
            }

            return rtrim($message, '.') . '. ' . $fieldPart;
        }

        if ($message !== '') {
            if ($hint !== '') {
                $message .= ' ' . $hint;
            }

            return $message;
        }

        if ($fieldPart !== '') {
            return $fieldPart;
        }

        if ($status >= 500) {
            $errorId = trim((string)($decoded['error_id'] ?? ''));
            $suffix = $errorId !== '' ? ' (код ' . $errorId . ')' : '';

            return 'Внутренняя ошибка SEO-сервиса (HTTP ' . $status . ')' . $suffix
                . '. Повторите позже или обратитесь в поддержку SEO PRO.';
        }

        return 'HTTP ' . $status;
    }

    /**
     * @param array<string, mixed> $validation
     */
    public static function formatValidation(array $validation): string
    {
        $parts = [];
        $missing = (array)($validation['missing'] ?? []);
        if ($missing !== []) {
            $labels = array_map(
                static fn($field): string => self::apiFieldLabel((string)$field),
                $missing
            );
            $parts[] = 'Не заполнено: ' . implode(', ', $labels);
        }

        foreach ((array)($validation['invalid'] ?? []) as $field => $codes) {
            $text = self::translateValidationCodes((array)$codes);
            if ($text === '') {
                $text = implode(', ', array_map('strval', (array)$codes));
            }
            $parts[] = self::apiFieldLabel((string)$field) . ': ' . $text;
        }

        return $parts !== [] ? implode('. ', $parts) : 'Ошибка проверки входных данных';
    }

    /**
     * @param array<string, mixed>|null $failure
     */
    public static function formatFailure(?array $failure): string
    {
        if (!is_array($failure) || $failure === []) {
            return '';
        }

        $code = trim((string)($failure['code'] ?? ''));
        $message = trim((string)($failure['message'] ?? ''));
        if ($message === '' && $code !== '') {
            $message = self::translateErrorCode($code);
        }
        $hint = trim((string)($failure['hint'] ?? ''));
        if ($message !== '' && $hint !== '') {
            $message .= ' ' . $hint;
        }

        return $message !== '' ? $message : ($code !== '' ? $code : 'Ошибка генерации SEO PRO');
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function formatJobError(array $data): string
    {
        $validation = $data['validation'] ?? null;
        if (is_array($validation) && ($validation['missing'] ?? $validation['invalid'] ?? null)) {
            return self::formatValidation($validation);
        }

        $failure = self::formatFailure(is_array($data['failure'] ?? null) ? $data['failure'] : null);
        if ($failure !== '') {
            return $failure;
        }

        $statusDescription = trim((string)($data['status_description'] ?? ''));

        return $statusDescription !== '' ? $statusDescription : 'Ошибка SEO PRO';
    }

    /**
     * @param array<string, mixed> $response
     */
    public static function extractSuccessMessage(array $response): string
    {
        $code = trim((string)($response['code'] ?? ''));
        $message = trim((string)($response['message'] ?? ''));
        if ($message === '' && $code !== '') {
            $message = self::translateSuccessCode($code);
        }

        return $message;
    }

    /**
     * @param array<string, mixed> $errors
     */
    private static function formatFieldErrors(array $errors): string
    {
        $parts = [];
        foreach ($errors as $field => $codes) {
            if (!is_array($codes)) {
                $codes = [(string)$codes];
            }
            $text = self::translateValidationCodes($codes);
            if ($text === '') {
                $text = implode(', ', array_map('strval', (array)$codes));
            }
            $parts[] = self::apiFieldLabel((string)$field) . ': ' . $text;
        }

        return implode(' ', $parts);
    }

    private static function apiFieldLabel(string $field): string
    {
        $map = [
            'legal_name' => 'Наименование',
            'inn' => 'ИНН',
            'kpp' => 'КПП',
            'legal_address' => 'Юридический адрес',
            'contact_email' => 'Email',
            'contact_phone' => 'Телефон',
            'shop_name' => 'Название магазина',
            'shop_url' => 'URL магазина',
            'additional_domains' => 'Дополнительные домены',
            'website' => 'Honeypot',
            'captcha_token' => 'Captcha',
            'bitrix_license_key' => 'Лицензионный ключ Bitrix',
            'idempotency_key' => 'Ключ идемпотентности',
            'bank_name' => 'Банк',
            'bank_bik' => 'БИК',
            'bank_account' => 'Расчётный счёт',
            'quantity' => 'Количество ГЕН',
            'product_name' => 'Название товара',
            'specifications' => 'Характеристики',
            'product_url' => 'URL товара',
            'our_product' => 'URL товара',
            'service' => 'Сервис',
            'source' => 'Источник данных',
        ];

        return $map[$field] ?? $field;
    }

    private static function fallbackErrorLabel(string $code): string
    {
        $known = [
            'required' => 'Поле обязательно для заполнения',
            'invalid_format' => 'Некорректный формат',
            'prohibited' => 'Поле запрещено в этом режиме',
            'captcha_required' => 'Пройдите проверку captcha',
            'captcha_failed' => 'Проверка captcha не пройдена',
            'integer' => 'Ожидалось целое число',
            'out_of_range' => 'Значение вне допустимого диапазона',
            'invalid_value' => 'Некорректное значение',
            'contact_email_taken' => 'Email уже используется для регистрации магазина.',
            'shop_url_taken' => 'URL магазина уже зарегистрирован в SEO PRO.',
            'domain_taken' => 'Домен уже зарегистрирован в SEO PRO.',
            'shop_domain_taken' => 'Домен уже зарегистрирован в SEO PRO.',
            'presale_billing_hold_failed' => 'Не удалось зарезервировать средства для проверки',
            'amount_below_minimum_deposit' => 'Сумма счёта ниже минимального порога',
            'insufficient_gen' => 'Недостаточно ГЕН на балансе',
            'payer_legal_removed' => 'Эндпоинт payer-legal удалён, используйте payment-profiles',
            'bitrix_partner_error' => 'Не удалось синхронизировать статус с маркетплейсом',
            'bitrix_partner_unavailable' => 'Маркетплейс Bitrix временно недоступен',
            'module_binding_invalid' => 'Привязка модуля недействительна',
            'marketplace_subscription_inactive' => 'Подписка модуля в маркетплейсе неактивна',
        ];

        return $known[$code] ?? $code;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function loadCatalog(string $cacheKey, string $cacheTsKey, string $path, bool $forceRefresh): array
    {
        if (!$forceRefresh && Options::get($cacheKey) !== '') {
            $cachedTs = (int)Options::get($cacheTsKey, '0');
            if ($cachedTs > 0 && (time() - $cachedTs) < self::CACHE_TTL_SEC) {
                $decoded = json_decode(Options::get($cacheKey), true);

                return is_array($decoded) ? $decoded : [];
            }
        }

        if (!SeoExternalService::isConfigured()) {
            $cached = Options::get($cacheKey);

            return $cached !== '' ? (json_decode($cached, true) ?: []) : [];
        }

        try {
            $locale = self::getLocale();
            $response = SeoExternalService::requestApi('GET', $path . '?locale=' . rawurlencode($locale));
            $items = (array)($response['data'] ?? []);
            Options::set($cacheKey, json_encode($items, JSON_UNESCAPED_UNICODE));
            Options::set($cacheTsKey, (string)time());

            return $items;
        } catch (\Throwable) {
            $cached = Options::get($cacheKey);

            return $cached !== '' ? (json_decode($cached, true) ?: []) : [];
        }
    }
}

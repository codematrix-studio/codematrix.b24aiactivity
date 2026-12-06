<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\OAuth;

use Bitrix\Main\Context;
use Regiomedia\AgentGate\Config;

/**
 * Служебные адреса входа через окно согласия: описания сервера, регистрация
 * программ, выдача пропусков. Кук и сессий здесь нет, поэтому ответы открыты
 * для запросов с любых сайтов.
 */
final class Endpoints
{
    /** Описания по адресам /.well-known/oauth-…: какой сервер авторизации у шлюза и что он умеет. */
    public static function wellKnown(): void
    {
        self::guard(['GET']);
        $path = (string) parse_url((string) Context::getCurrent()->getServer()->getRequestUri(), PHP_URL_PATH);
        if (strpos($path, 'oauth-protected-resource') !== false) {
            self::json(200, Provider::resourceMetadata(), true);
        }
        if (strpos($path, 'oauth-authorization-server') !== false) {
            self::json(200, Provider::serverMetadata(), true);
        }
        self::json(404, ['error' => 'not_found']);
    }

    public static function register(): void
    {
        self::guard(['POST']);
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            self::json(400, ['error' => 'invalid_client_metadata', 'error_description' => 'JSON body expected']);
        }
        [$status, $response] = Provider::register($body);
        self::json($status, $response);
    }

    public static function token(): void
    {
        self::guard(['POST']);
        [$status, $response] = Provider::token($_POST);
        self::json($status, $response);
    }

    /** Общие проверки: метод, HTTPS, включён ли вход через окно согласия. */
    private static function guard(array $methods): void
    {
        $method = Context::getCurrent()->getServer()->getRequestMethod();
        if ($method === 'OPTIONS') {
            self::json(204, null);
        }
        if (!in_array($method, $methods, true)) {
            header('Allow: ' . implode(', ', $methods) . ', OPTIONS');
            self::json(405, ['error' => 'invalid_request', 'error_description' => 'Method not allowed']);
        }
        if (!Context::getCurrent()->getRequest()->isHttps() && !Config::allowHttp()) {
            self::json(403, ['error' => 'invalid_request', 'error_description' => 'HTTPS only']);
        }
        if (!Config::isOwnSite()) {
            self::json(404, ['error' => 'not_found', 'error_description' => 'Not found']);
        }
        if (!Config::enabled() || !Config::oauthEnabled()) {
            self::json(404, ['error' => 'not_found', 'error_description' => 'OAuth is switched off on this site']);
        }
    }

    private static function json(int $status, ?array $body, bool $cacheable = false): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, MCP-Protocol-Version');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . ($cacheable ? 'public, max-age=300' : 'no-store'));
        if ($body !== null) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
}

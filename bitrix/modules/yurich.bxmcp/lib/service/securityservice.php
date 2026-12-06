<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Data\Cache;

class SecurityService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const DEFAULT_REPLAY_WINDOW = 60; // seconds

    /**
     * Validate HMAC-SHA256 signature and protect against replay attacks.
     *
     * @param string $rawBody The raw HTTP request body
     * @param int $timestamp Unix timestamp from X-MCP-Timestamp header
     * @param string $signature Hex signature from X-MCP-Signature header
     * @return array{valid: bool, error: ?string}
     */
    public static function validateRequest(string $rawBody, int $timestamp, string $signature): array
    {
        $secretKey = Option::get(self::MODULE_ID, 'secret_key', '');

        if (empty($secretKey)) {
            self::logWarning('Request rejected: the module has no secret key yet');
            return [
                'valid' => false,
                'error' => 'Module secret key is not configured in 1C-Bitrix admin panel.'
            ];
        }

        // 1. IP Whitelist check (if configured)
        $allowedIps = trim(Option::get(self::MODULE_ID, 'ip_whitelist', ''));
        if (!empty($allowedIps)) {
            $clientIp = Application::getInstance()->getContext()->getRequest()->getRemoteAddress();
            $ipList = array_map('trim', explode(',', $allowedIps));
            if (!in_array($clientIp, $ipList, true)) {
                self::logWarning("Access denied for IP {$clientIp} (not in whitelist)");
                return [
                    'valid' => false,
                    'error' => "Forbidden: IP address {$clientIp} is not authorized."
                ];
            }
        }

        // 2. Timestamp freshness check (sliding window, anti-replay)
        $maxWindow = (int)Option::get(self::MODULE_ID, 'replay_window', self::DEFAULT_REPLAY_WINDOW);
        $currentTime = time();
        $drift = abs($currentTime - $timestamp);

        if ($drift > $maxWindow) {
            self::logWarning("Timestamp drift exceeded limit: {$drift}s > {$maxWindow}s");
            return [
                'valid' => false,
                'error' => "Request timestamp expired or clock drift exceeded ({$drift}s > {$maxWindow}s)."
            ];
        }

        // 3. Replay attack protection via signature cache. The signature is one exact form (64 lowercase hex),
        // so the same signature in another letter case is not a "new" one that slips past the cache
        $signature = strtolower(trim($signature));
        if (!preg_match('/^[0-9a-f]{64}$/', $signature)) {
            self::logWarning('Malformed signature');
            return ['valid' => false, 'error' => 'HMAC signature verification failed. Ensure secret_key matches proxy.'];
        }
        $cache = Cache::createInstance();
        $cacheTtl = $maxWindow * 2;
        $cacheKey = 'mcp_sig_' . md5($signature);
        $cacheDir = '/yurich_bxmcp/signatures/';

        if ($cache->initCache($cacheTtl, $cacheKey, $cacheDir)) {
            self::logWarning("Replay attack detected: a signature was sent twice");
            return [
                'valid' => false,
                'error' => 'Replay attack detected. Duplicate signature cannot be reused.'
            ];
        }

        // 4. Verify HMAC-SHA256 signature with constant-time comparison
        $messageRaw = $rawBody . $timestamp;
        $expectedRaw = hash_hmac('sha256', $messageRaw, $secretKey);

        $isValid = hash_equals(strtolower($expectedRaw), strtolower($signature));

        // If raw body comparison failed, try canonical JSON sorting
        if (!$isValid && !empty($rawBody)) {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                self::recursiveKsort($decoded);
                $canonicalJson = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $messageCanonical = $canonicalJson . $timestamp;
                $expectedCanonical = hash_hmac('sha256', $messageCanonical, $secretKey);
                $isValid = hash_equals(strtolower($expectedCanonical), strtolower($signature));
            }
        }

        if (!$isValid) {
            self::logWarning("HMAC signature mismatch");
            return [
                'valid' => false,
                'error' => 'HMAC signature verification failed. Ensure secret_key matches proxy.'
            ];
        }

        // Store signature in cache to prevent reuse
        if ($cache->startDataCache()) {
            $cache->endDataCache(['timestamp' => $timestamp, 'used_at' => $currentTime]);
        }

        // Only a signed request may touch the site root: a folder updated by hand or by a deploy can leave old full
        // copies of the entry points in /api/mcp, and the first valid request puts the thin ones back
        try {
            if (EndpointSync::isStale()) {
                EndpointSync::sync();
            }
        } catch (\Throwable $e) {
            // a read-only site root: the old copies keep working
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * Recursively sort array keys to match Python canonical JSON serialization.
     */
    private static function recursiveKsort(array &$array): void
    {
        ksort($array);
        foreach ($array as &$value) {
            if (is_array($value)) {
                self::recursiveKsort($value);
            }
        }
    }

    /**
     * Note a rejected request in the site's own event log (Настройки → Инструменты → Журнал событий)
     * when logging is on. Nothing is written to files under the site root, and no key or
     * signature values are kept: only the reason and the address.
     */
    /**
     * The text of an error that may leave the site. Only the module's own short messages
     * (a plain SystemException thrown by its services) go out as they are. Anything else, such as
     * a database, ORM or file system exception whose text holds an SQL query, table names or
     * absolute paths, is written to the event log and answered with one neutral line.
     */
    public static function publicError(\Throwable $e): string
    {
        if (get_class($e) === \Bitrix\Main\SystemException::class) {
            return $e->getMessage();
        }
        self::logWarning('MCP request failed: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

        return 'Internal error. The details are in the event log of the site.';
    }

    public static function logWarning(string $message): void
    {
        if (Option::get(self::MODULE_ID, 'log_enabled', 'N') !== 'Y') {
            return;
        }
        try {
            \CEventLog::Add([
                'SEVERITY' => 'SECURITY',
                'AUDIT_TYPE_ID' => 'MCP_GATEWAY_REJECTED',
                'MODULE_ID' => self::MODULE_ID,
                'ITEM_ID' => 'api',
                'DESCRIPTION' => mb_substr($message, 0, 500),
            ]);
        } catch (\Throwable $e) {
            // a request is refused whether or not the note was written
        }
    }
}

<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Security\Random;
use Bitrix\Main\SystemException;

/**
 * One-click pairing with the gateway.
 *
 * The administrator presses "Connect" in the module settings: begin() makes a one-time token
 * and the browser carries it to the gateway cabinet. After the owner confirms there, the gateway
 * calls /api/mcp/pair.php with the token and redeem() hands over the HMAC secret, once.
 * The token is only ever stored hashed, lives 15 minutes and dies after the first use.
 */
class PairingService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const TTL = 900;
    private const MAX_FAILURES = 10;

    public static function begin(): string
    {
        $token = Random::getString(40, true);
        Option::set(self::MODULE_ID, 'pair_token_hash', hash('sha256', $token));
        Option::set(self::MODULE_ID, 'pair_expires', (string)(time() + self::TTL));
        Option::set(self::MODULE_ID, 'pair_failures', '0');
        return $token;
    }

    /**
     * @return array{secret_key: string, module_version: string}
     * @throws SystemException When the token is wrong, expired or already used
     */
    public static function redeem(string $token): array
    {
        $hash = (string)Option::get(self::MODULE_ID, 'pair_token_hash', '');
        $expires = (int)Option::get(self::MODULE_ID, 'pair_expires', '0');
        $failures = (int)Option::get(self::MODULE_ID, 'pair_failures', '0');

        if ($hash === '' || $expires < time()) {
            self::forget();
            throw new SystemException('No active pairing request. Press "Connect" in the module settings again.');
        }
        if ($failures >= self::MAX_FAILURES) {
            self::forget();
            throw new SystemException('Too many wrong codes. Press "Connect" in the module settings again.');
        }
        if (!hash_equals($hash, hash('sha256', $token))) {
            Option::set(self::MODULE_ID, 'pair_failures', (string)($failures + 1));
            throw new SystemException('Wrong pairing code.');
        }

        self::forget(); // one use only
        $secret = (string)Option::get(self::MODULE_ID, 'secret_key', '');
        if ($secret === '') {
            throw new SystemException('The module has no secret key yet. Save the module settings first.');
        }
        Option::set(self::MODULE_ID, 'connected_at', (string)time());

        $ver = [];
        $arModuleVersion = [];
        include __DIR__ . '/../../install/version.php';
        return ['secret_key' => $secret, 'module_version' => (string)($arModuleVersion['VERSION'] ?? '')];
    }

    private static function forget(): void
    {
        Option::delete(self::MODULE_ID, ['name' => 'pair_token_hash']);
        Option::delete(self::MODULE_ID, ['name' => 'pair_expires']);
        Option::delete(self::MODULE_ID, ['name' => 'pair_failures']);
    }
}

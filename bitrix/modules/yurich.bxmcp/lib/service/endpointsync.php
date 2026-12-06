<?php
namespace Mcp\Gateway\Service;

/**
 * Keeps /api/mcp/execute.php and pair.php on the site root equal to the thin entry points the module ships.
 * Old installs hold full copies of the code there, which go stale when only the module folder is updated.
 */
class EndpointSync
{
    public const FILES = ['execute.php', 'pair.php'];

    /** @return string[] names of the entry points that were out of date and got replaced */
    public static function sync(?string $docRoot = null, ?string $shippedDir = null): array
    {
        $docRoot = rtrim($docRoot ?? (string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        $shippedDir = $shippedDir ?? dirname(__DIR__, 2) . '/api/mcp';
        $targetDir = $docRoot . '/api/mcp';
        if ($docRoot === '' || !is_dir($shippedDir)) {
            return [];
        }
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return [];
        }
        $changed = [];
        foreach (self::FILES as $file) {
            $from = $shippedDir . '/' . $file;
            $to = $targetDir . '/' . $file;
            if (!is_file($from)) {
                continue;
            }
            $new = (string)file_get_contents($from);
            if (is_file($to) && (string)file_get_contents($to) === $new) {
                continue;
            }
            if (@file_put_contents($to, $new, LOCK_EX) !== false) {
                $changed[] = $file;
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($to, true);
                }
            }
        }
        return $changed;
    }

    /** True when the site root holds something other than the shipped entry points. */
    public static function isStale(?string $docRoot = null, ?string $shippedDir = null): bool
    {
        $docRoot = rtrim($docRoot ?? (string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        $shippedDir = $shippedDir ?? dirname(__DIR__, 2) . '/api/mcp';
        foreach (self::FILES as $file) {
            $to = $docRoot . '/api/mcp/' . $file;
            $from = $shippedDir . '/' . $file;
            if (is_file($from) && (!is_file($to) || md5_file($to) !== md5_file($from))) {
                return true;
            }
        }
        return false;
    }
}

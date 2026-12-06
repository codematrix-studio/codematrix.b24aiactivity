<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\SystemException;
use CFile;

class FileService
{
    /**
     * Convert various file sources (URL, Base64, delete flag) into a Bitrix file array.
     *
     * @param mixed $source URL string, Base64 data URI, a delete flag, or the id of a file the object already has
     * @param string $description Optional file description
     * @param int[] $ownFileIds Files that already belong to the element or section being changed: only these
     *                         may be referred to by id, so a file of a form, an order or a closed infoblock never is
     * @return array|int|null Prepared file array for CFile/CIBlockElement, or null if empty
     */
    public static function prepareFile($source, string $description = '', array $ownFileIds = [])
    {
        if (empty($source)) {
            return null;
        }

        // If requested to delete existing file
        if (is_array($source) && ($source['del'] ?? '') === 'Y') {
            return ['del' => 'Y'];
        }
        if ($source === 'del' || $source === '__DELETE__') {
            return ['del' => 'Y'];
        }

        // An id only of a file this object already has
        if (is_numeric($source)) {
            $id = (int)$source;
            if ($id > 0 && in_array($id, array_map('intval', $ownFileIds), true)) {
                return $id;
            }
            // or a file the module itself uploaded with upload_file (it lives in upload/yurich_bxmcp/)
            $row = $id > 0 ? CFile::GetByID($id)->Fetch() : false;
            if ($row && str_starts_with((string)$row['SUBDIR'] . '/', 'yurich_bxmcp/')) {
                return $id;
            }
            throw new SystemException('A file is given by an id that neither belongs to this object nor was uploaded with upload_file: send the file itself (a public URL or a Base64 data URI).');
        }

        if (!is_string($source)) {
            return null;
        }

        $source = trim($source);

        // 1. Base64 Data URI handling (e.g. "data:image/png;base64,iVBORw0KG...")
        if (preg_match('/^data:([^;]+);base64,(.+)$/s', $source, $matches)) {
            $mimeType = $matches[1];
            $base64Data = $matches[2];
            $binary = base64_decode($base64Data);

            if ($binary === false) {
                throw new SystemException('Failed to decode Base64 file data.');
            }

            $ext = self::getExtensionFromMime($mimeType);
            $tmpFile = self::getTempFilePath($ext);
            file_put_contents($tmpFile, $binary);

            $fileArray = CFile::MakeFileArray($tmpFile);
            if (!empty($description) && is_array($fileArray)) {
                $fileArray['description'] = $description;
            }
            return $fileArray;
        }

        // 2. HTTP/HTTPS URL handling (e.g. "https://example.com/photo.jpg")
        if (preg_match('/^https?:\/\//i', $source)) {
            $ext = strtolower(pathinfo((string)parse_url($source, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'jpg';
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'txt', 'zip'], true)) {
                $ext = 'bin'; // never keep an executable or scriptable extension from a URL
            }
            $tmpFile = self::downloadRemote($source, self::getTempFilePath($ext));

            $fileArray = CFile::MakeFileArray($tmpFile);
            if (!is_array($fileArray)) {
                throw new SystemException("Failed to download file from URL: {$source}");
            }
            if (!empty($description)) {
                $fileArray['description'] = $description;
            }
            return $fileArray;
        }

        // Anything else (local paths, file://, php://, ftp:// ...) is rejected on purpose:
        // reading server files into the public /upload folder would disclose them.
        throw new SystemException('Unsupported file source: use an http(s) URL or a base64 data URI.');
    }

    /** IPv4 ranges that never lead to the public internet (beyond PHP's private/reserved flags). */
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /**
     * Resolve the host once and return one checked public address to connect to.
     * Every A and AAAA record must be public, so a name that mixes public and internal
     * addresses is refused as a whole (SSRF guard).
     *
     * @return array{host: string, port: int, ip: string}
     */
    private static function resolvePublicTarget(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new SystemException('Invalid URL.');
        }
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443, 8080, 8443], true)) {
            throw new SystemException('Downloading is allowed from the standard web ports only.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = [];
            foreach ((@dns_get_record($host, DNS_A | DNS_AAAA) ?: []) as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = $record['ip'];
                } elseif (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        if (!$ips) {
            throw new SystemException("Cannot resolve host: {$host}");
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new SystemException('Downloading from private or reserved network addresses is not allowed.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (self::BLOCKED_V4 as $cidr) {
                if (self::inV4Range($ip, $cidr)) {
                    return false;
                }
            }
            return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return false;
        }
        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        // IPv4 inside IPv6 (::ffff:a.b.c.d, ::a.b.c.d, 64:ff9b::a.b.c.d): judge the IPv4 part
        if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff"
            || substr($bin, 0, 12) === str_repeat("\0", 12)
            || substr($bin, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            return self::isPublicIp((string)inet_ntop(substr($bin, 12)));
        }
        $first = ord($bin[0]);
        $second = ord($bin[1]);
        if (($first & 0xfe) === 0xfc                       // fc00::/7 unique local
            || ($first === 0xfe && ($second & 0xc0) === 0x80) // fe80::/10 link-local
            || ($first === 0xfe && ($second & 0xc0) === 0xc0) // fec0::/10 site-local
            || $first === 0xff                               // multicast
            || substr($bin, 0, 4) === "\x20\x01\x0d\xb8"     // 2001:db8::/32 documentation
            || substr($bin, 0, 2) === "\x20\x02") {          // 6to4 may wrap anything
            return false;
        }
        return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private static function inV4Range(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $mask = $bits === '0' ? 0 : (~0 << (32 - (int)$bits)) & 0xFFFFFFFF;
        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    /**
     * Download a public http(s) URL to $tmpFile. Each hop is resolved once and the connection is
     * pinned to the checked address, so the name cannot point elsewhere between check and connect.
     * Redirects are followed by hand (up to 3) and every target is checked the same way.
     */
    private static function downloadRemote(string $url, string $tmpFile): string
    {
        if (!function_exists('curl_init')) {
            throw new SystemException('Downloading by URL needs the PHP curl extension; send the file as Base64 instead.');
        }
        $maxBytes = 20 * 1024 * 1024;
        for ($hop = 0; $hop <= 3; $hop++) {
            $target = self::resolvePublicTarget($url);
            $ip = strpos($target['ip'], ':') !== false ? '[' . $target['ip'] . ']' : $target['ip'];

            $fh = fopen($tmpFile, 'wb');
            if ($fh === false) {
                throw new SystemException('Cannot write a temporary file.');
            }
            $size = 0;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . $ip],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; bxmcp)',
                CURLOPT_HEADER => false,
                CURLOPT_NOPROXY => '*', // a proxy would resolve the name again on its own
                CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use ($fh, &$size, $maxBytes) {
                    $size += strlen($chunk);
                    if ($size > $maxBytes) {
                        return 0; // aborts the transfer
                    }
                    return fwrite($fh, $chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $primaryIp = (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP);
            curl_close($ch);
            fclose($fh);

            if ($size > $maxBytes) {
                @unlink($tmpFile);
                throw new SystemException('Remote file is larger than 20 MB.');
            }
            if ($primaryIp !== '' && trim($primaryIp, '[]') !== $target['ip']) {
                @unlink($tmpFile);
                throw new SystemException('The download was not made to the checked address.');
            }
            if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
                @unlink($tmpFile);
                $url = $location;
                continue;
            }
            if ($ok === false || $status !== 200 || $size === 0) {
                @unlink($tmpFile);
                throw new SystemException("Failed to download file from URL (HTTP {$status}).");
            }
            return $tmpFile;
        }
        throw new SystemException('Failed to download file: too many redirects.');
    }

    /**
     * A file array (with tmp_name) is what Bitrix copies from the server's disk: it never comes from a request.
     */
    public static function assertNoRawFiles(array $data, string $where): void
    {
        foreach ($data as $value) {
            if (!is_array($value)) {
                continue;
            }
            if (array_key_exists('tmp_name', $value) || array_key_exists('TMP_NAME', $value)
                || (array_key_exists('name', $value) && array_key_exists('content', $value))) {
                throw new SystemException("A file in {$where} must be a public URL or a Base64 data URI.");
            }
            self::assertNoRawFiles($value, $where);
        }
    }

    /**
     * Upload and register a file directly in Bitrix b_file table.
     *
     * @param string $source URL, Base64, or local path
     * @param string $description Optional file description
     * @return array File details {file_id, src, file_size, content_type}
     */
    public static function uploadFile(string $source, string $description = ''): array
    {
        $fileArray = self::prepareFile($source, $description);

        if (!is_array($fileArray) || empty($fileArray['tmp_name'])) {
            throw new SystemException('Invalid file source or empty file content.');
        }

        $fileId = CFile::SaveFile($fileArray, 'yurich_bxmcp');
        if (!$fileId) {
            throw new SystemException('Failed to save file in Bitrix media storage.');
        }

        $fileInfo = CFile::GetByID($fileId)->Fetch();

        return [
            'file_id' => (int)$fileId,
            'src' => CFile::GetPath($fileId),
            'file_name' => (string)($fileInfo['ORIGINAL_NAME'] ?? $fileInfo['FILE_NAME']),
            'file_size' => (int)($fileInfo['FILE_SIZE'] ?? 0),
            'content_type' => (string)($fileInfo['CONTENT_TYPE'] ?? ''),
            'description' => (string)($fileInfo['DESCRIPTION'] ?? $description),
        ];
    }

    /**
     * Determine file extension from MIME type.
     */
    private static function getExtensionFromMime(string $mime): string
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'application/pdf' => 'pdf',
            'application/zip' => 'zip',
            'text/plain' => 'txt',
        ];
        return $map[strtolower($mime)] ?? 'bin';
    }

    /**
     * Generate unique temporary file path within Bitrix upload directory.
     */
    private static function getTempFilePath(string $ext): string
    {
        $docRoot = Application::getDocumentRoot();
        $tmpDir = $docRoot . '/upload/tmp/yurich_bxmcp';
        if (!Directory::isDirectoryExists($tmpDir)) {
            Directory::createDirectory($tmpDir);
        }
        $path = $tmpDir . '/' . uniqid('mcp_', true) . '.' . $ext;
        self::forgetAtEnd($path);
        return $path;
    }

    /** @var string[] temporary files of this request, removed when it ends */
    private static array $temporary = [];

    /**
     * A downloaded or decoded file is only needed until Bitrix copies it into its storage: it is removed
     * when the request ends, whatever the caller did with it.
     */
    private static function forgetAtEnd(string $path): void
    {
        if (!self::$temporary) {
            register_shutdown_function(static function (): void {
                foreach (FileService::$temporary as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
                FileService::$temporary = [];
            });
        }
        self::$temporary[] = $path;
    }
}

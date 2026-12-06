<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\SystemException;

/**
 * Describes how to reverse a change.
 *
 * Every write action may add an `undo` block to its answer: the exact calls that put the old
 * values back, and the keys of what was touched (so the gateway can refuse an undo that would
 * overwrite a later change of the same thing). The module only describes; the gateway stores it
 * and replays the steps through the same signed channel.
 */
class UndoService
{
    /** A stored page or text larger than this is not kept for undo. */
    public const MAX_TEXT_BYTES = 200000;

    /**
     * Undo steps that remove something (a page, a menu file, a media item) carry a tag made with a key only
     * this site knows. The gateway stores and replays the step but cannot forge one for a file the module
     * never created, even though it holds the request secret.
     */
    public static function tag(string $action, array $what, ?int $issued = null): string
    {
        $issued = $issued ?? time();
        return 'v2.' . $issued . '.' . hash_hmac('sha256', $action . '|' . $issued . '|' . self::encode($what), self::key());
    }

    /**
     * A digest of a text that may hold buyers' contacts (a manager comment), keyed with the site's undo key:
     * a plain sha1 next to the masked text would let anyone brute-force the masked digits offline.
     */
    public static function secretHash(string $text): string
    {
        return hash_hmac('sha256', 'text|' . $text, self::key());
    }

    /** A tagged step is accepted this long after it was issued: the undo window is 30 days. */
    public const TAG_TTL = 31 * 86400;

    private static function key(): string
    {
        $key = (string)Option::get('yurich.bxmcp', 'undo_key', '');
        if (strlen($key) < 64) {
            $key = bin2hex(random_bytes(32));
            Option::set('yurich.bxmcp', 'undo_key', $key);
        }
        return $key;
    }

    /**
     * A text an undo step carries but nobody outside the site may read (an earlier manager comment with
     * the buyers' contacts): sealed with AES-256-GCM under a key derived from the site's undo key, which
     * never leaves the site, with a random IV. The gateway stores and replays the box as it is.
     *
     * @throws SystemException when the site cannot encrypt (no openssl): nothing is changed then
     */
    public static function seal(string $plain): string
    {
        if (!function_exists('openssl_encrypt') || !in_array(self::BOX_CIPHER, array_map('strtolower', (array)openssl_get_cipher_methods()), true)) {
            throw new SystemException('The earlier text cannot be kept for undo safely on this site (the PHP openssl extension with AES-256-GCM is needed). Nothing was changed.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $box = openssl_encrypt($plain, self::BOX_CIPHER, self::boxKey(), OPENSSL_RAW_DATA, $iv, $tag, self::BOX_AAD, 16);
        if (!is_string($box) || strlen($tag) !== 16) {
            throw new SystemException('The earlier text cannot be kept for undo safely on this site. Nothing was changed.');
        }

        return 'b1.' . rtrim(strtr(base64_encode($iv . $tag . $box), '+/', '-_'), '=');
    }

    /**
     * The text of a box made by seal() on this site.
     *
     * @throws SystemException when the box was not made here or was changed
     */
    public static function open($box): string
    {
        $raw = is_string($box) && preg_match('~^b1\.([A-Za-z0-9_-]{38,})$~', $box, $m) ? base64_decode(strtr($m[1], '-_', '+/'), true) : false;
        $plain = false;
        if (is_string($raw) && strlen($raw) >= 28 && function_exists('openssl_decrypt')) {
            $plain = openssl_decrypt(substr($raw, 28), self::BOX_CIPHER, self::boxKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), self::BOX_AAD);
        }
        if (!is_string($plain)) {
            throw new SystemException('This undo step was not issued by this site (or was changed): nothing is changed. Edit it in the administrative part if needed.');
        }

        return $plain;
    }

    private const BOX_CIPHER = 'aes-256-gcm';
    private const BOX_AAD = 'bxmcp-undo-box-v1';

    private static function boxKey(): string
    {
        return function_exists('hash_hkdf')
            ? hash_hkdf('sha256', self::key(), 32, 'bxmcp undo box')
            : hash_hmac('sha256', 'bxmcp undo box', self::key(), true);
    }

    /** 'ok', 'expired' or 'invalid' for a tag of this step. */
    public static function tagState(string $action, array $what, $tag): string
    {
        if (!is_string($tag) || !preg_match('~^v2\.(\d{1,12})\.([0-9a-f]{64})$~', $tag, $m)) {
            return 'invalid';
        }
        $issued = (int)$m[1];
        if (!hash_equals(self::tag($action, $what, $issued), $tag)) {
            return 'invalid';
        }
        $now = time();
        if ($issued > $now + 300 || $now - $issued > self::TAG_TTL) {
            return 'expired';
        }
        return 'ok';
    }

    public static function validTag(string $action, array $what, $tag): bool
    {
        return self::tagState($action, $what, $tag) === 'ok';
    }

    /**
     * What a tag signs, as text: UTF-8 JSON whatever the site's charset (a windows-1251 string is not valid
     * UTF-8, and json_encode would give false, the same for every value). Never an empty text: when the
     * value cannot be encoded, no tag is issued or accepted.
     *
     * @throws SystemException
     */
    public static function encode(array $what): string
    {
        $json = json_encode(
            self::exact(CharsetService::toService($what)),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if (!is_string($json) || $json === '') {
            throw new SystemException('The undo step cannot be signed: its values cannot be encoded. Nothing was changed.');
        }
        return $json;
    }

    /** Strings that are still not UTF-8 are signed by their bytes, so two of them never read the same. */
    private static function exact($value)
    {
        if (is_string($value)) {
            return preg_match('//u', $value) ? $value : ['~bytes' => bin2hex($value)];
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::exact($v);
            }
            return $out;
        }
        return $value;
    }

    /** A short fingerprint of a long list of values for a tag (see encode()). */
    public static function digest(array $what): string
    {
        return sha1(self::encode($what));
    }

    public static function assertTag(string $action, array $what, $tag): void
    {
        $state = self::tagState($action, $what, $tag);
        if ($state === 'expired') {
            throw new SystemException('This undo step is older than 31 days: nothing is changed. Put the old value back in the administrative part if it is still needed.');
        }
        if ($state !== 'ok') {
            throw new SystemException('This undo step was not issued by this site for this object (or by an older version of the module): nothing is removed. Remove it in the administrative part if it is not needed.');
        }
    }

    /**
     * @param array<int, array{action: string, params: array}> $steps
     * @param string[] $targets
     * @param string[] $partial Parts of the change that cannot be undone (files, multi-value properties)
     */
    public static function make(array $steps, array $targets, array $partial = []): array
    {
        $undo = ['steps' => array_values($steps), 'targets' => array_values(array_unique($targets))];
        if ($partial) {
            $undo['partial'] = array_values(array_unique($partial));
        }

        return $undo;
    }

    /** Plain columns of an element that can be restored from a snapshot. */
    private const ELEMENT_FIELDS = [
        'NAME', 'CODE', 'ACTIVE', 'SORT', 'XML_ID', 'TAGS', 'ACTIVE_FROM', 'ACTIVE_TO',
        'PREVIEW_TEXT', 'PREVIEW_TEXT_TYPE', 'DETAIL_TEXT', 'DETAIL_TEXT_TYPE', 'IBLOCK_SECTION_ID',
    ];
    private const SECTION_FIELDS = [
        'NAME', 'CODE', 'ACTIVE', 'SORT', 'XML_ID', 'DESCRIPTION', 'DESCRIPTION_TYPE', 'IBLOCK_SECTION_ID',
    ];

    /**
     * Current values of the element fields and properties that are about to change.
     *
     * @return array{fields: array, properties: array, partial: string[]}
     */
    public static function snapshotElement(int $iblockId, int $elementId, array $fields, array $properties): array
    {
        $old = ['fields' => [], 'properties' => [], 'partial' => []];

        $wanted = [];
        foreach (array_keys($fields) as $code) {
            if (in_array($code, self::ELEMENT_FIELDS, true)) {
                $wanted[] = $code;
            } else {
                $old['partial'][] = (string)$code;
            }
        }
        if ($wanted) {
            $select = array_unique(array_merge(['ID'], $wanted));
            $row = \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $elementId], false, ['nTopCount' => 1], $select)->Fetch();
            if ($row) {
                foreach ($wanted as $code) {
                    $old['fields'][$code] = $row[$code] ?? '';
                }
            }
        }

        foreach (array_keys($properties) as $code) {
            $rows = [];
            $res = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $code]);
            while ($p = $res->Fetch()) {
                $rows[] = $p;
            }
            $simple = count($rows) === 1 && ($rows[0]['MULTIPLE'] ?? 'N') !== 'Y' && ($rows[0]['PROPERTY_TYPE'] ?? '') !== 'F';
            if ($simple) {
                $old['properties'][$code] = $rows[0]['VALUE'] ?? '';
            } else {
                $old['partial'][] = 'property ' . $code;
            }
        }

        return $old;
    }

    /** Same for a section. */
    public static function snapshotSection(int $iblockId, int $sectionId, array $fields): array
    {
        $old = ['fields' => [], 'partial' => []];
        $wanted = [];
        foreach (array_keys($fields) as $code) {
            if (in_array($code, self::SECTION_FIELDS, true)) {
                $wanted[] = $code;
            } else {
                $old['partial'][] = (string)$code;
            }
        }
        if ($wanted) {
            $select = array_unique(array_merge(['ID'], $wanted));
            $row = \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, $select)->Fetch();
            if ($row) {
                foreach ($wanted as $code) {
                    $old['fields'][$code] = $row[$code] ?? '';
                }
            }
        }

        return $old;
    }
}

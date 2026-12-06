<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Bitrix\Main\Web\HttpClient;

/**
 * Проверка адресов, по которым шлюз сам ходит по чужой указке (картинка по ссылке,
 * документ программы OAuth): только публичные адреса, чтобы сайт не обращался
 * во внутреннюю сеть.
 */
final class Net
{
    /**
     * HTTP-клиент для запросов по чужой указке. Опция privateIp = false включает защиту ядра:
     * клиент сам разрешает имя, отказывает, если адрес частный или служебный, и подключается
     * именно к этому проверенному адресу (CURLOPT_RESOLVE или сокет на него) — повторного
     * разрешения имени между проверкой и запросом нет. По переадресации клиент не идёт.
     */
    public static function client(int $timeout): HttpClient
    {
        $http = new HttpClient(['redirect' => false, 'privateIp' => false, 'socketTimeout' => min(10, $timeout), 'streamTimeout' => $timeout]);
        $http->setPrivateIp(false);
        return $http;
    }

    /** Ответил ли публичный адрес: ядро сообщает, к какому адресу фактически подключилось. */
    public static function peerIsPublic(HttpClient $http): bool
    {
        if (!method_exists($http, 'getPeerAddress')) {
            return true; // старое ядро не сообщает адрес; имя уже проверено publicHost
        }
        $ip = (string) $http->getPeerAddress();
        return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Имя разрешается только в публичные адреса — и IPv4, и IPv6. Имя, которое не
     * разрешается вовсе, тоже не годится: проверить его нечем.
     */
    public static function publicHost(string $host): bool
    {
        $host = trim($host, '[]');
        if ($host === '') {
            return false;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [];
        if (!$ips) {
            foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $record) {
                $ips[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
            }
            // некоторые резолверы не отдают записи через dns_get_record — тогда хотя бы IPv4
            if (!$ips) {
                $ips = (array) (gethostbynamel($host) ?: []);
            }
        }
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }
}

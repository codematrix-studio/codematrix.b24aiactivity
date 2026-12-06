<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Regiomedia\AgentGate\Config;

/**
 * Подключение сайта к Яндексу: OAuth-токен, сайт в Вебмастере, счётчик Метрики.
 *
 * Вход — по коду подтверждения: владелец открывает страницу Яндекса, разрешает
 * доступ, Яндекс показывает код, владелец вставляет его в админку. Так подходит
 * любой адрес сайта: адрес возврата у приложения один — страница Яндекса.
 * Обмен кода на токен защищён PKCE, секрет приложения не нужен и в модуле не
 * хранится.
 *
 * Всё хранится в настройках модуля в базе сайта. Наших серверов в этой цепочке нет.
 */
final class Connection
{
    public const AUTHORIZE_URL = 'https://oauth.yandex.ru/authorize';
    public const TOKEN_URL = 'https://oauth.yandex.ru/token';
    public const REDIRECT_URI = 'https://oauth.yandex.ru/verification_code';

    /** Права, которые нужно отметить у приложения на oauth.yandex.ru. */
    public const SCOPES = ['webmaster:hostinfo', 'webmaster:verify', 'metrika:read'];

    /**
     * Идентификатор приложения Оверплана на oauth.yandex.ru. Не секретный: обмен кода идёт по PKCE.
     * Пусто — владелец сайта указывает идентификатор своего приложения.
     */
    public const DEFAULT_CLIENT_ID = '';

    /** Код подтверждения живёт 10 минут; верификатор держим с запасом. */
    private const PKCE_TTL = 1800;

    /** Продлевать токен, когда до конца срока осталось меньше этого. */
    private const REFRESH_BEFORE = 14 * 86400;

    public static function clientId(): string
    {
        $own = trim(self::get('ya_client_id'));
        return $own !== '' ? $own : self::DEFAULT_CLIENT_ID;
    }

    public static function setClientId(string $clientId): void
    {
        $clientId = trim($clientId);
        if ($clientId !== '' && !preg_match('/^[a-f0-9]{32}$/i', $clientId)) {
            throw new \InvalidArgumentException('client_id');
        }
        Option::set(Config::MODULE_ID, 'ya_client_id', $clientId);
        Option::delete(Config::MODULE_ID, ['name' => 'ya_pkce']);
    }

    public static function connected(): bool
    {
        return self::get('ya_token') !== '';
    }

    /**
     * Адрес страницы Яндекса, где владелец разрешает доступ и получает код.
     * Верификатор PKCE запоминается и переиспользуется, пока не устарел: иначе
     * перезагрузка админки сломала бы уже полученный код.
     */
    public static function authorizeUrl(): string
    {
        $clientId = self::clientId();
        if ($clientId === '') {
            return '';
        }
        [$verifier, $created] = array_pad(explode('|', self::get('ya_pkce'), 2), 2, '0');
        if ($verifier === '' || time() - (int) $created > self::PKCE_TTL) {
            $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
            Option::set(Config::MODULE_ID, 'ya_pkce', $verifier . '|' . time());
        }
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return self::AUTHORIZE_URL . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'force_confirm' => 'yes',
        ]);
    }

    /**
     * Меняет код подтверждения на токен и сразу подбирает сайт Вебмастера и счётчик Метрики.
     *
     * @return array{host:string, counter:string} что удалось подобрать
     */
    public static function connect(string $code): array
    {
        // Яндекс показывает код по-разному: цифрами, с пробелами, иногда с буквами — берём буквы и цифры
        $raw = $code;
        $code = (string) preg_replace('/[\s\-\x{00A0}]+/u', '', trim($code));
        [$verifier] = explode('|', self::get('ya_pkce'), 2);
        if ($code === '' || !preg_match('/^[A-Za-z0-9]{4,64}$/', $code)) {
            $shape = 'длина ' . mb_strlen($raw) . ', цифр ' . preg_match_all('/\d/', $raw) . ', букв ' . preg_match_all('/\p{L}/u', $raw) . ', прочих знаков ' . preg_match_all('/[^\p{L}\d\s]/u', $raw);
            throw new YandexError('Код подтверждения не распознан (' . $shape . '). Скопируйте код со страницы Яндекса целиком, без лишнего текста.', 'bad_code');
        }
        if ($verifier === '') {
            throw new YandexError('Код получен по устаревшей ссылке. Откройте страницу Яндекса по кнопке ещё раз и вставьте новый код.', 'no_pkce');
        }
        $tokens = self::tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => self::clientId(),
            'code_verifier' => $verifier,
        ]);
        self::saveTokens($tokens);
        Option::delete(Config::MODULE_ID, ['name' => 'ya_pkce']);
        Option::set(Config::MODULE_ID, 'ya_connected_at', (string) time());
        Api::flush();

        return self::autoPick();
    }

    public static function disconnect(): void
    {
        foreach (['ya_token', 'ya_refresh', 'ya_expires', 'ya_scope', 'ya_wm_user', 'ya_wm_host', 'ya_counter', 'ya_connected_at', 'ya_refresh_failed', 'ya_pkce'] as $name) {
            Option::delete(Config::MODULE_ID, ['name' => $name]);
        }
        Api::flush();
    }

    /** Токен для запроса к API; при подходе срока — продлевает. */
    public static function token(): string
    {
        $token = self::get('ya_token');
        if ($token === '') {
            throw new YandexError('Яндекс к сайту не подключён. Владелец подключает его в админке: «Сервисы» → «Агентский шлюз» → «Яндекс».', 'not_connected');
        }
        $expires = (int) self::get('ya_expires');
        if ($expires > 0 && $expires - time() < self::REFRESH_BEFORE) {
            self::refresh();
            $token = self::get('ya_token');
        }
        return $token;
    }

    /** Срок токена (unix-время) или 0, если неизвестен. */
    public static function expires(): int
    {
        return (int) self::get('ya_expires');
    }

    /** Время последней неудачной попытки продлить токен или 0. */
    public static function refreshFailedAt(): int
    {
        return (int) self::get('ya_refresh_failed');
    }

    public static function webmasterUser(): string
    {
        return self::get('ya_wm_user');
    }

    public static function webmasterHost(): string
    {
        return self::get('ya_wm_host');
    }

    public static function counter(): string
    {
        return self::get('ya_counter');
    }

    public static function setWebmasterHost(string $hostId): void
    {
        Option::set(Config::MODULE_ID, 'ya_wm_host', mb_substr(trim($hostId), 0, 255));
        Api::flush();
    }

    public static function setCounter(string $counterId): void
    {
        $counterId = trim($counterId);
        Option::set(Config::MODULE_ID, 'ya_counter', preg_match('/^\d{1,15}$/', $counterId) ? $counterId : '');
        Api::flush();
    }

    /**
     * Подбирает сайт Вебмастера и счётчик Метрики по адресу этого сайта.
     *
     * @return array{host:string, counter:string}
     */
    public static function autoPick(): array
    {
        $host = '';
        $counter = '';
        $own = self::normalizeHost(Config::host());
        try {
            $userId = Webmaster::userId();
            Option::set(Config::MODULE_ID, 'ya_wm_user', $userId);
            foreach (Webmaster::hosts() as $item) {
                if (self::normalizeHost((string) ($item['unicode_host_url'] ?? $item['ascii_host_url'] ?? '')) === $own) {
                    $host = (string) $item['host_id'];
                    // подтверждённый сайт важнее неподтверждённого с тем же адресом
                    if (!empty($item['verified'])) {
                        break;
                    }
                }
            }
        } catch (YandexError $e) {
            // нет доступа к Вебмастеру: выберет владелец вручную, когда даст права
        }
        try {
            foreach (Metrika::counters() as $item) {
                $sites = [(string) ($item['site'] ?? ''), (string) ($item['site2']['site'] ?? '')];
                foreach ($sites as $site) {
                    if ($site !== '' && self::normalizeHost($site) === $own) {
                        $counter = (string) $item['id'];
                        break 2;
                    }
                }
            }
        } catch (YandexError $e) {
            // так же
        }
        if ($host !== '') {
            self::setWebmasterHost($host);
        }
        if ($counter !== '') {
            self::setCounter($counter);
        }
        return ['host' => $host, 'counter' => $counter];
    }

    /** Адрес без схемы, www, порта и пути, в нижнем регистре: так сравниваем сайты. */
    public static function normalizeHost(string $url): string
    {
        $url = trim(mb_strtolower($url));
        $url = (string) preg_replace('~^[a-z]+://~', '', $url);
        $url = (string) preg_replace('~[/?#].*$~', '', $url);
        $url = (string) preg_replace('~:\d+$~', '', $url);
        return (string) preg_replace('~^www\.~', '', $url);
    }

    private static function refresh(): void
    {
        $refresh = self::get('ya_refresh');
        $failed = (int) self::get('ya_refresh_failed');
        // не долбим Яндекс: одна попытка в сутки; пока токен жив, работаем с ним
        if ($refresh === '' || ($failed > 0 && time() - $failed < 86400)) {
            return;
        }
        try {
            self::saveTokens(self::tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => self::clientId(),
            ]));
            Option::delete(Config::MODULE_ID, ['name' => 'ya_refresh_failed']);
        } catch (YandexError $e) {
            Option::set(Config::MODULE_ID, 'ya_refresh_failed', (string) time());
        }
    }

    private static function saveTokens(array $tokens): void
    {
        $access = (string) ($tokens['access_token'] ?? '');
        if ($access === '') {
            throw new YandexError('Яндекс не выдал токен.', 'no_token');
        }
        Option::set(Config::MODULE_ID, 'ya_token', $access);
        if (!empty($tokens['refresh_token'])) {
            Option::set(Config::MODULE_ID, 'ya_refresh', (string) $tokens['refresh_token']);
        }
        $ttl = (int) ($tokens['expires_in'] ?? 0);
        Option::set(Config::MODULE_ID, 'ya_expires', $ttl > 0 ? (string) (time() + $ttl) : '0');
        Option::set(Config::MODULE_ID, 'ya_scope', (string) ($tokens['scope'] ?? ''));
    }

    private static function tokenRequest(array $form): array
    {
        $http = new HttpClient(['socketTimeout' => 15, 'streamTimeout' => 15, 'disableSslVerification' => false]);
        $http->setHeader('Content-Type', 'application/x-www-form-urlencoded');
        $body = $http->post(self::TOKEN_URL, http_build_query($form));
        $data = is_string($body) ? json_decode($body, true) : null;
        if (!is_array($data)) {
            throw new YandexError('Яндекс не ответил на запрос токена. Попробуйте ещё раз через минуту.', 'network');
        }
        if (isset($data['error'])) {
            $messages = [
                'invalid_grant' => 'Код неверный или устарел (он живёт 10 минут). Получите новый код по кнопке и вставьте сразу.',
                'bad_verification_code' => 'Код неверный. Скопируйте его со страницы Яндекса целиком.',
                'invalid_client' => 'Яндекс не узнал приложение: проверьте идентификатор приложения (ClientID).',
                'unauthorized_client' => 'Приложению на oauth.yandex.ru не разрешён такой вход: проверьте, что в нём указан адрес ' . self::REDIRECT_URI . '.',
                'invalid_scope' => 'У приложения на oauth.yandex.ru не отмечены нужные права: ' . implode(', ', self::SCOPES) . '.',
            ];
            $code = (string) $data['error'];
            throw new YandexError($messages[$code] ?? ('Яндекс отказал: ' . $code . ' ' . (string) ($data['error_description'] ?? '')), $code);
        }
        return $data;
    }

    private static function get(string $name): string
    {
        return (string) Option::get(Config::MODULE_ID, $name, '');
    }
}

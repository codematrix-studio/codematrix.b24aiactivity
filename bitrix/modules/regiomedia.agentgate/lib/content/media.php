<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\FileTable;
use Bitrix\Main\Web\HttpClient;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Картинки: загрузка через шлюз и сохранение копий при замене.
 *
 * Принимаются только растровые картинки, проверенные по содержимому.
 * SVG не принимается: в нём может быть сценарий.
 */
final class Media
{
    private const DIR = 'agentgate';
    private const MAX_BYTES = 5242880;
    /** Картинка крупнее уменьшается до этой стороны. */
    private const MAX_SIDE = 2400;
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    /**
     * Сохраняет картинку из данных в base64 либо по адресу.
     *
     * @return array{file_id:int, url:string, width:int, height:int, bytes:int}
     */
    public static function upload(string $base64, string $sourceUrl, string $name): array
    {
        if ($base64 !== '') {
            // допускаем вид «data:image/png;base64,…»
            $base64 = (string) preg_replace('~^data:[^;,]+;base64,~', '', trim($base64));
            $bytes = base64_decode($base64, true);
            if ($bytes === false || $bytes === '') {
                throw new ToolError('data_base64: это не base64. Передайте содержимое файла картинки в base64.');
            }
        } elseif ($sourceUrl !== '') {
            $bytes = self::download($sourceUrl);
        } else {
            throw new ToolError('Передайте картинку: data_base64 (содержимое файла) либо source_url (адрес по https).');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new ToolError('Картинка больше 5 МБ. Уменьшите её перед загрузкой.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            throw new ToolError('Это не картинка или неподдерживаемый вид. Принимаются JPEG, PNG, GIF и WebP.');
        }
        $extension = self::TYPES[$info[2]];
        $base = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', mb_strtolower((string) \CUtil::translit(pathinfo($name, PATHINFO_FILENAME), 'ru', ['replace_space' => '-', 'replace_other' => '-']))), '-');
        $fileName = ($base !== '' ? mb_substr($base, 0, 60) : 'image-' . date('Ymd-His')) . '.' . $extension;

        $tmpDir = \CTempFile::GetDirectoryName(1, 'regiomedia.agentgate');
        CheckDirPath($tmpDir);
        $tmpPath = $tmpDir . $fileName;
        file_put_contents($tmpPath, $bytes);
        if (max($info[0], $info[1]) > self::MAX_SIDE) {
            $resized = $tmpDir . 'r-' . $fileName;
            if (\CFile::ResizeImageFile($tmpPath, $resized, ['width' => self::MAX_SIDE, 'height' => self::MAX_SIDE], BX_RESIZE_IMAGE_PROPORTIONAL)) {
                $tmpPath = $resized;
            }
        }

        $file = \CFile::MakeFileArray($tmpPath);
        if (!$file) {
            throw new ToolError('Не удалось сохранить картинку на сайте.');
        }
        $file['name'] = $fileName;
        $file['MODULE_ID'] = Config::MODULE_ID;
        $fileId = (int) \CFile::SaveFile($file, self::DIR);
        if ($fileId <= 0) {
            throw new ToolError('Сайт не принял картинку.');
        }
        $saved = \CFile::GetFileArray($fileId);
        return [
            'file_id' => $fileId,
            'url' => (string) $saved['SRC'],
            'width' => (int) $saved['WIDTH'],
            'height' => (int) $saved['HEIGHT'],
            'bytes' => (int) $saved['FILE_SIZE'],
        ];
    }

    /** Загружен ли файл через шлюз: чужие файлы сайта к страницам не привязываются. */
    public static function owns(int $fileId): bool
    {
        return $fileId > 0 && FileTable::getCount(['=ID' => $fileId, '=MODULE_ID' => Config::MODULE_ID]) > 0;
    }

    /** Копия файла перед заменой: по ней откат вернёт прежнюю картинку. 0 — скопировать не удалось. */
    public static function keepCopy(int $fileId): int
    {
        $copyId = (int) \CFile::CopyFile($fileId, true);
        if ($copyId > 0) {
            // помечаем копию своей, чтобы её можно было привязать при откате
            $helper = Application::getConnection()->getSqlHelper();
            Application::getConnection()->queryExecute(
                'UPDATE ' . $helper->quote(FileTable::getTableName()) . " SET MODULE_ID = '" . $helper->forSql(Config::MODULE_ID) . "' WHERE ID = " . $copyId
            );
        }
        return $copyId;
    }

    private static function download(string $url): string
    {
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || $host === '') {
            throw new ToolError('source_url: нужен адрес картинки по https.');
        }
        // сайт не должен ходить по чужой указке во внутреннюю сеть: только публичные адреса, IPv4 и IPv6
        if (!\Regiomedia\AgentGate\Net::publicHost($host)) {
            throw new ToolError('source_url: этот адрес недоступен для загрузки.');
        }
        // клиент с защитой ядра: подключается только к проверенному публичному адресу, без переадресаций
        $http = \Regiomedia\AgentGate\Net::client(15);
        $http->setBodyLengthMax(self::MAX_BYTES + 1);
        $body = $http->get($url);
        if ($body !== false && !\Regiomedia\AgentGate\Net::peerIsPublic($http)) {
            throw new ToolError('source_url: этот адрес недоступен для загрузки.');
        }
        if (in_array((int) $http->getStatus(), [301, 302, 303, 307, 308], true)) {
            throw new ToolError('source_url: адрес переадресует на другой. Укажите конечный адрес картинки.');
        }
        if ($body === false || $http->getStatus() !== 200) {
            throw new ToolError('source_url: картинку скачать не удалось (ответ ' . (int) $http->getStatus() . ').');
        }
        return (string) $body;
    }
}

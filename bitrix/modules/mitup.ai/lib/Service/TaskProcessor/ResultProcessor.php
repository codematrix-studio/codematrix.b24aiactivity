<?php
namespace Mitup\Ai\Service\TaskProcessor;

use Mitup\Ai\Helper\Parsedown;

class ResultProcessor
{
    /**
     * Максимальный размер сохраняемого изображения (20 MB).
     */
    private const MAX_IMAGE_BYTES = 20971520;

    /**
     * Process text result
     * @param string $textResult Source text
     * @param bool $isHtml HTML format flag
     * @return string Processed text
     */
    public static function processTextResult(string $textResult, bool $isHtml): string
    {
        $textResult = mb_convert_encoding($textResult, 'UTF-8', 'UTF-8');

        $Parsedown = self::createSafeParsedown();
        $decoded = html_entity_decode($textResult, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($isHtml) {
            return $Parsedown->text($decoded);
        } else {
            $htmlValue = $Parsedown->text($decoded);
            return $Parsedown->htmlToText($htmlValue);
        }
    }

    /**
     * Создаёт Parsedown, безопасный к недоверенному HTML из ответа AI API.
     *
     * Ответ модели недоверенный (в т.ч. из-за prompt injection в текстах-источниках):
     * без safe-mode теги <script>/<img onerror=...> сохраняются в HTML-поля инфоблока
     * и исполняются в браузере контент-редактора (stored XSS). setMarkupEscaped()
     * экранирует inline-HTML из исходного текста, setSafeMode() дополнительно
     * запрещает опасные элементы.
     *
     * @return Parsedown Настроенный экземпляр
     */
    public static function createSafeParsedown(): Parsedown
    {
        $Parsedown = new Parsedown();
        $Parsedown->setSafeMode(true);
        $Parsedown->setMarkupEscaped(true);

        return $Parsedown;
    }

    /**
     * Process images from base64
     * @param array $files Array of files with 'data' (base64) and 'mime' keys
     * @param int $taskId Task ID
     * @return array Array of relative paths to saved files
     */
    public static function processImageResult(array $files, int $taskId): array
    {
        $savedPaths = [];
        $baseDir = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/mitup.ai/uploads';
        $dateSubdir = date('Y') . '/' . date('m') . '/' . date('d');
        $uploadDir = $baseDir . '/' . $dateSubdir;

        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        self::protectUploadDir($baseDir);

        $index = 1;
        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }

            $b64 = $file['data'] ?? '';
            if (!is_string($b64) || $b64 === '') {
                continue;
            }

            // strict-режим: не игнорируем невалидные символы в base64
            $data = base64_decode($b64, true);
            if ($data === false || $data === '' || strlen($data) > self::MAX_IMAGE_BYTES) {
                continue;
            }

            // Тип определяем по содержимому, а не по mime из ответа API: mime недоверенный
            // и позволял сохранить в веб-доступный каталог файл с расширением картинки.
            $imageInfo = @getimagesizefromstring($data);
            if ($imageInfo === false) {
                continue;
            }

            $ext = self::getImageExtensionByType((int)($imageInfo[2] ?? 0));
            if ($ext === null) {
                continue;
            }

            $fileName = 'gen_' . (int)$taskId . '_' . time() . '_' . $index . '.' . $ext;
            $filePath = $uploadDir . '/' . $fileName;

            if (file_put_contents($filePath, $data) !== false) {
                $savedPaths[] = '/bitrix/modules/mitup.ai/uploads/' . $dateSubdir . '/' . $fileName;
            }

            $index++;
        }

        return $savedPaths;
    }

    /**
     * Запрещает исполнение скриптов в каталоге загрузок модуля.
     *
     * Каталог раздаётся веб-сервером (там лежат сгенерированные картинки), поэтому
     * дополнительно закрываем запуск PHP и других интерпретируемых файлов.
     * На nginx .htaccess не действует — там правило нужно задавать в конфиге хоста.
     *
     * @param string $baseDir Абсолютный путь к каталогу uploads
     * @return void
     */
    private static function protectUploadDir(string $baseDir): void
    {
        if (!is_dir($baseDir)) {
            return;
        }

        $htaccess = $baseDir . '/.htaccess';
        if (file_exists($htaccess)) {
            return;
        }

        $rules = '<IfModule mod_authz_core.c>' . "\n"
            . '    <FilesMatch "\.(?i:php|php[0-9]|phtml|phar)$">' . "\n"
            . '        Require all denied' . "\n"
            . '    </FilesMatch>' . "\n"
            . '</IfModule>' . "\n"
            . '<IfModule !mod_authz_core.c>' . "\n"
            . '    <FilesMatch "\.(?i:php|php[0-9]|phtml|phar)$">' . "\n"
            . '        Deny from all' . "\n"
            . '    </FilesMatch>' . "\n"
            . '</IfModule>' . "\n";

        @file_put_contents($htaccess, $rules);
    }

    /**
     * Расширение файла по типу изображения, определённому getimagesizefromstring().
     *
     * @param int $imageType Одна из констант IMAGETYPE_*
     * @return string|null Расширение либо null, если тип не поддерживается
     */
    private static function getImageExtensionByType(int $imageType): ?string
    {
        switch ($imageType) {
            case IMAGETYPE_JPEG:
                return 'jpg';
            case IMAGETYPE_PNG:
                return 'png';
            case IMAGETYPE_WEBP:
                return 'webp';
            default:
                return null;
        }
    }
}

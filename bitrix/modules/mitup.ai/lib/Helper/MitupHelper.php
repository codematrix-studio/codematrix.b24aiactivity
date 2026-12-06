<?php
namespace Mitup\Ai\Helper;

use \Bitrix\Main\Text\Converter;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Config\Option;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;

\Bitrix\Main\Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

/**
 * Class MitupHelper
 * Provides helper functions for MitupAI module: models, status rendering, iblock links, config, etc.
 */
class MitupHelper
{
    private const MODELS_API_URL = 'https://ai.mitup.ru/api/v2/get_models';

    /** TTL кеша списка моделей (секунды), 10 минут */
    private const MODELS_CACHE_TTL = 600;

    private const MODELS_CACHE_OPTION = 'MODELS_API_CACHE';

    private const MODELS_CACHE_TIME_OPTION = 'MODELS_API_CACHE_TIME';

    private const MODELS_CACHE_KEY_HASH_OPTION = 'MODELS_API_CACHE_KEY_HASH';

    /**
     * Сбрасывает кеш списка моделей (при смене API-ключа).
     */
    public static function clearModelsCache(): void
    {
        Option::delete('mitup.ai', ['name' => self::MODELS_CACHE_OPTION]);
        Option::delete('mitup.ai', ['name' => self::MODELS_CACHE_TIME_OPTION]);
        Option::delete('mitup.ai', ['name' => self::MODELS_CACHE_KEY_HASH_OPTION]);
    }

    /**
     * Сырой ответ API get_models (один HTTP на запрос + кеш в Option).
     * @param bool $forceRefresh игнорировать кеш
     * @return array список моделей или ['error' => ...]
     */
    public static function fetchModelsRaw(bool $forceRefresh = false): array
    {
        static $requestCache = null;

        if (!$forceRefresh && $requestCache !== null) {
            return $requestCache;
        }

        $apiKey = self::getApiKey();
        if ($apiKey === '') {
            return $requestCache = ['error' => 'API key not found'];
        }

        $keyHash = md5($apiKey);

        if (!$forceRefresh) {
            $cached = self::getModelsFromOptionCache($keyHash);
            if ($cached !== null) {
                return $requestCache = $cached;
            }
        }

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        $httpClient->setHeader('Content-Type', 'application/json');
        $httpClient->setHeader('Authorization', 'Bearer ' . $apiKey);
        $httpClient->setHeader('User-Agent', 'mitupai-API-client');
        $httpClient->setTimeout(30);
        $httpClient->setStreamTimeout(30);

        $postData = json_encode(['detail' => true], JSON_UNESCAPED_UNICODE);
        $responseBody = $httpClient->post(self::MODELS_API_URL, $postData);

        if ($responseBody === false || $responseBody === null || $responseBody === '') {
            return $requestCache = ['error' => Loc::getMessage('MITUP_AI_MODELS_TIMEOUT')];
        }

        $data = json_decode($responseBody, true);

        if (!is_array($data)) {
            return $requestCache = [$responseBody];
        }

        if (isset($data['error'])) {
            return $requestCache = $data;
        }

        self::saveModelsToOptionCache($keyHash, $data);

        return $requestCache = $data;
    }

    /**
     * Returns a dictionary of available models from the API.
     * @return array Array of models or error message
     */
    public static function getModelsDictionary(): array
    {
        $data = self::fetchModelsRaw();

        if (isset($data['error'])) {
            return $data;
        }

        if (!is_array($data)) {
            return [];
        }

        $resultArr = [];
        $index = 1;
        foreach ($data as $model) {
            if (!is_array($model)) {
                continue;
            }
            if (isset($model['out_text']) && $model['out_text'] === true) {
                $resultArr[$index] = $model['output_name'];
                $index++;
            }
        }

        return $resultArr;
    }

    /**
     * Полный список моделей из API (для фильтрации text/image на фронте).
     * @return array
     */
    public static function getAllModelsDictionary(): array
    {
        $data = self::fetchModelsRaw();

        if (isset($data['error'])) {
            return $data;
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Находит модель в ответе get_models по output_name.
     */
    public static function findModelByOutputName(string $outputName): ?array
    {
        $outputName = trim($outputName);
        if ($outputName === '') {
            return null;
        }

        $data = self::fetchModelsRaw();
        if (isset($data['error']) || !is_array($data)) {
            return null;
        }

        foreach ($data as $model) {
            if (!is_array($model)) {
                continue;
            }
            if (($model['output_name'] ?? '') === $outputName) {
                return $model;
            }
        }

        return null;
    }

    /**
     * Формирует thinking/web_search для блока ai исходя из возможностей модели и выбора пользователя.
     *
     * @param array<string, bool|null> $userValues
     * @return array<string, bool>
     */
    public static function buildModelAiOptions(string $modelName, array $userValues = []): array
    {
        $model = self::findModelByOutputName($modelName);
        if (!$model) {
            return [];
        }

        $result = [];
        foreach (['thinking', 'web_search'] as $optionKey) {
            if (!array_key_exists($optionKey, $model)) {
                continue;
            }

            $capability = $model[$optionKey];
            if ($capability === null) {
                continue;
            }

            if ($capability === true) {
                $result[$optionKey] = true;
                continue;
            }

            if ($capability === false) {
                $result[$optionKey] = !empty($userValues[$optionKey]);
            }
        }

        return $result;
    }

    /**
     * Преобразует значение из БД (Y/N) в bool для buildModelAiOptions.
     */
    public static function normalizeStoredAiOption(?string $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value === 'Y' || $value === '1';
    }

    /**
     * @param array<string, mixed> $task
     * @return array<string, bool|null>
     */
    public static function buildAiUserOptionsFromTask(array $task): array
    {
        $options = [];

        if (array_key_exists('THINKING', $task)) {
            $thinking = self::normalizeStoredAiOption(isset($task['THINKING']) ? (string)$task['THINKING'] : null);
            if ($thinking !== null) {
                $options['thinking'] = $thinking;
            }
        }

        if (array_key_exists('WEB_SEARCH', $task)) {
            $webSearch = self::normalizeStoredAiOption(isset($task['WEB_SEARCH']) ? (string)$task['WEB_SEARCH'] : null);
            if ($webSearch !== null) {
                $options['web_search'] = $webSearch;
            }
        }

        return $options;
    }

    /**
     * Сохраняет пользовательский выбор thinking/web_search в формате Y/N.
     *
     * @param array<string, bool|null> $userValues
     * @return array<string, string|null>
     */
    public static function serializeAiUserOptionsForTask(string $modelName, array $userValues = []): array
    {
        $model = self::findModelByOutputName($modelName);
        $result = [
            'THINKING' => null,
            'WEB_SEARCH' => null,
        ];

        if (!$model) {
            return $result;
        }

        foreach (['thinking' => 'THINKING', 'web_search' => 'WEB_SEARCH'] as $optionKey => $fieldName) {
            if (!array_key_exists($optionKey, $model)) {
                continue;
            }

            $capability = $model[$optionKey];
            if ($capability === null) {
                continue;
            }

            if ($capability === true) {
                $result[$fieldName] = 'Y';
                continue;
            }

            if ($capability === false) {
                $result[$fieldName] = !empty($userValues[$optionKey]) ? 'Y' : 'N';
            }
        }

        return $result;
    }

    private static function getApiKey(): string
    {
        $config = self::getMitupConfig();
        if (!is_array($config)) {
            return '';
        }

        return trim((string)($config['key'] ?? ''));
    }

    private static function getModelsFromOptionCache(string $keyHash): ?array
    {
        $cachedHash = Option::get('mitup.ai', self::MODELS_CACHE_KEY_HASH_OPTION, '');
        if ($cachedHash === '' || $cachedHash !== $keyHash) {
            return null;
        }

        $cachedTime = (int)Option::get('mitup.ai', self::MODELS_CACHE_TIME_OPTION, 0);
        if ($cachedTime <= 0 || (time() - $cachedTime) >= self::MODELS_CACHE_TTL) {
            return null;
        }

        $cachedJson = Option::get('mitup.ai', self::MODELS_CACHE_OPTION, '');
        if ($cachedJson === '') {
            return null;
        }

        $decoded = json_decode($cachedJson, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function saveModelsToOptionCache(string $keyHash, array $data): void
    {
        Option::set('mitup.ai', self::MODELS_CACHE_OPTION, json_encode($data, JSON_UNESCAPED_UNICODE));
        Option::set('mitup.ai', self::MODELS_CACHE_TIME_OPTION, (string)time());
        Option::set('mitup.ai', self::MODELS_CACHE_KEY_HASH_OPTION, $keyHash);
    }

    /**
     * Returns the model name by its ID.
     * @param int|string $modelId Model ID
     * @return string|null Model name or null if not found
     */
    public static function getModelById(int|string $modelId): ?string
    {
        $models = self::getModelsDictionary();
        return $models[(int)$modelId] ?? null;
    }

    /**
     * Returns a list of all available models.
     * @return array Array of model names
     */
    public static function getModelList(): array
    {
        $dictionary = self::getModelsDictionary();
        if (isset($dictionary['error'])) {
            return [$dictionary['error']];
        }

        return array_values($dictionary);
    }

    /**
     * Получает список всех доступных моделей (текстовые и изображения)
     * @return array Массив названий всех моделей
     */
    public static function getAllModelList(): array
    {
        $allModels = self::getAllModelsDictionary();
        if (isset($allModels['error'])) {
            return [];
        }
        
        $resultArr = [];
        foreach ($allModels as $model) {
            if (isset($model['output_name'])) {
                $resultArr[] = $model['output_name'];
            }
        }
        
        return $resultArr;
    }

    /**
     * Renders a status button for the element based on its status.
     * @param int $status Status ID
     * @param int $elementId Element ID
     * @return string HTML for the status button
     */
    public static function renderStatusButtonTasksView(int $status, int $elementId, string $type, int $taskId): string
    {
        switch ($status) {
            case 0:
            case 1:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-remove mitup-grid-action-btn" onclick="event.stopPropagation(); stopObjectTasksView(' . $elementId . ', `' . $type . '`, ' . $taskId . ')" name="stop" id="stop_button_' . $elementId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STOP_GENERATION_TITLE")) . '"></button>';

            case 2:
                return '<div class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business mitup-grid-action-btn" onclick="event.stopPropagation(); genObjectTasksView(' . $elementId . ', `' . $type . '`, ' . $taskId . ');" id="gen_button_' . $elementId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID2")) . '"></div>';

            case 3:
            case 4:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-danger ui-btn-icon-business mitup-grid-action-btn" onclick="event.stopPropagation(); genObjectTasksView(' . $elementId . ', `' . $type . '`, ' . $taskId . ')" name="save" id="gen_button_' . $elementId . '" title="' . Loc::getMessage("MITUP_AI_STATUS_ID3") . '"></button>';

            default:
                return '';
        }
    }

    /**
     * Renders a status button for the element based on its status.
     * @param int $status Status ID
     * @param int $elementId Element ID
     * @return string HTML for the status button
     */
    public static function renderStatusButton(int $status, int $elementId): string
    {
        switch ($status) {
            case 0:
            case 1:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-remove mitup-grid-action-btn" onclick="event.stopPropagation(); stopObject([' . $elementId . '])" name="stop" id="stop_button_' . $elementId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STOP_GENERATION_TITLE")) . '"></button>';

            case 2:
                return '<div class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business mitup-grid-action-btn" onclick="event.stopPropagation(); genObject([' . $elementId . '])" id="gen_button_' . $elementId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID2")) . '"></div>';

            case 3:
            case 4:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-danger ui-btn-icon-business mitup-grid-action-btn" onclick="event.stopPropagation(); genObject([' . $elementId . '])" name="save" id="gen_button_' . $elementId . '" title="' . Loc::getMessage("MITUP_AI_STATUS_ID3") . '"></button>';

            default:
                return '';
        }
    }

    /**
     * Renders a "Set" button for the element based on its status.
     * @param int $statusId Status ID
     * @param int|string $id Element or section ID
     * @param string|int $statusSet Status set flag (default: "0")
     * @return string HTML for the set button
     */
    public static function getSetButton(int $statusId, int|string $id, $statusSet = "0"): string
    {
        $title = Loc::getMessage("MITUP_AI_SET_TITLE");
        $button = '<button type="button" class="ui-btn ui-btn-primary ui-btn-icon-done ui-btn-sm mitup-grid-action-btn';

        switch ($statusId) {
            case 2:
                $button .= '" onclick="event.stopPropagation(); setObject(' . $id . ')"';
                break;

            case 0:
            case 1:
            case 3:
            case 4:
                $button .= ' ui-btn-disabled" onclick="event.stopPropagation(); setObject(' . $id . ')"';
                break;
        }

        $button .= ' name="save" id="set_button_' . $id . '" title="' . $title . '"></button>';

        return $button;
    }

    /**
     * Renders a "Set" button for the element based on its status.
     * @param int $statusId Status ID
     * @param int|string $id Element or section ID
     * @param string|int $statusSet Status set flag (default: "0")
     * @return string HTML for the set button
     */
    public static function getSetButtonTasksView(int $statusId, int|string $id, string $type, int $taskId): string
    {
        $title = Loc::getMessage("MITUP_AI_SET_TITLE");
        $button = '<button type="button" class="ui-btn ui-btn-primary ui-btn-icon-done ui-btn-sm mitup-grid-action-btn';

        switch ($statusId) {
            case 2:
                $button .= '" onclick="event.stopPropagation(); setObjectTasksView(' . $id . ', `' . $type . '`, ' . $taskId . ')"';
                break;

            case 0:
            case 1:
            case 3:
            case 4:
                $button .= ' ui-btn-disabled" onclick="event.stopPropagation(); setObjectTasksView(' . $id . ', `' . $type . '`, ' . $taskId . ')"';
                break;
        }

        $button .= ' name="save" id="set_button_' . $id . '" title="' . $title . '"></button>';

        return $button;
    }

    /**
     * Renders a status button for uniqueness view.
     * @param int $status Status ID
     * @param int $elementId Element ID
     * @param string $type Element type (E or S)
     * @param int $taskId Task ID
     * @param int $recordId Record ID in ModalUniquenessTable
     * @return string HTML for the status button
     */
    public static function renderStatusButtonUniquenessView(int $status, int $elementId, string $type, int $taskId, int $recordId = 0): string
    {
        switch ($status) {
            case 0:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business ui-btn-disabled mitup-uniq-regenerate" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID0")) . '"></button>';

            case 1:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business ui-btn-disabled mitup-uniq-regenerate" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID1")) . '"></button>';

            case 2:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business mitup-uniq-regenerate" data-record-id="' . htmlspecialchars($recordId, ENT_QUOTES, 'UTF-8') . '" data-task-id="' . htmlspecialchars($taskId, ENT_QUOTES, 'UTF-8') . '" onclick="recheckUniquenessTasksView(' . $recordId . ', ' . $taskId . ');" id="recheck_button_' . $recordId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID2")) . '"></button>';

            case 3:
                return '<button type="button" class="ui-btn ui-btn-sm ui-btn-icon-business ui-btn-danger mitup-uniq-regenerate" data-record-id="' . htmlspecialchars($recordId, ENT_QUOTES, 'UTF-8') . '" data-task-id="' . htmlspecialchars($taskId, ENT_QUOTES, 'UTF-8') . '" onclick="recheckUniquenessTasksView(' . $recordId . ', ' . $taskId . ');" id="recheck_button_' . $recordId . '" title="' . Converter::getHtmlConverter()->encode(Loc::getMessage("MITUP_AI_STATUS_ID3")) . '"></button>';
            default:
                return '';
        }
    }

    /**
     * Returns an admin link to the iblock element or section with its name.
     * @param int $id Element or section ID
     * @param string $type "E" for element, "S" for section
     * @param mixed $element Element or section data
     * @return string HTML link to the element or section, or error message
     */
    public static function getIblockPathWithLinks(int $id, string $type, $element): string
    {
        if ($type == "E") {
            $element = \CIBlockElement::GetByID($id)->GetNextElement();
            if (!$element) {
                return Loc::getMessage("MITUP_AI_ELEMENT_DELETED");
            }
            $fields = $element->GetFields();
            $iblockId = (int)$fields['IBLOCK_ID'];
            $elementName = (string)$fields['NAME'];
            $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
            $elementAdminLink = '/bitrix/admin/iblock_element_edit.php?IBLOCK_ID='
                . $iblockId
                . '&type=' . rawurlencode((string)$fields['IBLOCK_TYPE_ID'])
                . '&ID=' . $id
                . '&lang=' . rawurlencode($lang);

            return '<a href="' . htmlspecialcharsbx($elementAdminLink) . '" target="_blank">'
                . htmlspecialcharsbx($elementName) . '</a>';
        }

        if ($type == "S") {
            $section = \CIBlockSection::GetByID($id)->GetNext();
            if (!$section) {
                return Loc::getMessage("MITUP_AI_SECTION_DELETED");
            }
            $iblockId = (int)$section['IBLOCK_ID'];
            $sectionName = (string)$section['NAME'];
            $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
            $sectionLink = '/bitrix/admin/iblock_section_edit.php?IBLOCK_ID='
                . $iblockId
                . '&type=' . rawurlencode((string)$section['IBLOCK_TYPE_ID'])
                . '&ID=' . $id
                . '&lang=' . rawurlencode($lang);

            return '<a href="' . htmlspecialcharsbx($sectionLink) . '" target="_blank">'
                . htmlspecialcharsbx($sectionName) . '</a>';
        }

        return Loc::getMessage("MITUP_AI_NOT_FOUND");
    }

    /**
     * Returns API limits from the MitupAI API.
     * @param int|null $startTime Start time for retry timeout (null for first call)
     * @return array Array of limits or error message
     */
    public static function getApiLimits($startTime = null): array
    {
        $config = self::getMitupConfig();
        $apiKey = $config['key'] ?? '';
        if (!$apiKey) {
            return ['error' => 'API key not found'];
        }

        if ($startTime === null) $startTime = time();
        
        $url = 'https://ai.mitup.ru/api/v2/get_limits';
        $httpClient = new \Bitrix\Main\Web\HttpClient();
        $httpClient->setHeader('Content-Type', 'application/json');
        $httpClient->setHeader('Authorization', 'Bearer ' . $apiKey);
        $httpClient->setHeader('User-Agent', 'mitupai-API-client');
        $httpClient->setTimeout(60);
        $httpClient->setStreamTimeout(60);
        $postData = json_encode(['detail' => true], JSON_UNESCAPED_UNICODE);
        
        $result = $httpClient->post($url, $postData);
        $data = json_decode($result, true);

        if (is_array($data) && isset($data['available'])) {
            return $data['available'];
        } else if (isset($data['error']) && $data['error'] == Loc::getMessage('MITUP_AI_MODAL_ERROR_UNCORRECT_KEY')){
            return ['error'=> Loc::getMessage('MITUP_AI_MODAL_ERROR_UNCORRECT_KEY')];
        }

        $elapsedTime = time() - $startTime;
        if ($elapsedTime >= 30) { // 5 minutes = 300 seconds
            return ['error' => 'Failed to get API limits after 5 minutes: ' . $result];
        }

        sleep(10);

        return self::getApiLimits($startTime);
    }

    /**
     * Returns MitupAI configuration from Bitrix options.
     * @return array|string Array with config or error message
     */
    public static function getMitupConfig()
    {
        $mitupKeyProject = trim(Option::get('mitup.ai', "API_KEY"));

        if (!$mitupKeyProject) {
            return Loc::getMessage("MITUP_AI_NO_LOGIN_OR_KEYPROJECT");
        }

        return [
            'key' => $mitupKeyProject
        ];
    }

    /**
     * Абсолютный путь к каталогу загрузок модуля.
     */
    public static function getModuleUploadsDir(): string
    {
        return rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/')
            . '/bitrix/modules/mitup.ai/uploads';
    }

    /**
     * Разрешает только файлы из /bitrix/modules/mitup.ai/uploads (защита от path traversal).
     */
    public static function resolveModuleUploadPath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }

        $docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');
        if (strpos($path, $docRoot) === 0) {
            $path = substr($path, strlen($docRoot));
        }
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if (!preg_match('#^/bitrix/modules/mitup\.ai/uploads/#', $path)) {
            return null;
        }

        $baseDir = realpath(self::getModuleUploadsDir());
        if ($baseDir === false) {
            return null;
        }

        $absolute = realpath($docRoot . $path);
        if ($absolute === false || !is_file($absolute)) {
            return null;
        }

        $baseNorm = rtrim(str_replace('\\', '/', $baseDir), '/');
        $absNorm = str_replace('\\', '/', $absolute);
        if ($absNorm !== $baseNorm && strpos($absNorm, $baseNorm . '/') !== 0) {
            return null;
        }

        return $absolute;
    }

    /**
     * Подготовка RESULT для колонки грида: картинки (Fancybox), текст или HTML как исходник (теги видны).
     *
     * @param array<int, array<string, mixed>> $tasksInfo [ID_TASK => row]
     */
    public static function formatGenerationResultForGrid(
        string $result,
        int $taskId,
        array $tasksInfo,
        int $elementId = 0
    ): string {
        $result = mb_convert_encoding($result, 'UTF-8', 'UTF-8');
        if ($result === '') {
            return '';
        }

        if (preg_match('/\/bitrix\/modules\/mitup\.ai\/uploads\//', $result)) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $result))));
            $imgs = [];
            $group = 'mitup-result-' . ($elementId > 0 ? $elementId : $taskId);
            $groupEsc = htmlspecialchars($group, ENT_QUOTES, 'UTF-8');
            foreach ($parts as $p) {
                if ($p === '') {
                    continue;
                }
                if ($p[0] !== '/') {
                    $p = '/' . $p;
                }
                if (!preg_match('#^/bitrix/modules/mitup\.ai/uploads/#', $p)) {
                    continue;
                }
                $alt = basename($p);
                $src = htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
                $altEsc = htmlspecialchars($alt, ENT_QUOTES, 'UTF-8');
                $imgs[] = '<a href="' . $src . '" data-fancybox="' . $groupEsc . '" data-caption="' . $altEsc . '">'
                    . '<img src="' . $src . '" alt="' . $altEsc . '" style="max-width:120px;max-height:120px;border:1px solid #eee;border-radius:4px;margin:2px;" />'
                    . '</a>';
            }

            return !empty($imgs) ? implode('<br>', $imgs) : htmlspecialchars($result, ENT_QUOTES, 'UTF-8');
        }

        $decoded = UnicodeEmojiParser::decodeText($result);
        $isHtmlFormat = isset($tasksInfo[$taskId]) && (string)($tasksInfo[$taskId]['HTML'] ?? '0') === '1';

        if ($isHtmlFormat) {
            // В гриде показываем разметку как текст (теги видны), без &quot; и прочих сущностей
            $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return htmlspecialchars($decoded, ENT_QUOTES, 'UTF-8');
    }
}
<?php

$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_TITLE'] = 'Проверить доступность путей';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_DESCRIPTION'] = 'HEAD/GET-проверка путей своего домена: код ответа, Content-Type, редиректы и security-заголовки.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_PATHS'] = 'Пути от корня сайта, например `/.env` или `/bitrix/backup/`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_SITE_ID'] = 'ID сайта; по умолчанию основной сайт.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_METHOD'] = 'Метод проверки: head или get.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_TIMEOUT'] = 'Таймаут запроса в секундах.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_OWN_DOMAIN'] = 'Проверяются только домены текущего сайта.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_HEAD'] = 'HEAD не скачивает тело; при 405/501 повтори с `method=get`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_GIT'] = 'Типовые цели: `/.git/config`, `/.env`, `/bitrix/backup/`, `/upload/`, `/bitrix/license_key.php`, `/bitrix/modules/main/include.php`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_NOT_PROOF'] = 'Код 200 означает доступность по HTTP, но не гарантирует содержимое.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_ACCESS'] = 'Недостаточно прав для проверки доступности.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_PATHS'] = 'Не указаны пути.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_PATH'] = 'Путь должен начинаться с `/` и не содержать `..`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_SITE'] = 'Сайт не найден.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_DOMAIN'] = 'Домен не найден или не принадлежит сайту.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_STATUS'] = 'Сервер не вернул статус.';

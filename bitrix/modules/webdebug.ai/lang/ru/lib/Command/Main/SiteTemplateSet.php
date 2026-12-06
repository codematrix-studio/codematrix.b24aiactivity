<?php

$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_TITLE'] = 'Привязка шаблона к сайту';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_DESCRIPTION'] = 'Устанавливает или удаляет привязку шаблона к сайту по условию: без условия, для папки или по параметру URL. Для условия path или url правило можно удалить; условие default удалить нельзя, его можно только заменить другим шаблоном.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_SITE_ID'] = 'Идентификатор сайта, например s1. Обязательный параметр.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_TEMPLATE'] = 'Идентификатор существующего шаблона сайта. Обязателен для action=set.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_ACTION'] = 'Действие: set — установить шаблон, delete — удалить правила для условия path или url.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_CONDITION'] = 'Тип условия: default — без условия, path — для папки, url — по параметру URL.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_PATH'] = 'Папка для условия path. Можно указывать со слешем или без; файл задать нельзя.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_URL_PARAM'] = 'Имя GET-параметра для условия url.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_URL_VALUE'] = 'Значение GET-параметра для условия url.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_ACTION'] = '`action=set` устанавливает шаблон, `action=delete` удаляет правила для условия path или url.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_SITE'] = 'Сайт обязателен: публичные файлы создаются в контексте конкретного сайта.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_PATH'] = 'Для path задаётся только папка. Путь нормализуется к виду `/promo/`.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_URL'] = 'Для url передаются `url_param` и `url_value`; условие формируется как в Битриксе.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_DUPLICATES'] = 'Если у сайта есть несколько правил с таким же условием, остаётся одно правило с новым шаблоном, остальные дубли удаляются.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_OTHER_CONDITIONS'] = 'Правила других типов (группы, период, PHP и другие) не изменяются.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_ACCESS'] = 'Недостаточно прав для изменения шаблонов сайта.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SITE'] = 'Не указан идентификатор сайта.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SITE_NOT_FOUND'] = 'Сайт #SITE_ID# не найден.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_TEMPLATE'] = 'Шаблон `#TEMPLATE#` не найден.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_CONDITION'] = 'Неизвестный или некорректный тип условия.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_ACTION'] = 'Неизвестное действие.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_DELETE_DEFAULT'] = 'Условие без условия удалить нельзя: установи другой шаблон.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_PATH'] = 'Укажи корректную папку для условия path.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_URL'] = 'Для условия url укажи `url_param` и `url_value`.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SAVE'] = 'Не удалось сохранить привязку шаблона: #ERROR#';

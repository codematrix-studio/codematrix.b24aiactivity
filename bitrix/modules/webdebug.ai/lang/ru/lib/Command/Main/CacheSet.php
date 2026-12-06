<?php

$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_TITLE'] = 'Управление кешированием';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_DESCRIPTION'] = 'Включает или отключает отдельно компонентный кеш, управляемый кеш и композитный сайт. Для композита доступны режимы off, standard и auto. Использовать только в крайних случаях и только на время проверки; после проверки кеширование нужно вернуть в исходное состояние.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_COMPONENT_CACHE'] = 'Компонентный кеш: true — включить, false — отключить.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_MANAGED_CACHE'] = 'Управляемый кеш: true — включить, false — отключить.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_COMPOSITE_CACHE'] = 'Композитный сайт: off — выключить, standard — обычный композит, auto — авто композит.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_WARNING'] = 'Отключение кеша снижает производительность и может сильно увеличить нагрузку на сайт. Используй только для диагностики и сразу включай кеш обратно.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_TYPES'] = 'Можно менять каждый тип отдельно: `component_cache`, `managed_cache`, `composite_cache`.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_COMPOSITE'] = 'Для `composite_cache` используй `off`, `standard` или `auto`. Авто композит включает FRAME_MODE и AUTO_UPDATE.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_RESTORE'] = 'В результате возвращается состояние до и после изменения, чтобы можно было вернуть прежние настройки.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_ACCESS'] = 'Недостаточно прав для управления кешированием.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_EMPTY'] = 'Укажи хотя бы один параметр: component_cache, managed_cache или composite_cache.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_COMPOSITE'] = 'Некорректный режим композита. Допустимы off, standard и auto.';

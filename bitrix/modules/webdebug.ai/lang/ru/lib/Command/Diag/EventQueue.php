<?php

$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_TITLE'] = 'Очередь почтовых событий';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_DESCRIPTION'] = 'Показывает количество почтовых событий по статусам SUCCESS_EXEC: 0 — нет шаблона события, Y — успешно, N — ожидает, F — ошибка, и последние 10 событий каждого статуса. Без site_id возвращает разрез по всем активным сайтам.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_PARAM_SITE_ID'] = 'Идентификатор сайта. Если указан, возвращается только его статистика.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_FILTER'] = 'Без `site_id` команда возвращает все сайты; с `site_id` — только указанный сайт.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_STATUSES'] = '`0` — нет шаблона события, `Y` — успешно, `N` — ожидает, `F` — ошибка; сопоставление статусов возвращается в `statuses`, `total` — сумма всех статусов сайта.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_FORMAT'] = '`headers` задаёт колонки строк событий. `items` — объект по сайтам: для статусов `0`, `Y`, `N`, `F` возвращаются `total` и `last` (последние 10 событий), `total` сайта — сумма всех статусов; `statuses` содержит расшифровку статусов. Строки разделены табуляцией, пустые значения и `false` выводятся как `—`.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_ERROR_ACCESS'] = 'Недостаточно прав для чтения очереди почтовых событий.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_ERROR_SITE_NOT_FOUND'] = 'Сайт `#SITE#` не найден.';

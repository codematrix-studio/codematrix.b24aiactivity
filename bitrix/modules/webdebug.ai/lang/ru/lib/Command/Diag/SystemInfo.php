<?php

$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_TITLE'] = 'Системная информация';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_DESCRIPTION'] = 'Возвращает параметры окружения: DOCUMENT_ROOT, квоту диска, версию PHP, SAPI, ОС, часовой пояс, хост, память, временный каталог, ключевые ini-настройки, расширения PHP, состояние OPcache, SSL-сертификат и срок регистрации домена текущего сайта.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_QUOTA'] = '`DISK_QUOTA` — свободно/всего, например `35.5Gb/57.7Gb`.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_ROOT'] = 'DOCUMENT_ROOT используется всеми файловыми командами как корень сайта.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_DOMAIN'] = '`DOMAIN` — домен текущего сайта, срок регистрации (`EXPIRES`), дней до окончания (`DAYS_LEFT`) и ошибка получения данных, если они недоступны.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_PHP'] = '`PHP` содержит `EXTENSIONS`, `INI` и `OPCACHE`; для проверки лимитов и кеша PHP достаточно этого блока.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_SSL'] = '`SSL` проверяет HTTPS-сертификат домена текущего сайта: `VALID`, `DAYS_LEFT`, `VALID_FROM`, `VALID_TO`, `ISSUER`, `SUBJECT` и `ERROR`.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_ACCESS'] = 'Недостаточно прав для получения системной информации.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN'] = 'Не удалось определить домен текущего сайта.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_CONNECT'] = 'Не удалось подключиться к WHOIS-серверу.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_EXPIRY'] = 'Не удалось определить срок регистрации домена.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_HTTP'] = 'Не удалось выполнить RDAP-запрос.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_DOMAIN'] = 'Не удалось определить домен текущего сайта.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_OPENSSL'] = 'Расширение OpenSSL недоступно.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_CONNECT'] = 'Не удалось подключиться к сайту по HTTPS.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_CERTIFICATE'] = 'Сертификат не получен.';

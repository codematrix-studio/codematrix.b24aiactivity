<?php

$MESS['HELP'] = "Usage: php cli.php <command> [options]\n\n"
	. "Commands:\n"
	. "  module:info   Информация о модуле и окружении\n"
	. "  db:update     Создать отсутствующие таблицы модуля\n"
	. "  tables:show   Вывести SQL-схему таблиц модуля\n"
	. "  tables:dump   Записать SQL-схему в install.sql и uninstall.sql\n"
	. "  commands:list Список зарегистрированных команд\n"
	. "  commands:all  Вывести полный каталог команд в JSON\n"
	. "  commands:tree Вывести команды деревом групп\n"
	. "  commands:show Метаданные одной команды: commands:show <id>\n"
	. "  commands:run  Выполнить команду: commands:run <id> --mode=plan|action --params='{}'\n"
	. "                Добавьте --dry-run для проверки, --trace для вывода отчёта отладки\n"
	. "  provider:key  Сохранить API-ключ интеграции: provider:key <id> [--key=VALUE]"
	. " [--from-env=NAME] [--from-file=PATH] [--delete]\n"
	. "  provider:check Отправить тестовый запрос: provider:check [id]\n"
	. "  provider:models Список моделей интеграции: provider:models <id> [--refresh]\n\n"
	. "Options:\n"
	. "  --site=<id>   ID сайта Битрикс\n"
	. "  --lang=<id>   ID языка, по умолчанию en\n"
	. "  --ru          Выводить сообщения на русском\n"
	. "  --user=<id>   ID пользователя для логов\n"
	. "  --debug       Включить режим отладки\n"
	. "  --verbose     Включить подробный вывод\n"
	. "  --help        Показать эту справку\n";
$MESS['MODULE_LABEL'] = 'Модуль: #ID#';
$MESS['VERSION_LABEL'] = 'Версия: #VERSION#';
$MESS['PHP_LABEL'] = 'PHP: #VERSION#';
$MESS['DOCUMENT_ROOT_LABEL'] = 'Корень сайта: #PATH#';
$MESS['DB_UNAVAILABLE'] = 'Соединение с базой данных недоступно.';
$MESS['SCHEMA_NOT_FOUND'] = 'Файл схемы не найден: #FILE#';
$MESS['TABLES_UPDATED'] = 'Таблицы модуля актуальны.';
$MESS['SCHEMA_WRITE_FAILED'] = 'Не удалось записать файлы SQL-схемы.';
$MESS['SCHEMA_WRITTEN'] = 'SQL-схема записана.';
$MESS['COMMAND_NOT_FOUND'] = 'Команда не найдена: #ID#';
$MESS['ADMIN_ONLY'] = 'Только администраторы могут выполнять команды.';
$MESS['PARAMS_JSON'] = 'Параметр --params должен быть JSON-объектом.';
$MESS['MODE_REQUIRED'] = 'Требуется параметр --mode=plan|action.';
$MESS['EXECUTION_FAILED'] = 'Ошибка выполнения: #ERROR#';
$MESS['KEY_USAGE'] = "Usage: php cli.php provider:key <id> [--key=VALUE] [--from-env=NAME] [--from-file=PATH] [--delete]";
$MESS['KEY_DELETED'] = 'Ключ удалён для #ID#.';
$MESS['ENV_EMPTY'] = 'Переменная окружения #NAME# пуста.';
$MESS['KEY_FILE_UNREADABLE'] = 'Файл ключа недоступен для чтения: #FILE#';
$MESS['KEY_PROMPT'] = 'API-ключ для #ID#: ';
$MESS['KEY_SINGLE_LINE'] = 'Ключ должен быть одной строкой.';
$MESS['KEY_INVALID'] = 'Ключ должен быть одной строкой без пробелов и переводов строк.';
$MESS['INTEGRATION_NOT_FOUND'] = 'Интеграция не найдена: #ID#';
$MESS['KEY_SAVED'] = 'Ключ сохранён для #ID#.';
$MESS['PROBE_PROMPT'] = 'Ответь одним словом: pong';
$MESS['MODELS_USAGE'] = 'Usage: php cli.php provider:models <id> [--refresh]';
$MESS['UNKNOWN_COMMAND'] = 'Неизвестная команда: #COMMAND#';

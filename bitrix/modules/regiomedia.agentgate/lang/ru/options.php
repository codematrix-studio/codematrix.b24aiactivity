<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

$MESS['OVERPLAN_AG_OPT_TAB_MAIN'] = 'Шлюз';
$MESS['OVERPLAN_AG_OPT_TAB_MAIN_TITLE'] = 'Общий выключатель, правила сайта и сроки хранения';
$MESS['OVERPLAN_AG_OPT_ENABLED'] = 'Шлюз работает';
$MESS['OVERPLAN_AG_OPT_ENABLED_HINT'] = 'Общий выключатель. Снимите галочку — и все ключи перестанут работать сразу, пока вы не включите шлюз снова. Отдельный ключ выключается в списке ключей.';
$MESS['OVERPLAN_AG_OPT_SITE_RULES'] = 'Правила сайта для агентов';
$MESS['OVERPLAN_AG_OPT_SITE_RULES_HINT'] = 'Этот текст агент получает при подключении и по запросу: стиль текстов, что можно и чего нельзя, как устроены разделы. Пишите как памятку новому редактору.';
$MESS['OVERPLAN_AG_OPT_LOG_DAYS'] = 'Сколько дней хранить журнал';
$MESS['OVERPLAN_AG_OPT_LOG_DAYS_HINT'] = '';
$MESS['OVERPLAN_AG_OPT_BACKUP_DAYS'] = 'Сколько дней хранить копии страниц';
$MESS['OVERPLAN_AG_OPT_BACKUP_DAYS_HINT'] = 'Пока копия хранится, правку можно откатить.';

$MESS['OVERPLAN_AG_OPT_TAB_NOTIFY'] = 'Уведомления и защита';
$MESS['OVERPLAN_AG_OPT_TAB_NOTIFY_TITLE'] = 'О чём сообщать владельцу и когда блокировать адрес';
$MESS['OVERPLAN_AG_OPT_ALERTS_ENABLED'] = 'Сообщать о подозрительном сразу';
$MESS['OVERPLAN_AG_OPT_ALERTS_ENABLED_HINT'] = 'Блокировка адреса после неудачных попыток входа; ключ пришёл с неразрешённого адреса; запрос с выключенным или просроченным ключом; ключ превысил лимит запросов или исчерпал суточный лимит записей. Об одном и том же — не чаще раза в час.';
$MESS['OVERPLAN_AG_OPT_ALERT_NEW_IP'] = 'Сообщать, когда ключ впервые пришёл с нового адреса';
$MESS['OVERPLAN_AG_OPT_ALERT_NEW_IP_HINT'] = 'Полезно, если агент работает с постоянного адреса. Если агент ходит с ноутбука из разных сетей, уведомлений будет много — тогда выключите.';
$MESS['OVERPLAN_AG_OPT_DAILY_SUMMARY'] = 'Присылать сводку раз в сутки';
$MESS['OVERPLAN_AG_OPT_DAILY_SUMMARY_HINT'] = 'Утром — что агенты сделали за вчера: вызовы, изменения на сайте, ошибки, неудачные попытки входа, черновики, которые ждут публикации, ключи с истекающим сроком. В дни без событий сводка не приходит.';
$MESS['OVERPLAN_AG_OPT_NOTIFY_EMAIL'] = 'Почта владельца';
$MESS['OVERPLAN_AG_OPT_NOTIFY_EMAIL_HINT'] = 'Пусто — почта сайта из настроек главного модуля.';
$MESS['OVERPLAN_AG_OPT_NOTIFY_EMAIL_DEFAULT'] = 'почта сайта';
$MESS['OVERPLAN_AG_OPT_TELEGRAM_TOKEN'] = 'Токен бота Telegram';
$MESS['OVERPLAN_AG_OPT_TELEGRAM_TOKEN_HINT'] = 'Необязательно. Если задать токен и чат, уведомления придут ещё и в Telegram — с вашего сервера, через вашего бота.';
$MESS['OVERPLAN_AG_OPT_TELEGRAM_CHAT'] = 'Чат Telegram';
$MESS['OVERPLAN_AG_OPT_TELEGRAM_CHAT_HINT'] = '';
$MESS['OVERPLAN_AG_OPT_TELEGRAM_CHAT_DEFAULT'] = '';
$MESS['OVERPLAN_AG_OPT_SECRET_SET'] = 'сохранён, введите новый для замены';
$MESS['OVERPLAN_AG_OPT_SECRET_CLEAR'] = 'удалить сохранённый';
$MESS['OVERPLAN_AG_OPT_FAIL_LIMIT'] = 'Блокировать адрес после стольких неудачных попыток входа за 10 минут';
$MESS['OVERPLAN_AG_OPT_FAIL_LIMIT_HINT'] = 'Неудачная попытка — запрос без ключа, с неизвестным, выключенным или просроченным ключом либо с неразрешённого адреса.';
$MESS['OVERPLAN_AG_OPT_FAIL_LOCK_MINUTES'] = 'На сколько минут блокировать';
$MESS['OVERPLAN_AG_OPT_FAIL_LOCK_MINUTES_HINT'] = 'Заблокированному адресу шлюз отказывает, не проверяя ключ. Снять блокировку раньше можно на странице ключей.';

$MESS['OVERPLAN_AG_OPT_OAUTH_ENABLED'] = 'Разрешить подключение через окно согласия';
$MESS['OVERPLAN_AG_OPT_OAUTH_ENABLED_HINT'] = 'Для программ, где задаётся только адрес сервера: claude.ai, ChatGPT, Битрикс24 Коворк/Код. Программа открывает окно этого сайта, администратор входит и разрешает доступ. Если такими программами не пользуетесь, можно выключить: останется только вход по ключу.';

$MESS['OVERPLAN_AG_OPT_SITE_ID'] = 'Сайт, на котором работает шлюз';
$MESS['OVERPLAN_AG_OPT_SITE_ID_HINT'] = 'Для установки с несколькими сайтами. Шлюз отвечает только на адресах этого сайта, агентам видны только его инфоблоки, поля поиска по адресу подставляются только на его страницах, правило служебных адресов и шаблоны писем создаются только у него. Другие сайты установки шлюз не трогает.';
$MESS['OVERPLAN_AG_OPT_SITE_DEFAULT'] = '(сайт по умолчанию)';
$MESS['OVERPLAN_AG_OPT_PUBLIC_HOST'] = 'Публичный адрес сайта';
$MESS['OVERPLAN_AG_OPT_PUBLIC_HOST_HINT'] = 'Обычно не нужен: берётся из поля «URL сервера» в настройках сайта. Заполните, если сайт открыт посетителям под другим именем, чем видит сервер, — например, стоит за прокси. Только имя, без https:// и пути: example.ru.';
$MESS['OVERPLAN_AG_OPT_PUBLIC_HOST_NOW'] = 'Адрес шлюза для агентов: <b>#URL#</b>';
$MESS['OVERPLAN_AG_OPT_URLSEO_ENABLED'] = 'Поля поиска по адресу';
$MESS['OVERPLAN_AG_OPT_URLSEO_ENABLED_HINT'] = 'Шлюз подставляет title, description, H1 и canonical, заданные агентами для адресов страниц, и даёт им инструменты seo_get, seo_check, seo_set. Выключите, если на сайте поля по адресу уже ведёт другая система: две записи на один адрес будут спорить.';
$MESS['OVERPLAN_AG_OPT_REDIRECTS_ENABLED'] = 'Переадресации 301 шлюза';
$MESS['OVERPLAN_AG_OPT_REDIRECTS_ENABLED_HINT'] = 'Шлюз ставит переадресацию, когда агент меняет код или место раздела. Выключите, если переадресации на сайте ведёт другая система: тогда агенты не смогут менять адреса разделов вовсе.';
$MESS['OVERPLAN_AG_OPT_INCLUDE_DIRS'] = 'Папки включаемых областей';
$MESS['OVERPLAN_AG_OPT_INCLUDE_DIRS_HINT'] = 'Папки от корня сайта, по одной в строке, например <code>include</code>. Агент с правом на включаемые области видит и правит только файлы .php и .html в этих папках, и только текст вне PHP-кода. Папки bitrix, upload и local указать нельзя.';
$MESS['OVERPLAN_AG_OPT_PAGE_DIRS'] = 'Папки страниц-файлов';
$MESS['OVERPLAN_AG_OPT_PAGE_DIRS_HINT'] = 'Страницы, которые лежат файлами, а не в инфоблоках, например <code>about</code>, <code>contacts</code>, <code>delivery</code> — по одной в строке. Пусто — страницы-файлы агенту недоступны. Агент правит только текст вне PHP-кода. Папки bitrix, upload и local указать нельзя.';

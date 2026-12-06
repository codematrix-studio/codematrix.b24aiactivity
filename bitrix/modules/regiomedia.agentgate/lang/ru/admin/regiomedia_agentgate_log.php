<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

$MESS['OVERPLAN_AG_LOG_TITLE'] = 'Агентский шлюз: журнал и черновики';
$MESS['OVERPLAN_AG_LOG_TO_KEYS'] = 'Ключи агентов';
$MESS['OVERPLAN_AG_LOG_SETTINGS'] = 'Настройки';
$MESS['OVERPLAN_AG_LOG_SWITCHED_OFF'] = 'Шлюз выключен общим выключателем в настройках: ни один ключ сейчас не работает.';
$MESS['OVERPLAN_AG_LOG_TAB_LOG'] = 'Журнал';
$MESS['OVERPLAN_AG_LOG_TAB_DRAFTS'] = 'Черновики агентов: #COUNT#';

$MESS['OVERPLAN_AG_LOG_F_KEY'] = 'Агент';
$MESS['OVERPLAN_AG_LOG_F_ALL'] = 'все';
$MESS['OVERPLAN_AG_LOG_F_WRITES'] = 'только изменения на сайте';
$MESS['OVERPLAN_AG_LOG_F_SHOW'] = 'Показать';

$MESS['OVERPLAN_AG_LOG_COL_TIME'] = 'Когда';
$MESS['OVERPLAN_AG_LOG_COL_KEY'] = 'Агент';
$MESS['OVERPLAN_AG_LOG_COL_TOOL'] = 'Действие';
$MESS['OVERPLAN_AG_LOG_COL_RESULT'] = 'Итог';
$MESS['OVERPLAN_AG_LOG_COL_PAGE'] = 'Страница';
$MESS['OVERPLAN_AG_LOG_COL_WHAT'] = 'Что произошло';
$MESS['OVERPLAN_AG_LOG_COL_FROM'] = 'Откуда';
$MESS['OVERPLAN_AG_LOG_COL_TYPE'] = 'Тип контента';
$MESS['OVERPLAN_AG_LOG_COL_CREATED'] = 'Создан';
$MESS['OVERPLAN_AG_LOG_MS'] = 'мс';
$MESS['OVERPLAN_AG_LOG_BY_HUMAN'] = 'человек в админке';
$MESS['OVERPLAN_AG_LOG_STATUS_OK'] = 'выполнено';
$MESS['OVERPLAN_AG_LOG_STATUS_ERROR'] = 'ошибка агента';
$MESS['OVERPLAN_AG_LOG_STATUS_DENIED'] = 'отказано';

$MESS['OVERPLAN_AG_LOG_ROLLBACK'] = 'Вернуть как было';
$MESS['OVERPLAN_AG_LOG_ROLLBACK_CONFIRM'] = 'Вернуть к состоянию до этой правки? Если правка была частью пакета, вернётся весь пакет. Нынешнее состояние тоже сохранится копией.';
$MESS['OVERPLAN_AG_LOG_PUBLISH'] = 'Опубликовать';
$MESS['OVERPLAN_AG_LOG_NEWER'] = '← новее';
$MESS['OVERPLAN_AG_LOG_OLDER'] = 'старше →';

$MESS['OVERPLAN_AG_LOG_DONE_ROLLED'] = 'Возвращено состояние из копии. Отмена отката — такой же кнопкой у новой записи журнала.';
$MESS['OVERPLAN_AG_LOG_DONE_PUBLISHED'] = 'Черновик опубликован.';
$MESS['OVERPLAN_AG_LOG_DONE_DENIED'] = 'Недостаточно прав или истекла сессия. Обновите страницу и повторите.';
$MESS['OVERPLAN_AG_LOG_DONE_GONE'] = 'Страницы или копии уже нет: сделать ничего нельзя.';
$MESS['OVERPLAN_AG_LOG_DONE_ERROR'] = 'Сайт не принял изменение. Откройте страницу в админке и проверьте обязательные поля.';

$MESS['OVERPLAN_AG_LOG_LOG_EMPTY'] = 'Записей нет.';
$MESS['OVERPLAN_AG_LOG_DRAFTS_EMPTY'] = 'Черновиков нет: агенты ничего не создавали или всё уже опубликовано.';
$MESS['OVERPLAN_AG_LOG_DRAFTS_NOTE'] = 'Черновик — страница, которую агент создал неактивной. На сайте её не видно. Откройте её, проверьте и опубликуйте — отсюда или обычным способом в админке.';
$MESS['OVERPLAN_AG_LOG_LOG_NOTE'] = 'В журнал попадает каждый вызов агента, в том числе чтение и отклонённые запросы. Перед каждым изменением шлюз снимает копию страницы: кнопка «Вернуть как было» возвращает её к этой копии. Журнал хранится #LOG# дн., копии — #BACKUP# дн.; сроки меняются в настройках.';

$MESS['OVERPLAN_AG_LOG_TAB_REDIRECTS'] = 'Переадресации: #COUNT#';
$MESS['OVERPLAN_AG_LOG_REDIRECTS_EMPTY'] = 'Переадресаций через шлюз нет.';
$MESS['OVERPLAN_AG_LOG_REDIRECTS_OFF'] = 'Переадресации шлюза выключены в настройках модуля: правила ниже сейчас не действуют.';
$MESS['OVERPLAN_AG_LOG_REDIRECTS_NOTE'] = 'Переадресации 301, которые стоят через шлюз. «С адреса раздела» шлюз ставит сам, когда агент меняет код или место раздела: правило действует на адрес раздела и всё внутри. «Точная» поставлена агентом и действует только на свой адрес. Каждое изменение есть в журнале с кнопкой «Вернуть как было».';
$MESS['OVERPLAN_AG_LOG_COL_FROM'] = 'Откуда';
$MESS['OVERPLAN_AG_LOG_COL_TO'] = 'Куда';
$MESS['OVERPLAN_AG_LOG_COL_KIND'] = 'Вид';
$MESS['OVERPLAN_AG_LOG_KIND_SECTION'] = 'с адреса раздела № #ID#';
$MESS['OVERPLAN_AG_LOG_KIND_EXACT'] = 'точная';
$MESS['OVERPLAN_AG_LOG_TAB_SEO'] = 'SEO по адресам: #COUNT#';
$MESS['OVERPLAN_AG_LOG_COL_URL'] = 'Адрес страницы';
$MESS['OVERPLAN_AG_LOG_SEO_EMPTY'] = 'Полей поиска по адресам никто не задавал.';
$MESS['OVERPLAN_AG_LOG_SEO_NOTE'] = 'Здесь поля поиска, которые агенты задали страницам по их адресу: главной, спискам, отдельным страницам. Пустая ячейка значит, что шлюз это поле не подменяет. Каждое изменение есть в журнале с кнопкой «Вернуть как было».';
$MESS['OVERPLAN_AG_TRIAL'] = 'Модуль работает в пробном режиме. Когда пробный период закончится, шлюз перестанет отвечать агентам, пока модуль не будет куплен на <a href="https://marketplace.1c-bitrix.ru/solutions/regiomedia.agentgate/" target="_blank">Маркетплейсе</a>. Ключи, журнал и копии при этом сохранятся.';
$MESS['OVERPLAN_AG_TRIAL_EXPIRED'] = 'Пробный период закончился: шлюз не отвечает агентам. Купите модуль на <a href="https://marketplace.1c-bitrix.ru/solutions/regiomedia.agentgate/" target="_blank">Маркетплейсе</a> — ключи, журнал и копии сохранены, всё заработает сразу.';

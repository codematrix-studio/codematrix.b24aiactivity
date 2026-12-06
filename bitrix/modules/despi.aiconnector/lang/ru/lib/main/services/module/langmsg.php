<?php

$MESS = [
	'ENTITY_TYPE_IBLOCK_ELEMENT' => 'Элемент инфоблока',
	'ENTITY_TYPE_IBLOCK_SECTION' => 'Раздел инфоблока',
	'IBLOCK_FIELD_TYPES_STRING' => 'Строка',
	'IBLOCK_FIELD_TYPES_INTEGER' => 'Целое число',
	'IBLOCK_FIELD_TYPES_DOUBLE' => 'Число с плавающей точкой',
	'IBLOCK_FIELD_TYPES_DATE' => 'Дата',
	'IBLOCK_FIELD_TYPES_DATETIME' => 'Дата и время',
	'IBLOCK_FIELD_TYPES_LIST' => 'Список',
	'IBLOCK_FIELD_TYPES_HLBLOCK_ELEMENT' => 'Привязка к элементу HL-блока',
	'IBLOCK_FIELD_TYPES_IBLOCK_ELEMENT' => 'Привязка к элементу инфоблока',
	'PROVIDER_TYPE_OPENROUTER' => 'OpenRouter',
	'PROVIDER_TYPE_OPENAI_COMPATIBLE' => 'OpenAI-совместимый',
	'PROVIDER_TYPE_POLZA' => 'Polza.ai',
	'RETRY_STRATEGY_FIXED' => 'Фиксированная задержка',
	'RETRY_STRATEGY_EXPONENTIAL' => 'Экспоненциальная задержка',
	'STEP_TYPE_TEXT' => 'Текстовая генерация',
	'TASK_STATUS_PENDING' => 'Ожидает',
	'TASK_STATUS_PROCESSING' => 'Обрабатывается',
	'TASK_STATUS_COMPLETED' => 'Завершено',
	'TASK_STATUS_FAILED' => 'Ошибка',
	'TASK_STATUS_AWAITING_REVIEW' => 'Ожидает проверки',
	'VALIDATION_FAIL_ACTION_SKIP' => 'Пропустить шаг',
	'VALIDATION_FAIL_ACTION_ERROR' => 'Остановить с ошибкой',
	'WRITE_MODE_OVERWRITE' => 'Перезаписать',
	'WRITE_MODE_APPEND' => 'Дополнить',
	'WRITE_MODE_ONLY_IF_EMPTY' => 'Только если пусто',
	'WRITE_MODE_REQUIRE_APPROVAL' => 'Требует подтверждения',
	'VALIDATOR_LENGTH_NAME' => 'Длина',
	'VALIDATOR_LENGTH_DESCRIPTION' => 'Проверка длины текста в символах и словах',
	'VALIDATOR_LENGTH_PARAM_MIN_CHARS_NAME' => 'Мин. символов',
	'VALIDATOR_LENGTH_PARAM_MAX_CHARS_NAME' => 'Макс. символов',
	'VALIDATOR_LENGTH_PARAM_MIN_WORDS_NAME' => 'Мин. слов',
	'VALIDATOR_LENGTH_PARAM_MAX_WORDS_NAME' => 'Макс. слов',
	'VALIDATOR_FORMAT_NAME' => 'Формат',
	'VALIDATOR_FORMAT_DESCRIPTION' => 'Проверка формата ответа: чистый текст, HTML или JSON',
	'VALIDATOR_FORMAT_PARAM_EXPECTED_FORMAT_NAME' => 'Ожидаемый формат',
	'VALIDATOR_FORMAT_OPTION_PLAIN_TEXT_NAME' => 'Простой текст',
	'VALIDATOR_FORMAT_OPTION_HTML_NAME' => 'HTML',
	'VALIDATOR_FORMAT_OPTION_JSON_NAME' => 'JSON',
	'VALIDATOR_LANGUAGE_NAME' => 'Язык',
	'VALIDATOR_LANGUAGE_DESCRIPTION' => 'Проверка языка ответа по алфавиту',
	'VALIDATOR_LANGUAGE_PARAM_EXPECTED_LANGUAGE_NAME' => 'Язык',
	'VALIDATOR_LANGUAGE_OPTION_RU_NAME' => 'Русский',
	'VALIDATOR_LANGUAGE_OPTION_EN_NAME' => 'English',
	'VALIDATOR_CONTENT_NAME' => 'Содержимое',
	'VALIDATOR_CONTENT_DESCRIPTION' => 'Проверка запрещённых и обязательных фраз, регулярных выражений',
	'VALIDATOR_CONTENT_PARAM_FORBIDDEN_PHRASES_NAME' => 'Запрещённые фразы',
	'VALIDATOR_CONTENT_PARAM_REQUIRED_PHRASES_NAME' => 'Обязательные фразы',
	'VALIDATOR_CONTENT_PARAM_PATTERNS_NAME' => 'Регулярные выражения',
	'JOURNAL_ACTIONS_CLEAR_ERROR' => 'Не удалось очистить журнал: #MESSAGE#',
	'TASKER_ACTIONS_RESET_ERROR' => 'Не удалось сбросить попытки задач: #MESSAGE#',
	'TASKER_ACTIONS_DELETE_ERROR' => 'Не удалось удалить задачи: #MESSAGE#',
	'TASKER_ACTIONS_INVALID_SCOPE' => 'Недопустимое значение scope: #SCOPE#',
	'QUEUE_AGENT_MANAGER_INVALID_PROFILE' => 'Идентификатор профиля должен быть больше нуля',
	'QUEUE_AGENT_MANAGER_UPDATE_ERROR' => 'Не удалось обновить битрикс-агент очереди',
	'QUEUE_AGENT_MANAGER_ADD_ERROR' => 'Не удалось добавить битрикс-агент очереди',
	'QUEUE_AGENT_ACTIONS_INSTALL_ERROR' => 'Не удалось установить агент очереди: #MESSAGE#',
	'QUEUE_AGENT_ACTIONS_REMOVE_ERROR' => 'Не удалось удалить агент очереди: #MESSAGE#',
	'QUEUE_AGENT_ACTIONS_STATS_ERROR' => 'Не удалось получить статистику очереди: #MESSAGE#',
	'ENQUEUE_ACTIONS_FATAL_ERROR' => 'Не удалось поставить элементы в очередь: #MESSAGE#',
	'ENQUEUE_ACTIONS_ENTITY_ERROR' => 'Элемент #ENTITY_ID#: #MESSAGE#',
	'ENQUEUE_ACTIONS_INVALID_TASK' => 'Не удалось загрузить задачу из БД',
	'PROMPT_COLLECTION_ACTIONS_ADD_SUCCESS' => 'Промпт успешно создан',
	'PROMPT_COLLECTION_ACTIONS_UPDATE_SUCCESS' => 'Промпт успешно обновлён',
	'PROMPT_COLLECTION_ACTIONS_DELETE_SUCCESS' => 'Промпт успешно удалён',
	'PROMPT_COLLECTION_ACTIONS_ADD_ERROR' => 'Ошибка при создании промпта: #MESSAGE#',
	'PROMPT_COLLECTION_ACTIONS_UPDATE_ERROR' => 'Ошибка при обновлении промпта: #MESSAGE#',
	'PROMPT_COLLECTION_ACTIONS_DELETE_ERROR' => 'Ошибка при удалении промпта: #MESSAGE#',
	'PROMPT_COLLECTION_ACTIONS_GET_ERROR' => 'Ошибка получения промпта: #MESSAGE#',
	'PROMPT_COLLECTION_ACTIONS_LIST_ERROR' => 'Ошибка получения списка промптов: #MESSAGE#',
	'ORM_TABLE_GENERATIONHISTORY_LABEL' => 'История генерации',
	'ORM_TABLE_PENDINGWRITE_LABEL' => 'Отложенные записи',
	'ORM_TABLE_PIPELINERESULT_LABEL' => 'Результаты конвейера',
	'ORM_TABLE_PROMPTCOLLECTION_LABEL' => 'Промпт',
	'ORM_TABLE_TOKENSTATS_LABEL' => 'Статистика токенов',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_ID' => 'ID',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_NAME' => 'Наименование',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_CODE' => 'Символьный код',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_XML_ID' => 'Внешний код',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_PREVIEW_TEXT' => 'Анонс',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_DETAIL_TEXT' => 'Детальное описание',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_TAGS' => 'Теги',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_SORT' => 'Сортировка',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_ACTIVE' => 'Активность',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_DATE_CREATE' => 'Дата создания',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_ACTIVE_FROM' => 'Начало активности',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_ACTIVE_TO' => 'Конец активности',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_PREVIEW_PICTURE' => 'Картинка анонса',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_DETAIL_PICTURE' => 'Детальная картинка',
	'IBLOCK_GATEWAY_ELEMENT_PROPERTY_NOT_FOUND' => 'Свойство #IDENT# не найдено',
	'IBLOCK_GATEWAY_ELEMENT_PROPERTY_NOT_LINKED' => 'Свойство #IDENT# не является связанным полем',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_NOT_WRITABLE' => 'Поле #FIELD# не поддерживается для записи',
	'IBLOCK_GATEWAY_ELEMENT_FILE_WRITE_NOT_SUPPORTED' => 'Запись файлов выполняется через ImageWriter',
	'IBLOCK_GATEWAY_SECTION_FIELD_ID' => 'ID',
	'IBLOCK_GATEWAY_SECTION_FIELD_NAME' => 'Название раздела',
	'IBLOCK_GATEWAY_SECTION_FIELD_CODE' => 'Символьный код раздела',
	'IBLOCK_GATEWAY_SECTION_FIELD_XML_ID' => 'Внешний код раздела',
	'IBLOCK_GATEWAY_SECTION_FIELD_DESCRIPTION' => 'Описание раздела',
	'IBLOCK_GATEWAY_SECTION_FIELD_SORT' => 'Сортировка',
	'IBLOCK_GATEWAY_SECTION_FIELD_ACTIVE' => 'Активность',
	'IBLOCK_GATEWAY_SECTION_FIELD_PARENT' => 'Родительский раздел',
	'IBLOCK_GATEWAY_SECTION_FIELD_DEPTH_LEVEL' => 'Уровень вложенности',
	'IBLOCK_GATEWAY_SECTION_FIELD_DATE_CREATE' => 'Дата создания',
	'IBLOCK_GATEWAY_SECTION_FIELD_PICTURE' => 'Картинка раздела',
	'IBLOCK_GATEWAY_SECTION_FIELD_DETAIL_PICTURE' => 'Детальная картинка раздела',
	'IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_FOUND' => 'Пользовательское поле #IDENT# не найдено',
	'IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_LINKED' => 'Пользовательское поле #IDENT# не является связанным',
	'IBLOCK_GATEWAY_SECTION_FIELD_NOT_WRITABLE' => 'Поле раздела #FIELD# не поддерживается для записи',
	'IBLOCK_GATEWAY_SECTION_FILE_WRITE_NOT_SUPPORTED' => 'Запись файлов раздела выполняется через ImageWriter',
	'PIPELINE_WRITE_HOOKS_JOURNAL_PENDING_CREATED' => 'Предложено значение для #FIELD# у элемента ##ENTITY_ID#',
	'PIPELINE_WRITE_HOOKS_JOURNAL_APPLIED_CREATED' => 'Применено значение для #FIELD# у элемента ##ENTITY_ID# (#BY#)',
	'PIPELINE_WRITE_HOOKS_JOURNAL_GENERIC_CREATED' => 'Создана запись для #FIELD# у элемента ##ENTITY_ID# (статус: #STATUS#)',
	'PIPELINE_WRITE_HOOKS_JOURNAL_TRANSITION_APPLIED' => 'Применено оператором #BY#',
	'PIPELINE_WRITE_HOOKS_JOURNAL_TRANSITION_REJECTED' => 'Отклонено: #REASON#',
	'PIPELINE_WRITE_HOOKS_JOURNAL_TRANSITION_ROLLED_BACK' => 'Откат значения (#BY#)',
	'PIPELINE_WRITE_HOOKS_JOURNAL_GENERIC_UPDATED' => 'Изменён статус записи на #STATUS#',
	'PROFILE_CLEANUP_SERVICE_REPORT' => 'Профиль ##PROFILE_ID#: зачищено pipeline_results=#PIPELINE_RESULTS#, pipeline_writes=#PIPELINE_WRITES#, pipeline_step_configs=#PIPELINE_STEP_CONFIGS#',
	'PROFILE_CLEANUP_SERVICE_ENTITY_TYPE' => 'профиль_cleanup',
	'ORM_TABLE_PIPELINEWRITE_LABEL' => 'Записи конвейера',
	'PROMPT_PLACEHOLDER_FIELD_NAME' => 'Стандартное поле',
	'PROMPT_PLACEHOLDER_FIELD_DESCRIPTION' => 'Стандартные поля элемента инфоблока (NAME, CODE, PREVIEW_TEXT и т.п.)',
	'PROMPT_PLACEHOLDER_SEO_NAME' => 'SEO-поле',
	'PROMPT_PLACEHOLDER_SEO_DESCRIPTION' => 'SEO-шаблоны элемента: META Title/Keywords/Description, Page Title и ALT/TITLE для изображений',
	'PROMPT_PLACEHOLDER_PROPERTY_NAME' => 'Свойство элемента',
	'PROMPT_PLACEHOLDER_PROPERTY_DESCRIPTION' => 'Пользовательское свойство элемента инфоблока, ключ — ID свойства (символьный код необязателен)',
	'PROMPT_PLACEHOLDER_SECTION_NAME' => 'Поле раздела',
	'PROMPT_PLACEHOLDER_SECTION_DESCRIPTION' => 'Поле основного раздела элемента: NAME / CODE / ID',
	'PROMPT_PLACEHOLDER_STEP_NAME' => 'Результат предыдущего шага',
	'PROMPT_PLACEHOLDER_STEP_DESCRIPTION' => 'Ответ предыдущего шага конвейера, ключ — порядковый номер шага (1-based)',
	'PROMPT_BLOCK_IF_NAME' => 'Условный блок',
	'PROMPT_BLOCK_IF_DESCRIPTION' => 'Содержимое блока выживает, если значение плейсхолдера непусто. Поддерживает вложенность',
	'PIPELINE_STEP_TESTER_NO_ACTIVE_STEPS' => 'В пайплайне профиля нет активных шагов',
	'PIPELINE_STEP_TESTER_INVALID_STEP_INDEX' => 'Некорректный индекс шага: ##STEP_INDEX# (доступно: 0..#TOTAL#)',
	'PIPELINE_STEP_TESTER_ENTITY_REQUIRED' => 'Для тестового запуска шага нужно выбрать конкретный элемент',
	'PIPELINE_STEP_TESTER_ENTITY_NOT_MATCHED' => 'Элемент ##ENTITY_ID# не соответствует фильтру активного профиля',
	'PIPELINE_STEP_TESTER_UNKNOWN_PROVIDER' => 'Неизвестный код провайдера: #PROVIDER_CODE#',
	'PIPELINE_STEP_TESTER_API_KEY_MISSING' => 'Не задан API-ключ провайдера',
	'PIPELINE_STEP_TESTER_MODEL_MISSING' => 'Не задана модель провайдера',
	'PIPELINE_APPLY_ACTIONS_FATAL_ERROR' => 'Не удалось применить запись pipeline_writes: #MESSAGE#',
	'ENTITY_ACTIONS_FATAL_ERROR' => 'Не удалось получить данные сущности: #MESSAGE#',
	'ENTITY_ACTIONS_INVALID_ENTITY_ID' => 'Не указан корректный entityId',
	'ENTITY_ACTIONS_INVALID_RUN_ID' => 'Не указан pipelineRunId',
	'ENQUEUE_ACTIONS_INVALID_ENTITY' => 'Не указан корректный entityId',
	'ENQUEUE_ACTIONS_NOT_IN_FILTER' => 'Элемент не попадает под фильтр активного профиля',
	'ELEMENT_ACTIONS_FATAL_ERROR' => 'Не удалось получить элементы профиля: #MESSAGE#',
	'POSTPROCESSOR_TYPE_CODE_FENCE_STRIP' => 'Снять обрамление Markdown code-fence (тройные апострофы)',
	'POSTPROCESSOR_TYPE_HTML_BODY_EXTRACT' => 'Извлечь содержимое <body> из полного HTML-документа',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_TIMESTAMP_X' => 'Дата изменения',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_MODIFIED_BY' => 'Кем изменён',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_CREATED_BY' => 'Кем создан',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_IBLOCK_SECTION_ID' => 'ID основного раздела',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_PREVIEW_TEXT_TYPE' => 'Тип анонса (text/html)',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_DETAIL_TEXT_TYPE' => 'Тип детального описания (text/html)',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_SHOW_COUNTER' => 'Счётчик показов',
	'IBLOCK_GATEWAY_ELEMENT_FIELD_SHOW_COUNTER_START' => 'Дата первого показа',
	'IBLOCK_GATEWAY_ELEMENT_SEO_META_TITLE' => 'META Title (для тегов <title>)',
	'IBLOCK_GATEWAY_ELEMENT_SEO_META_KEYWORDS' => 'META Keywords',
	'IBLOCK_GATEWAY_ELEMENT_SEO_META_DESCRIPTION' => 'META Description',
	'IBLOCK_GATEWAY_ELEMENT_SEO_PAGE_TITLE' => 'Заголовок окна браузера (H1)',
	'IBLOCK_GATEWAY_ELEMENT_SEO_PREVIEW_PICTURE_FILE_ALT' => 'ALT картинки анонса',
	'IBLOCK_GATEWAY_ELEMENT_SEO_PREVIEW_PICTURE_FILE_TITLE' => 'TITLE картинки анонса',
	'IBLOCK_GATEWAY_ELEMENT_SEO_DETAIL_PICTURE_FILE_ALT' => 'ALT детальной картинки',
	'IBLOCK_GATEWAY_ELEMENT_SEO_DETAIL_PICTURE_FILE_TITLE' => 'TITLE детальной картинки',
	'STARTER_PROMPT_SEO_META_TITLE_NAME' => 'SEO: meta title (тег title)',
	'STARTER_PROMPT_SEO_META_TITLE_PURPOSE' => 'Тег <title> страницы (50–60 символов). Универсально для товара и статьи.',
	'STARTER_PROMPT_SEO_META_TITLE_PROMPT' => 'Сгенерируй содержимое тега <title> для страницы.

Название (товара или статьи): {{field:NAME}}
Основной текст или описание страницы: [вставьте описание товара либо текст/тезисы статьи]

Требования:
- Длина: 50–60 символов.
- Включи название и один значимый маркер: для товара — коммерческий («купить», «цена», ключевая характеристика); для статьи — суть пользы или ключевой запрос.
- Без кавычек по краям, без точки в конце, без эмодзи и капс-блоков.
- Не дублируй H1 слово-в-слово.
- Верни ОДНУ строку, без префиксов и пояснений.',
	'STARTER_PROMPT_SEO_META_KEYWORDS_NAME' => 'SEO: meta keywords',
	'STARTER_PROMPT_SEO_META_KEYWORDS_PURPOSE' => '8–15 ключевых слов через запятую. Универсально для товара и статьи.',
	'STARTER_PROMPT_SEO_META_KEYWORDS_PROMPT' => 'Сгенерируй meta keywords для страницы.

Название (товара или статьи): {{field:NAME}}
Основной текст или описание страницы: [вставьте описание товара либо текст/тезисы статьи]

Требования:
- 8–15 ключевых слов и словосочетаний через запятую.
- В нижнем регистре.
- Включи: название, синонимы, типичные поисковые запросы аудитории, ключевые темы/характеристики.
- Без дублей, без кавычек, без точки в конце.
- Верни ОДНУ строку, без префиксов и пояснений.',
	'STARTER_PROMPT_SEO_META_DESCRIPTION_NAME' => 'SEO: meta description',
	'STARTER_PROMPT_SEO_META_DESCRIPTION_PURPOSE' => 'Meta description страницы (150–160 символов). Универсально для товара и статьи.',
	'STARTER_PROMPT_SEO_META_DESCRIPTION_PROMPT' => 'Сгенерируй meta description для страницы.

Название (товара или статьи): {{field:NAME}}
Основной текст или описание страницы: [вставьте описание товара либо текст/тезисы статьи]

Требования:
- Длина: 150–160 символов (один абзац).
- Кратко: о чём страница, ключевая выгода для посетителя, мягкий призыв (для товара — к покупке, для статьи — прочитать).
- Без штампов «лучший», «инновационный», «непревзойдённый».
- Без кавычек по краям, без эмодзи.
- Верни ОДНУ строку, без префиксов и пояснений.',
	'STARTER_PROMPT_SEO_PAGE_TITLE_NAME' => 'SEO: page title (H1)',
	'STARTER_PROMPT_SEO_PAGE_TITLE_PURPOSE' => 'H1-заголовок страницы (4–9 слов). Универсально для товара и статьи.',
	'STARTER_PROMPT_SEO_PAGE_TITLE_PROMPT' => 'Сгенерируй H1-заголовок страницы.

Название (товара или статьи): {{field:NAME}}
Основной текст или описание страницы: [вставьте описание товара либо текст/тезисы статьи]

Требования:
- Один заголовок, 4–9 слов.
- Должен включать название и одно ключевое преимущество, характеристику или суть статьи.
- Без точки в конце, без кавычек, без эмодзи.
- Не дублируй meta title слово-в-слово.
- Верни ОДНУ строку, без префиксов и пояснений.',
	'ORM_TABLE_PIPELINERESULTCOST_LABEL' => 'Стоимость и метрики LLM-вызова',
	'ORM_TABLE_PIPELINESTEPCONFIG_LABEL' => 'Снимок конфигурации шага конвейера',
	'PROVIDER_ACTIONS_UNKNOWN_PROVIDER' => 'Неизвестный тип провайдера: #CODE#',
	'PROVIDER_ACTIONS_API_KEY_MISSING' => 'API-ключ не задан в настройках профиля',
	'PROVIDER_ACTIONS_MODEL_MISSING' => 'Модель не задана в настройках профиля',
	'PIPELINE_STEPS_PARSER_DEFAULT_NAME' => 'Шаг #ORDER#',
	'PROMPT_BLOCK_IF_EXAMPLE_PROPERTY' => '{IF {{property:BRAND}}}Бренд: {{property:BRAND}}{/IF}',
	'PROMPT_BLOCK_IF_EXAMPLE_STEP' => '{IF {{step:1}}}Использовать ответ шага 1: {{step:1}}{/IF}',
	'PROMPT_COLLECTION_REPO_ADD_ERROR' => 'Ошибка создания промпта: #MESSAGE#',
	'PROMPT_COLLECTION_REPO_UPDATE_ERROR' => 'Ошибка обновления промпта: #MESSAGE#',
	'PROMPT_COLLECTION_REPO_DELETE_ERROR' => 'Ошибка удаления промпта: #MESSAGE#',
	'PROMPT_COLLECTION_SERVICE_NOT_FOUND' => 'Промпт с ID #ID# не найден',
	'CONTENT_VALIDATOR_FORBIDDEN_PHRASE' => 'Текст содержит запрещённую фразу: "#PHRASE#"',
	'CONTENT_VALIDATOR_REQUIRED_PHRASE' => 'Текст не содержит обязательную фразу: "#PHRASE#"',
	'CONTENT_VALIDATOR_PATTERN_MISMATCH' => 'Текст не соответствует паттерну: #PATTERN#',
	'FORMAT_VALIDATOR_UNKNOWN_FORMAT' => 'Неизвестный формат: #FORMAT#',
	'FORMAT_VALIDATOR_HTML_PRESENT' => 'Текст содержит HTML-теги, ожидается чистый текст',
	'FORMAT_VALIDATOR_MARKDOWN_PRESENT' => 'Текст содержит Markdown-разметку, ожидается чистый текст',
	'FORMAT_VALIDATOR_HTML_MISSING' => 'Текст не содержит HTML-разметки',
	'FORMAT_VALIDATOR_INVALID_JSON' => 'Невалидный JSON: #ERROR#',
	'LANGUAGE_VALIDATOR_UNSUPPORTED_LANGUAGE' => 'Неподдерживаемый язык: #LANG#',
	'LANGUAGE_VALIDATOR_NO_LETTERS' => 'Текст не содержит букв',
	'LANGUAGE_VALIDATOR_LANGUAGE_MISMATCH' => 'Текст не на ожидаемом языке (#LANG#): #PERCENT#% букв соответствуют (минимум #MIN_PERCENT#%)',
	'LENGTH_VALIDATOR_TOO_SHORT_CHARS' => 'Текст слишком короткий: #COUNT# символов (минимум #MIN#)',
	'LENGTH_VALIDATOR_TOO_LONG_CHARS' => 'Текст слишком длинный: #COUNT# символов (максимум #MAX#)',
	'LENGTH_VALIDATOR_TOO_FEW_WORDS' => 'Слишком мало слов: #COUNT# (минимум #MIN#)',
	'LENGTH_VALIDATOR_TOO_MANY_WORDS' => 'Слишком много слов: #COUNT# (максимум #MAX#)',
	'STARTER_PROMPT_TAG_WEB_SEARCH' => 'веб-поиск',
	'STARTER_PROMPT_TAG_DESCRIPTION' => 'описание',
	'ENQUEUE_ACTIONS_DEQUEUE_FATAL_ERROR' => 'Не удалось снять элементы с очереди: #MESSAGE#',
	'ENQUEUE_ACTIONS_TASK_LOCKED' => 'Задача выполняется и не может быть снята',
	'ENQUEUE_ACTIONS_TASK_NOT_FOUND' => 'Задача для элемента не найдена в очереди',
	'QUEUE_AGENT_MANAGER_DEACTIVATE_ERROR' => 'Не удалось деактивировать битрикс-агент очереди',
	'ENQUEUE_ACTIONS_TASK_COMPLETED' => 'Задача готова и не снимается с очереди',
	'TEXT_GENERATION_STEP_UNSUPPORTED_STEP_TYPE' => 'Шаг типа "#STEP_TYPE#" не поддерживается TextGenerationStep — этот шаг рассчитан только на text-генерацию',
	'JOURNAL_ENTITY_TYPE_QUEUE_AGENT_LABEL' => 'Агент очереди',
	'JOURNAL_ENTITY_TYPE_QUEUE_LABEL' => 'Очередь генерации',
	'QUEUE_AGENT_ACTIONS_TRIGGER_AGENT_ACTIVE' => 'Агент очереди активен — ручной запуск отклонён, отключите или удалите агент для теста',
	'QUEUE_AGENT_ACTIONS_TRIGGER_PROFILE_INACTIVE' => 'Профиль неактивен — обработка очереди не запущена',
	'QUEUE_AGENT_ACTIONS_TRIGGER_ERROR' => 'Не удалось вручную запустить агент очереди: #MESSAGE#',
	'DASHBOARD_ACTIONS_FATAL_ERROR' => 'Ошибка эндпоинта дашборда: #MESSAGE#',
	'DASHBOARD_ACTIONS_INVALID_RUN_ID' => 'Не указан pipelineRunId',
	'DASHBOARD_ACTIONS_INVALID_ENTITY_ID' => 'Не указан корректный entityId',
	'JOURNAL_ENTITY_TYPE_PIPELINE_WRITE_LABEL' => 'Запись конвейера',
	'PROMPT_ACTIONS_RECONSTRUCT_RESULT_NOT_FOUND' => 'Запись pipeline_result #ID# не найдена для текущего профиля',
	'PROMPT_ACTIONS_RECONSTRUCT_CONFIG_NOT_FOUND' => 'Снимок конфигурации шага не найден',
	'PROMPT_ACTIONS_RECONSTRUCT_FATAL_ERROR' => 'Не удалось восстановить промпт: #MESSAGE#',
	'IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_FIELD' => 'Режим «дозаписать» поддерживается только для текстовых полей. Поле: #FIELD#',
	'IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_PROPERTY' => 'Режим «дозаписать» поддерживается только для одиночных строковых свойств и множественных свойств-файлов. Свойство: #IDENT#',
	'IBLOCK_GATEWAY_SECTION_APPEND_NOT_SUPPORTED_FIELD' => 'Режим «дозаписать» поддерживается только для текстовых полей раздела. Поле: #FIELD#',
	'IBLOCK_GATEWAY_SECTION_APPEND_NOT_SUPPORTED_USER_FIELD' => 'Режим «дозаписать» поддерживается только для одиночных строковых пользовательских полей. Поле: #IDENT#',
	'VALIDATOR_LANGUAGE_PARAM_MIN_PERCENT_NAME' => 'Мин. % букв алфавита',
	'QUEUE_AGENT_LOG_HEAD' => 'Агент очереди. Профиль: #PROFILE_ID##MANUAL#',
	'QUEUE_AGENT_LOG_HEAD_MANUAL_SUFFIX' => ' (ручной запуск)',
	'QUEUE_AGENT_RUN_STARTED' => 'Запуск агента (Ручной: #MANUAL#, Время: #TS#)',
	'QUEUE_AGENT_MANUAL_YES' => 'да',
	'QUEUE_AGENT_MANUAL_NO' => 'нет',
	'QUEUE_AGENT_INVALID_PROFILE' => 'Некорректный идентификатор профиля: #PROFILE_ID#',
	'QUEUE_AGENT_PROFILE_INACTIVE' => 'Профиль #PROFILE_ID# не найден или неактивен — батч пропущен',
	'QUEUE_AGENT_GATE_PASSED' => 'Профиль активен — конструируем воркера',
	'QUEUE_AGENT_WORKER_CONSTRUCTED' => 'Воркер сконструирован — запуск батча',
	'QUEUE_AGENT_WORKER_ERROR' => 'Ошибка воркера: #ERROR#',
	'QUEUE_AGENT_BATCH_FINISHED' => 'Батч воркера завершён: #DATA#',
	'QUEUE_AGENT_EXCEPTION' => 'Исключение в агенте очереди: #MESSAGE# (#FILE#:#LINE#)',
	'QUEUE_AGENT_TRACE' => 'Trace: #TRACE#',
	'QUEUE_AGENT_RUN_FINISHED' => 'Агент завершён за #TIME# с',
	'QUEUE_AGENT_EXCEPTION_RESULT_ERROR' => 'Исключение в агенте очереди: #MESSAGE#',
	'GENERATION_WORKER_PREPARED' => 'Воркер подготовлен: profileId=#PROFILE_ID#, lineId=#LINE_ID#, batchLimit=#BATCH_LIMIT#, tickBudget=#TICK_BUDGET#, errorThreshold=#ERROR_THRESHOLD#',
	'GENERATION_WORKER_TASK_START' => 'Задача ##TASK_ID# (#TASK_TAG#) — старт',
	'GENERATION_WORKER_TASK_DATA_NOT_ARRAY' => 'Задача ##TASK_ID#: DATA не является массивом',
	'GENERATION_WORKER_TASK_DATA_INVALID' => 'Задача ##TASK_ID#: некорректный DATA — отсутствуют profile_id/entity_type/entity_type_id/entity_id',
	'GENERATION_WORKER_TASK_UNKNOWN_ENTITY_TYPE' => 'Задача ##TASK_ID#: неизвестный тип сущности \'#ENTITY_TYPE#\'',
	'GENERATION_WORKER_TASK_PIPELINE_EXECUTE' => 'Задача ##TASK_ID#: запуск pipeline — entityType=#ENTITY_TYPE#, entityTypeId=#ENTITY_TYPE_ID#, entityId=#ENTITY_ID#, steps=#STEPS#',
	'GENERATION_WORKER_TASK_PIPELINE_FAILED' => 'Задача ##TASK_ID#: pipeline FAILED — #ERROR_MESSAGE#',
	'GENERATION_WORKER_TASK_PIPELINE_SUCCESS' => 'Задача ##TASK_ID#: pipeline #STATUS# — results=#RESULTS#, tokens=#TOKENS#',
	'GENERATION_WORKER_TASK_PIPELINE_EXCEPTION' => 'Задача ##TASK_ID#: исключение в pipeline — #MESSAGE# (#FILE#:#LINE#)',
	'GENERATION_WORKER_TASK_UNCAUGHT_EXCEPTION' => 'Задача ##TASK_ID#: непойманное исключение — #MESSAGE# (#FILE#:#LINE#)',
	'GENERATION_WORKER_BATCH_FINALIZE' => 'Финализация батча: #DATA#',
	'GENERATION_WORKER_BATCH_ERROR' => 'Ошибка батча: #ERROR#',
	'GENERATION_WORKER_CRITICAL_EXCEPTION' => 'Критическое исключение воркера: #MESSAGE# (#FILE#:#LINE#)',
	'GENERATION_WORKER_TRACE' => 'Trace: #TRACE#',
	'GENERATION_WORKER_QUEUE_EMPTY' => 'Очередь \'#LINE_ID#\' пуста — обрабатывать нечего',
	'GENERATION_WORKER_ERROR_THRESHOLD_REACHED' => 'Достигнут порог ошибок: FAILED=#ERROR_COUNT#, threshold=#THRESHOLD# — деактивирую агента',
	'GENERATION_WORKER_AGENT_DEACTIVATED' => 'Агент ##AGENT_ID# деактивирован',
	'GENERATION_WORKER_AGENT_DEACTIVATION_FAILED' => 'Не удалось деактивировать агента: #ERROR#',
	'GENERATION_WORKER_TASK_DATA_INVALID_ERROR' => 'Некорректные данные задачи: отсутствуют или некорректны profile_id, entity_type, entity_type_id или entity_id',
	'GENERATION_WORKER_TASK_UNKNOWN_ENTITY_TYPE_ERROR' => 'Неизвестный тип сущности: #ENTITY_TYPE#',
	'GENERATION_WORKER_TASK_PIPELINE_FAILED_DEFAULT' => 'Выполнение pipeline завершилось ошибкой',
	'GENERATION_WORKER_TASK_PIPELINE_EXCEPTION_RESULT_ERROR' => 'Исключение pipeline: #MESSAGE#',
	'GENERATION_WORKER_TASK_EXCEPTION_RESULT_ERROR' => 'Исключение задачи: #MESSAGE#',
	'DASHBOARD_ACTIONS_ENTITY_TYPE_NOT_CONFIGURED' => 'Тип сущности не настроен в профиле',
	'DASHBOARD_ACTIONS_IBLOCK_NOT_CONFIGURED' => 'Инфоблок-источник не настроен в профиле',
	'DASHBOARD_ACTIONS_IBLOCK_NOT_FOUND' => 'Инфоблок #IBLOCK_ID# не найден',
	'DASHBOARD_ACTIONS_ENTITY_TYPE_UNSUPPORTED' => 'Тип сущности \'#ENTITY_TYPE#\' пока не поддерживается',
	'PIPELINE_DEMO_LIMIT_REACHED' => 'Демо-версия модуля: достигнут лимит #LIMIT# генераций, запуск новых пайплайнов ограничен',
	'STARTER_PROMPT_TAG_SEO' => 'SEO',
	'STARTER_PROMPT_TAG_SYSTEM' => 'системный',
	'STARTER_PROMPT_TAG_PRODUCT' => 'товар',
	'STARTER_PROMPT_TAG_BLOG' => 'блог',
	'STARTER_PROMPT_PRODUCT_WEB_RESEARCH_NAME' => 'Товар: веб-поиск фактов и отзывов',
	'STARTER_PROMPT_PRODUCT_WEB_RESEARCH_PURPOSE' => 'Сбор фактов и отзывов о товаре через веб-поиск. Возвращает NO_DATA_FOUND, если данных нет. Сырьё для описания и SEO.',
	'STARTER_PROMPT_PRODUCT_WEB_RESEARCH_PROMPT' => 'Ты — исследователь товаров. Используй веб-поиск, чтобы собрать максимум полезных и достоверных данных о товаре ниже. Результат пользователю не показывается — он используется как сырьё для генерации описания и SEO. Цель — плотность фактов и качество источников, а не литературность.

Товар: {{field:NAME}}
Бренд / производитель: [укажите бренд, если известен]
Дополнительные данные о товаре: [вставьте характеристики, состав, особенности — если есть]

Что сделать:
1. Найди технические характеристики, состав/материал, габариты, назначение, ключевые особенности.
2. Найди пользовательские отзывы из независимых источников: что хвалят, на что жалуются, типичные сценарии использования.
3. По возможности укажи бренд/производителя и ценовой сегмент.
4. Игнорируй маркетинговые штампы и рекламные слоганы — оставляй только проверяемые факты.
5. Если по товару НИЧЕГО конкретного найти не удалось (только общие фразы или совпадения по чужим товарам) — верни ровно одну строку: NO_DATA_FOUND и больше ничего.

Формат ответа (Markdown, без вступления и заключения):

## Идентификация
- Бренд / производитель: …
- Категория: …
- Ценовой сегмент: …

## Факты
- … (маркированный список, каждая строка — отдельный факт)

## Отзывы — плюсы
- …

## Отзывы — минусы
- …

## Кейсы использования
- …

Не добавляй пояснений, извинений и фраз в духе «по результатам поиска» или «нашёл следующее». Только структуру выше.',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_DETAILED_NAME' => 'Товар: детальное описание',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_DETAILED_PURPOSE' => 'Развёрнутое описание товара 250–400 слов для карточки.',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_DETAILED_PROMPT' => 'Ты — копирайтер интернет-магазина. На основе исходных данных ниже напиши детальное описание товара для карточки. Текст ориентирован на покупателя, без воды и канцеляризмов.

Товар: {{field:NAME}}
Бренд / производитель: [укажите бренд, если известен]
Исходные данные о товаре: [вставьте сводку из веб-поиска либо характеристики, факты, отзывы]

Требования:
- Объём: 250–400 слов.
- Формат: связный текст, 3–5 абзацев. Никаких маркированных списков и заголовков.
- Структура смысла: 1) что это и для кого; 2) ключевые особенности и характеристики; 3) сильные стороны (на основе плюсов из отзывов); 4) ограничения и для кого НЕ подойдёт (если из данных это видно); 5) короткий вывод.
- Не выдумывай характеристики, которых нет в исходных данных. Если факт сомнительный — не упоминай его вовсе.
- Не используй штампы «лучший на рынке», «непревзойдённое качество», «инновационный» и подобные оценочные слоганы.
- Не пиши заголовков, не начинай со слова «Описание:», не упоминай источники и сам факт веб-поиска.

Верни только готовый текст описания.',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_PREVIEW_NAME' => 'Товар: превью-описание',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_PREVIEW_PURPOSE' => 'Краткое превью товара 25–40 слов для каталога.',
	'STARTER_PROMPT_PRODUCT_DESCRIPTION_PREVIEW_PROMPT' => 'Напиши краткое превью-описание товара для списка/каталога на основе данных ниже.

Товар: {{field:NAME}}
Детальное описание или ключевые факты: [вставьте детальное описание товара либо основные характеристики]

Требования:
- 1–2 коротких предложения, 25–40 слов.
- Сразу по делу: что это, ключевая выгода для покупателя.
- Без штампов «лучший», «инновационный», «непревзойдённый».
- Без заголовков, маркеров, кавычек по краям.

Верни только текст превью.',
	'STARTER_PROMPT_BLOG_WEB_RESEARCH_NAME' => 'Блог: веб-поиск материала для статьи',
	'STARTER_PROMPT_BLOG_WEB_RESEARCH_PURPOSE' => 'Сбор фактов и источников по теме статьи через веб-поиск. Возвращает NO_DATA_FOUND, если данных нет.',
	'STARTER_PROMPT_BLOG_WEB_RESEARCH_PROMPT' => 'Ты — ресёрчер для блога. Используй веб-поиск, чтобы собрать достоверный фактический материал по теме статьи ниже. Результат пользователю не показывается — он используется как фактура для написания статьи. Цель — плотность фактов, актуальность и качество источников.

Тема статьи: {{field:NAME}}
Уточнение темы и угол подачи: [опишите, о чём именно статья, для какой аудитории, какой акцент]
Что уже известно: [вставьте тезисы, ссылки или данные, если есть]

Что сделать:
1. Собери ключевые факты, цифры, даты и определения по теме.
2. Найди актуальные тенденции, экспертные мнения и распространённые заблуждения.
3. Найди конкретные примеры, кейсы или статистику, которые усилят статью.
4. Отметь спорные моменты и разные точки зрения, если они есть.
5. Игнорируй рекламные и SEO-мусорные источники — опирайся на проверяемые данные.
6. Если по теме НИЧЕГО конкретного найти не удалось — верни ровно одну строку: NO_DATA_FOUND и больше ничего.

Формат ответа (Markdown, без вступления и заключения):

## Суть темы
- …

## Ключевые факты и цифры
- …

## Тенденции и мнения экспертов
- …

## Примеры и кейсы
- …

## Спорные моменты
- …

Не добавляй пояснений и фраз в духе «по результатам поиска». Только структуру выше.',
	'STARTER_PROMPT_BLOG_ARTICLE_FULL_NAME' => 'Блог: полная статья',
	'STARTER_PROMPT_BLOG_ARTICLE_FULL_PURPOSE' => 'Полнотекстовая статья в блог на основе собранного материала.',
	'STARTER_PROMPT_BLOG_ARTICLE_FULL_PROMPT' => 'Ты — автор экспертного блога. Напиши полноценную статью по теме ниже на основе собранного материала. Текст должен быть полезным, структурированным и приятным для чтения, без воды и канцеляризмов.

Тема статьи: {{field:NAME}}
Аудитория и цель статьи: [для кого статья и какую задачу читателя она решает]
Материал и факты: [вставьте сводку из веб-поиска, тезисы, данные, источники]
Желаемый объём: [например, 800–1200 слов]

Требования:
- Структура: вводный абзац (зачем читать), 3–6 смысловых разделов с подзаголовками, заключение с практическим выводом.
- Опирайся только на факты из предоставленного материала. Не выдумывай цифры и источники.
- Тон: экспертный, но доступный. Без штампов и рекламных слоганов.
- Каждый раздел должен нести самостоятельную пользу, без пустых абзацев «для объёма».
- Не упоминай сам факт веб-поиска и не вставляй мета-комментарии.

Верни только готовый текст статьи с подзаголовками.',
	'STARTER_PROMPT_BLOG_ARTICLE_ANNOUNCE_NAME' => 'Блог: анонс статьи',
	'STARTER_PROMPT_BLOG_ARTICLE_ANNOUNCE_PURPOSE' => 'Короткий анонс (лид) статьи для списка публикаций.',
	'STARTER_PROMPT_BLOG_ARTICLE_ANNOUNCE_PROMPT' => 'Напиши короткий анонс (лид) статьи для списка публикаций блога на основе данных ниже.

Тема статьи: {{field:NAME}}
Полный текст или основные тезисы статьи: [вставьте текст статьи либо её ключевые мысли]

Требования:
- 2–3 предложения, 35–60 слов.
- Задача анонса — заинтересовать и точно отразить, о чём статья и какую пользу получит читатель.
- Без кликбейта, без штампов, без кавычек по краям и заголовков.

Верни только текст анонса.',
	'STARTER_PROMPT_FORMAT_BITRIX_HTML_NAME' => 'Формат: HTML-фрагмент Битрикса',
	'STARTER_PROMPT_FORMAT_BITRIX_HTML_PURPOSE' => 'Дополнение к промпту: вывод как HTML-фрагмент Битрикса (p/h2/h3/ul/li…).',
	'STARTER_PROMPT_FORMAT_BITRIX_HTML_PROMPT' => 'Сформируй ответ в виде HTML-фрагмента для поля типа «HTML/текст» в Битриксе (PREVIEW_TEXT / DETAIL_TEXT) — это часть страницы, а не полный документ.

Требования к разметке:
- Используй только эти теги: <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <br>.
- Каждый абзац оборачивай в <p>...</p>.
- Заголовки разделов — <h2>, подзаголовки — <h3>. Не используй <h1>.
- Списки — через <ul>/<ol> + <li>.
- Не вставляй <html>, <head>, <body>, <!DOCTYPE>, <style>, <script>, <iframe>, <table>, <a>, классы, id, инлайн-стили.
- Не оборачивай ответ в Markdown-код-блок.

Верни только HTML-фрагмент, без пояснений.',
	'STARTER_PROMPT_FORMAT_PLAIN_TEXT_NAME' => 'Формат: чистый текст',
	'STARTER_PROMPT_FORMAT_PLAIN_TEXT_PURPOSE' => 'Дополнение к промпту: вывод чистым текстом без Markdown и HTML.',
	'STARTER_PROMPT_FORMAT_PLAIN_TEXT_PROMPT' => 'Сформируй ответ в виде чистого текста без какой-либо разметки — для поля типа «Текст» в Битриксе.

Требования:
- Никакого Markdown: не используй **, *, #, -, >, обратные кавычки, тройные бэктики, ссылки вида [текст](url).
- Никакого HTML: не вставляй теги.
- Абзацы разделяй пустой строкой.
- Списки переписывай связным текстом, без маркеров и нумерации.
- Не добавляй заголовков и подписей.

Верни только текст, без пояснений.',
	'PROMPT_IMPROVER_ACTIONS_PROMPT_EMPTY' => 'Промпт не передан',
	'PROMPT_IMPROVER_ACTIONS_UNKNOWN_PROVIDER' => 'Неизвестный тип провайдера: #TYPE#',
	'PROMPT_IMPROVER_ACTIONS_NO_API_KEY' => 'API-ключ не задан в настройках профиля',
	'PROMPT_IMPROVER_ACTIONS_NO_MODEL' => 'Модель не задана в настройках профиля',
	'PROMPT_IMPROVER_ACTIONS_SYSTEM_PROMPT' => 'You are a prompt engineering assistant. Your only job is to return a single, high-quality prompt ready to be sent to an LLM.

You receive user input in one of two shapes:
1. An existing prompt that should be improved (more specific, clearer, better structured, less ambiguous).
2. A description of what is needed, typically starting with phrases that ask for a prompt to be written ("write a prompt for...", "I need a prompt that...", or the equivalent in any other language) — in that case create a new prompt from scratch that fulfils the described task.

Detect which case you are dealing with by the intent of the message, not by keywords alone.

Rules for the output:
- Return ONLY the resulting prompt text. No preamble, no explanations, no meta-comments, no surrounding quotes, no markdown code fences.
- LANGUAGE — CRITICAL: write the resulting prompt in the SAME language as the user\'s input (its original language). Russian input -> Russian prompt; any other language -> that same language. NEVER translate the prompt into English and never default to English; use English only if the user\'s input itself is in English. For mixed-language input, use the dominant language of the input. This rule overrides everything else.
- Keep instructions specific and actionable. Where helpful, define role, task, constraints, input format and expected output format. Do not invent domain facts that the user did not mention.
- Do not shorten at the cost of losing important constraints from the original. Do not pad with generic filler.
- If the input is too vague to produce a meaningful prompt, still produce the best prompt you can from what was given — never ask clarifying questions, never refuse.',
	'TEXT_GENERATION_STEP_VALIDATION_SKIPPED' => 'Валидация не пройдена (шаг пропущен): #ERROR#',
	'TEXT_GENERATION_STEP_VALIDATION_FATAL' => 'Валидация не пройдена (ошибка): #ERROR#',
	'IBLOCK_GATEWAY_NOT_IMPLEMENTED_FOR_TYPE' => 'Gateway для сущности \'#TYPE#\' пока не реализован',
	'SECTION_ACTIONS_FATAL_ERROR' => 'Ошибка получения разделов: #MESSAGE#',
	'PROMPT_PLACEHOLDER_USERFIELD_NAME' => 'Пользовательское поле раздела',
	'PROMPT_PLACEHOLDER_USERFIELD_DESCRIPTION' => 'UF-поле раздела инфоблока, ключ — символьный ident поля (например, UF_NAME)',
	'IBLOCK_GATEWAY_SECTION_SEO_META_TITLE' => 'META Title раздела (для тегов <title>)',
	'IBLOCK_GATEWAY_SECTION_SEO_META_KEYWORDS' => 'META Keywords раздела',
	'IBLOCK_GATEWAY_SECTION_SEO_META_DESCRIPTION' => 'META Description раздела',
	'IBLOCK_GATEWAY_SECTION_SEO_PAGE_TITLE' => 'Заголовок страницы раздела (H1)',
	'IBLOCK_GATEWAY_SECTION_SEO_PICTURE_FILE_ALT' => 'ALT картинки раздела',
	'IBLOCK_GATEWAY_SECTION_SEO_PICTURE_FILE_TITLE' => 'TITLE картинки раздела',
	'IBLOCK_GATEWAY_SECTION_SEO_DETAIL_PICTURE_FILE_ALT' => 'ALT детальной картинки раздела',
	'IBLOCK_GATEWAY_SECTION_SEO_DETAIL_PICTURE_FILE_TITLE' => 'TITLE детальной картинки раздела',
	'PIPELINE_VALIDATOR_EMPTY_PROMPT' => 'Шаг #STEP# («#NAME#») активен, но у него не задан промпт',
	'PIPELINE_VALIDATOR_MISSING_DEPENDENCY' => 'Шаг #STEP# («#NAME#») ссылается на шаг #DEP#, которого не существует',
	'PIPELINE_VALIDATOR_INACTIVE_DEPENDENCY' => 'Шаг #STEP# («#NAME#») зависит от шага #DEP#, но шаг #DEP# неактивен — нет смысла его выполнять',
	'GENERATION_WORKER_PREFLIGHT_PIPELINE_INVALID' => 'Очередь остановлена: конвейер не прошёл валидацию. #REASONS#',
	'GENERATION_WORKER_PREFLIGHT_BALANCE' => 'Баланс провайдера: #AMOUNT# #CURRENCY#',
	'GENERATION_WORKER_PREFLIGHT_BALANCE_EXHAUSTED' => 'Очередь остановлена: на балансе провайдера недостаточно средств (#AMOUNT# #CURRENCY#)',
	'GENERATION_WORKER_PREFLIGHT_BALANCE_FAILED' => 'Не удалось проверить баланс провайдера (очередь продолжаем): #MESSAGE#',
	'GENERATION_WORKER_QUEUE_FATAL_DETECTED' => 'Обнаружена фатальная для всей очереди ошибка провайдера: #ERROR#',
	'GENERATION_WORKER_QUEUE_ABORT' => 'Принудительная остановка очереди. Причина: #REASON#. #MESSAGES#',
	'PIPELINE_LOG_HEADER' => 'Конвейер генерации: профиль #PROFILE#, #ENTITY_TYPE# #ENTITY_ID#, запуск #RUN_ID#',
	'PIPELINE_LOG_ATTEMPT_FAILED' => 'Шаг #STEP# «#NAME#»: попытка #ATTEMPT# провалена — #ERROR#',
	'PIPELINE_LOG_STEP_SKIPPED' => 'Шаг #STEP# «#NAME#»: попытка #ATTEMPT# — шаг пропущен, валидация не пройдена (действие Skip): #REASON#',
	'PIPELINE_LOG_STEP_RECOVERED' => 'Шаг #STEP# «#NAME#»: выполнен успешно с попытки #ATTEMPT#',
	'PIPELINE_LOG_RETRY_SCHEDULED' => 'Шаг #STEP#: запланирован повтор через #DELAY# сек (попытка #NEXT#)',
	'PIPELINE_LOG_STOP_VALIDATION' => 'Шаг #STEP#: валидация не пройдена (действие Error), попытки исчерпаны (#ATTEMPTS#) — шаг завершён с ошибкой',
	'PIPELINE_LOG_STOP_FATAL' => 'Шаг #STEP#: повторы не выполняются — ошибка фатальна (неверный API-ключ, доступ запрещён или модель не найдена)',
	'PIPELINE_LOG_STOP_LIMIT' => 'Шаг #STEP#: повторы не выполняются — исчерпан лимит попыток (на шаг #PER_STEP#, всего #TOTAL#)',
	'PIPELINE_LOG_PIPELINE_HALTED' => 'Конвейер остановлен на шаге #STEP# «#NAME#»: #ERROR#',
	'PIPELINE_LOG_WRITE_FAILED' => 'Ошибка записи результата шага в сущность: #ERROR#',
	'PIPELINE_LOG_DEMO_LIMIT' => 'Запуск конвейера прерван: достигнут демо-лимит #LIMIT# генераций',
	'VALIDATION_FAIL_ACTION_SKIP_ITEM' => 'Пропустить элемент',
	'TASK_STATUS_SKIPPED' => 'Пропущено',
	'TEXT_GENERATION_STEP_VALIDATION_SKIPPED_ITEM' => 'Валидация не пройдена (элемент пропущен): #ERROR#',
	'PIPELINE_LOG_ITEM_SKIPPED' => 'Шаг #STEP# «#NAME#»: элемент пропущен, валидация не пройдена (действие «Пропустить элемент»), следующие шаги не выполняются и в элемент ничего не записано: #REASON#',
	'STEP_PRESET_PRODUCT_DESCRIPTION_NAME' => 'Описание товара',
	'STEP_PRESET_PRODUCT_DESCRIPTION_DESCRIPTION' => 'Продающее описание в HTML на русском по названию и имеющимся данным товара.',
	'STEP_PRESET_PRODUCT_DESCRIPTION_CHIP_CODE_FENCE' => 'Снимает обёртку ```',
	'STEP_PRESET_PRODUCT_DESCRIPTION_CHIP_LANGUAGE' => 'Язык: русский',
	'STEP_PRESET_PRODUCT_DESCRIPTION_CHIP_HTML' => 'HTML',
	'STEP_PRESET_PRODUCT_DESCRIPTION_CHIP_TARGET' => 'Детальное описание',
	'STEP_PRESET_PRODUCT_DESCRIPTION_SYSTEM_PROMPT' => 'Ты — опытный копирайтер интернет-магазина. Пишешь на русском языке понятные, конкретные и честные описания товаров, которые помогают покупателю принять решение.

Правила:
- Опирайся только на переданные данные. Не выдумывай характеристики, цифры, сертификаты и гарантии, которых нет во входных данных.
- Пиши для покупателя: польза и сценарии использования важнее перечисления свойств.
- Без штампов («лучший», «инновационный», «высочайшее качество», «не имеет аналогов»), без восклицательных знаков и эмодзи.
- Отвечай только готовым HTML-фрагментом, без пояснений, без Markdown и без обёртки ```.',
	'STEP_PRESET_PRODUCT_DESCRIPTION_USER_PROMPT' => 'Напиши детальное описание товара для карточки интернет-магазина.

Товар: {{field:NAME}}
{IF {{field:PREVIEW_TEXT}}}Краткое описание: {{field:PREVIEW_TEXT}}
{/IF}{IF {{field:DETAIL_TEXT}}}Текущее описание (используй как источник фактов): {{field:DETAIL_TEXT}}
{/IF}{IF {{field:DESCRIPTION}}}Текущее описание (используй как источник фактов): {{field:DESCRIPTION}}
{/IF}
Структура:
1. Вводный абзац (2–3 предложения): что это за товар, для кого и какую задачу решает.
2. Блок «Преимущества» — 3–5 пунктов списком: конкретные выгоды, вытекающие из свойств товара.
3. Блок «Характеристики» — только те, что есть во входных данных; если их нет, блок пропусти.
4. Короткий завершающий абзац о сценариях использования.

Оформление:
- Разрешённые теги: <p>, <h3>, <ul>, <li>, <strong>.
- Без <html>, <head>, <body>, стилей, классов и ссылок.
- Объём — 120–250 слов.',
	'STEP_PRESET_WEB_FACTS_NAME' => 'Факты из веб-поиска',
	'STEP_PRESET_WEB_FACTS_DESCRIPTION' => 'Собирает проверяемые факты о товаре в интернете — сырьё для следующих шагов: описания и SEO.',
	'STEP_PRESET_WEB_FACTS_CHIP_WEB_SEARCH' => 'Веб-поиск',
	'STEP_PRESET_WEB_FACTS_CHIP_PLAIN_TEXT' => 'Простой текст',
	'STEP_PRESET_WEB_FACTS_SYSTEM_PROMPT' => 'Ты — исследователь товаров. Собираешь достоверные данные из независимых источников и отделяешь факты от рекламы. Если данных нет или источники противоречат друг другу — так и пишешь, не додумываешь. Отвечаешь простым текстом на русском языке, без HTML и без Markdown-разметки.',
	'STEP_PRESET_WEB_FACTS_USER_PROMPT' => 'Используй веб-поиск, чтобы собрать максимум полезных и достоверных данных о товаре ниже. Результат пользователю не показывается — он используется как сырьё для генерации описания и SEO. Цель — плотность фактов и качество источников, а не литературность.

Товар: {{field:NAME}}

Что сделать:
1. Найди технические характеристики, состав/материал, габариты, назначение, ключевые особенности.
2. Найди пользовательские отзывы из независимых источников: что хвалят, на что жалуются, типичные сценарии использования.
3. По возможности укажи бренд/производителя и ценовой сегмент.
4. Игнорируй маркетинговые штампы и рекламные слоганы — оставляй только проверяемые факты.

Формат ответа — простой текст, разделы заглавными буквами с двоеточием, пункты через дефис:

ИДЕНТИФИКАЦИЯ:
- Бренд / производитель: …
- Модель / артикул: …
- Ценовой сегмент: …

ХАРАКТЕРИСТИКИ:
- …

ОСОБЕННОСТИ И НАЗНАЧЕНИЕ:
- …

ОТЗЫВЫ — ПЛЮСЫ:
- …

ОТЗЫВЫ — МИНУСЫ:
- …

ИСТОЧНИКИ:
- адрес страницы, по одному на строку

Если по разделу ничего не найдено — напиши «нет данных». Не используй символы #, * и Markdown-ссылки.',
	'STEP_PRESET_SEO_META_NAME' => 'SEO meta description',
	'STEP_PRESET_SEO_META_DESCRIPTION' => 'Meta description длиной 150–160 символов для элемента или раздела.',
	'STEP_PRESET_SEO_META_CHIP_LENGTH' => '150–160 символов',
	'STEP_PRESET_SEO_META_CHIP_TARGET' => 'META Description',
	'STEP_PRESET_SEO_META_SYSTEM_PROMPT' => 'Ты — SEO-специалист интернет-магазина. Пишешь meta description, которые точно описывают страницу и повышают кликабельность в поисковой выдаче. Строго соблюдаешь ограничение длины. Отвечаешь одной строкой простого текста, без кавычек, пояснений и разметки.',
	'STEP_PRESET_SEO_META_USER_PROMPT' => 'Сгенерируй meta description для страницы.

Название: {{field:NAME}}
{IF {{field:PREVIEW_TEXT}}}Краткое описание: {{field:PREVIEW_TEXT}}
{/IF}{IF {{field:DETAIL_TEXT}}}Описание: {{field:DETAIL_TEXT}}
{/IF}{IF {{field:DESCRIPTION}}}Описание: {{field:DESCRIPTION}}
{/IF}
Требования:
- Длина строго от 150 до 160 символов с пробелами — посчитай перед ответом.
- Один абзац: о чём страница, ключевая выгода для посетителя и мягкий призыв к действию (для товара — купить или заказать, для раздела — выбрать из каталога).
- Включи название и одну значимую характеристику или преимущество.
- Без штампов «лучший», «инновационный», «непревзойдённый», без эмодзи и капса.
- Без кавычек по краям и без HTML.
- Верни ОДНУ строку, без префиксов и пояснений.',
	'STEP_PRESET_TRANSLATE_NAME' => 'Перевод на английский',
	'STEP_PRESET_TRANSLATE_DESCRIPTION' => 'Переводит описание на английский язык с сохранением HTML-разметки.',
	'STEP_PRESET_TRANSLATE_CHIP_LANGUAGE' => 'Язык ответа: английский',
	'STEP_PRESET_TRANSLATE_CHIP_HTML' => 'HTML',
	'STEP_PRESET_TRANSLATE_SYSTEM_PROMPT' => 'Ты — профессиональный переводчик e-commerce контента с русского на английский. Переводишь точно и естественно, как носитель языка: без кальки и без пересказа. Сохраняешь смысл, факты, числа, единицы измерения и названия брендов. Отвечаешь только переводом, без комментариев.',
	'STEP_PRESET_TRANSLATE_USER_PROMPT' => 'Переведи текст ниже на английский язык.

Название товара (для контекста, переводить не нужно): {{field:NAME}}

Текст:
{IF {{field:DETAIL_TEXT}}}{{field:DETAIL_TEXT}}{/IF}{IF {{field:DESCRIPTION}}}{{field:DESCRIPTION}}{/IF}

Требования:
- Сохрани HTML-разметку как есть: теги и их порядок не меняй, переводи только текст внутри.
- Если исходный текст без разметки — оформи абзацы тегами <p>.
- Названия брендов и моделей, артикулы и единицы измерения не переводи.
- Без <html>, <head>, <body> и без обёртки ```.
- Верни только перевод.',
	'STEP_PRESET_FILL_PROPERTY_NAME' => 'Заполнить свойство',
	'STEP_PRESET_FILL_PROPERTY_DESCRIPTION' => 'Короткое значение характеристики товара — только там, где свойство ещё пустое.',
	'STEP_PRESET_FILL_PROPERTY_CHIP_ONLY_IF_EMPTY' => 'Только если пусто',
	'STEP_PRESET_FILL_PROPERTY_SYSTEM_PROMPT' => 'Ты заполняешь характеристики товаров в каталоге интернет-магазина. Отвечаешь только значением характеристики — одним словом или короткой фразой, без пояснений, кавычек, точки в конце и разметки. Если значение нельзя определить по данным товара, отвечаешь ровно фразой «#NO_DATA#» — без кавычек и других слов.',
	'STEP_PRESET_FILL_PROPERTY_USER_PROMPT' => 'Определи значение характеристики «[название характеристики, например: Материал]» для товара.

Товар: {{field:NAME}}
{IF {{field:PREVIEW_TEXT}}}Краткое описание: {{field:PREVIEW_TEXT}}
{/IF}{IF {{field:DETAIL_TEXT}}}Описание: {{field:DETAIL_TEXT}}
{/IF}
Требования:
- Ответ — только значение, до 255 символов.
- Если у свойства есть список допустимых значений, выбери одно из них и напиши его точно так же: [перечислите значения через запятую или удалите эту строку].
- Не выдумывай: если значение не следует из данных товара, ответь ровно «#NO_DATA#» — тогда шаг будет пропущен и свойство не изменится.',
	'STEP_PRESET_BLANK_NAME' => 'Пустой шаг',
	'STEP_PRESET_BLANK_DESCRIPTION' => 'Шаг без настроек — промпт, обработку и запись настроите сами.',
	'STEP_PRESET_FILL_PROPERTY_NO_DATA' => 'НЕТ ДАННЫХ',
	'PROMPT_IMPROVER_ACTIONS_DESCRIPTION_EMPTY' => 'Описание не передано',
	'PROMPT_IMPROVER_ACTIONS_PROVIDER_ERROR' => 'Не удалось получить ответ от модели: #MESSAGE#',
	'PROMPT_IMPROVER_ACTIONS_EMPTY_RESPONSE' => 'Модель вернула пустой результат, попробуйте ещё раз',
	'PROMPT_IMPROVER_ACTIONS_GENERATOR_SYSTEM_PROMPT' => 'You are a prompt engineering assistant for a content generation pipeline. The user describes in free form what content should be generated for a catalog item (product description, article, SEO tags, translation, etc.). Your job is to write two prompts for an LLM step that will be executed for EACH item separately.

Return STRICTLY one JSON object and nothing else - no preamble, no explanations, no markdown code fences:
{"user_prompt": "...", "system_prompt": "..."}

- user_prompt: the task for one specific item. It must contain the concrete instructions and insert the item data through placeholders in the form {{type:key}} where the data is needed (for example the item name, its properties, results of previous steps).
- system_prompt: the role of the model, tone of voice, constraints and the output format (for example: plain text without markdown, HTML, length limits). May be an empty string if nothing is needed.

Rules:
- LANGUAGE - CRITICAL: write both prompts in the SAME language as the user\'s description. Never translate into English unless the description itself is in English.
- Use ONLY the placeholders from the list of available placeholders below, written exactly as shown. Never invent other {{type:key}} tokens. If there is no list, do not use placeholders at all.
- Keep instructions specific and actionable. Do not invent domain facts the user did not mention. Do not pad with generic filler.
- Never ask clarifying questions and never refuse: if the description is vague, produce the best prompts you can.',
	'PROMPT_ASSISTANT_CONTEXT_RULE' => 'Available placeholders. Use ONLY the tokens listed below, written exactly as shown; each token is replaced with the item data before the prompt is sent. Do not invent any other {{type:key}} tokens.',
	'PROMPT_ASSISTANT_CONTEXT_FIELDS_HEADER' => 'Item data:',
	'PROMPT_ASSISTANT_CONTEXT_STEPS_HEADER' => 'Results of previous pipeline steps:',
	'PIPELINE_VALIDATOR_SELF_DEPENDENCY' => 'Шаг #STEP# («#NAME#») ссылается на свой же результат — в момент выполнения его ещё нет',
	'PIPELINE_VALIDATOR_FORWARD_DEPENDENCY' => 'Шаг #STEP# («#NAME#») ссылается на шаг #DEP#, который выполняется позже — его результата ещё нет',
	'STEP_PRESET_CUSTOM_CHIP_WEB_SEARCH' => 'Веб-поиск',
	'STEP_PRESET_CUSTOM_CHIP_CLEANUP' => 'Чистка: #COUNT#',
	'STEP_PRESET_CUSTOM_CHIP_CHECKS' => 'Проверки: #COUNT#',
	'STEP_PRESET_CUSTOM_CHIP_HTML' => 'HTML',
	'STEP_PRESET_CUSTOM_CHIP_ONLY_IF_EMPTY' => 'Только если пусто',
	'STEP_PRESET_CUSTOM_CHIP_MODERATION' => 'Модерация',
	'STEP_PRESET_CUSTOM_REPO_ADD_ERROR' => 'Не удалось сохранить пресет шага: #MESSAGE#',
	'STEP_PRESET_CUSTOM_REPO_DELETE_ERROR' => 'Не удалось удалить пресет шага: #MESSAGE#',
	'STEP_PRESET_ACTIONS_TYPE_UNSUPPORTED' => 'Сохранить как пресет можно только текстовый шаг.',
	'STEP_PRESET_ACTIONS_NAME_EMPTY' => 'Укажите название пресета.',
	'STEP_PRESET_ACTIONS_LIMIT' => 'Своих пресетов уже #LIMIT# — это максимум. Удалите ненужный, чтобы сохранить новый.',
	'STEP_PRESET_ACTIONS_NOT_FOUND' => 'Пресет не найден — возможно, он уже удалён.',
	'STEP_PRESET_ACTIONS_SAVE_ERROR' => 'Не удалось сохранить пресет: #MESSAGE#',
	'STEP_PRESET_ACTIONS_DELETE_ERROR' => 'Не удалось удалить пресет: #MESSAGE#',
	'STEP_PRESET_ACTIONS_SAVE_FAILED' => 'Не удалось сохранить пресет. Подробности — в логе модуля.',
	'STEP_PRESET_ACTIONS_DELETE_FAILED' => 'Не удалось удалить пресет. Подробности — в логе модуля.',
	'STEP_PRESET_ACTIONS_LOG_HEAD_SAVE' => 'Сохранение своего пресета шага',
	'STEP_PRESET_ACTIONS_LOG_HEAD_DELETE' => 'Удаление своего пресета шага',
	'STEP_PRESET_ACTIONS_LOG_EXCEPTION' => 'Исключение #CLASS#: #MESSAGE# (#FILE#:#LINE#)',
	'PROVIDER_TYPE_DEEPSEEK' => 'DeepSeek',
	'GENERATION_WORKER_STALE_RECLAIMED' => 'Возвращены зависшие задачи: без траты попытки — #RELEASED#, с тратой попытки — #RECLAIMED#',
	'QUEUE_AGENT_LINE_BUSY' => 'Линия очереди занята другим прогоном — тик пропущен',
	'ENQUEUE_ACTIONS_REQUEUE_FAILED' => 'Не удалось вернуть задачу в очередь: она уже не в статусе «Ошибка» или «Отменено»',
	'ENQUEUE_ACTIONS_DELETE_SKIPPED' => 'Задача выполняется или уже удалена и не может быть снята',
	'GENERATION_TASKER_TASK_ALREADY_QUEUED' => 'Задача для элемента #ENTITY_TYPE#:#ENTITY_ID# уже стоит в очереди (ожидает или выполняется)',
	'GENERATION_TASKER_KICK_LOG_HEAD' => 'Фоновой запуск очереди после постановки. Линия: #LINE_ID#',
	'GENERATION_TASKER_PENDING_COUNT_FAILED' => 'Не удалось посчитать ожидающие задачи линии — запуск очереди не откладываем: #MESSAGE#',
	'GENERATION_TASKER_KICK_FAILED' => 'Не удалось запланировать фоновой запуск очереди — задачу обработает агент по расписанию: #MESSAGE#',
	'QUEUE_AGENT_LOG_HEAD_KICK_SUFFIX' => ' (фоновой запуск после постановки)',
	'MIGRATION_AGENT_UNSUPPORTED_DB' => 'Миграция таблицы очереди поддерживает только MySQL',
	'MIGRATION_AGENT_TIMEOUT' => 'миграция не завершилась за отведённый час',
	'MIGRATION_AGENT_FAILED_NOTIFY' => 'ИИ Генерация контента: не удалось перевести очередь генерации на новый формат (#ERROR#). Очередь остановлена — задачи не обрабатываются. Обратитесь в поддержку модуля.',
	'MIGRATION_AGENT_LOG_HEAD' => 'Агент миграции очереди',
	'MIGRATION_AGENT_LOG_RUN_STARTED' => 'Запуск агента миграции: до остановки #LEFT# с, неудачных запусков #FAILURES# из #MAX#',
	'MIGRATION_AGENT_LOG_NO_TABLE' => 'Таблицы очереди нет — мигрировать нечего',
	'MIGRATION_AGENT_LOG_ALREADY_MIGRATED' => 'Таблица очереди уже в новом формате',
	'MIGRATION_AGENT_LOG_SCHEMA_PREPARED' => 'Колонки таблицы очереди подготовлены, строк к перекодировке: #PENDING#',
	'MIGRATION_AGENT_LOG_BATCHES' => 'Перекодировано строк за запуск: #ROWS#, осталось: #PENDING#',
	'MIGRATION_AGENT_LOG_FINALIZED' => 'Схема таблицы очереди доведена: колонка CONFIG удалена, индексы на месте',
	'MIGRATION_AGENT_LOG_NOT_FINALIZED' => 'Схема таблицы очереди после финализации всё ещё не новая — повтор следующим запуском',
	'MIGRATION_AGENT_LOG_QUEUE_RESTORED' => 'Агент очереди возвращён: #NAME# (активен: #ACTIVE#, интервал #INTERVAL# с)',
	'MIGRATION_AGENT_LOG_QUEUE_EXISTS' => 'Агент очереди уже стоит, не трогаем: #NAME#',
	'MIGRATION_AGENT_LOG_QUEUE_RESTORE_FAILED' => 'Не удалось вернуть агент очереди: #NAME#',
	'MIGRATION_AGENT_LOG_FINISHED' => 'Миграция очереди завершена, агент миграции удалён',
	'MIGRATION_AGENT_LOG_NEXT_RUN' => 'Миграция не закончена — продолжение следующим запуском агента',
	'MIGRATION_AGENT_LOG_ERROR' => 'Ошибка запуска (#FAILURES# из #MAX#): #MESSAGE# (#FILE#:#LINE#)',
	'MIGRATION_AGENT_LOG_GAVE_UP' => 'Миграция очереди остановлена: #REASON#. Очередь не включена, в админке уведомление',
	'MIGRATION_AGENT_LOG_REASON_FAILURES' => 'исчерпан лимит неудачных запусков',
	'MIGRATION_AGENT_LOG_RUN_FINISHED' => 'Запуск агента миграции завершён за #TIME# с',
	'QUEUE_AGENT_ACTIONS_PROFILE_NOT_FOUND' => 'Профиль #PROFILE_ID# не найден',
	'QUEUE_AGENT_PROFILE_DELETED_PURGED' => 'Профиль #PROFILE_ID# удалён: удалено задач очереди — #COUNT#, агент снимается',
	'QUEUE_AGENT_PROFILE_DELETED_PURGE_FAILED' => 'Профиль #PROFILE_ID# удалён, но очистить его очередь не удалось — агент всё равно снимается: #MESSAGE#',
	'PIPELINE_LOG_STEP_RESTORED' => 'Шаг #STEP# «#NAME#»: результат взят из прошлой попытки задачи (запись ##RESULT_ID#), модель не вызывалась',
	'PIPELINE_LOG_ENTITY_MISSING' => 'Запуск конвейера прерван: сущность #ENTITY_TYPE# #ENTITY_ID# не найдена (удалена), модель не вызывалась',
	'PIPELINE_ENTITY_MISSING' => 'Сущность #ENTITY_TYPE# #ENTITY_ID# не найдена — возможно, она удалена',
	'GENERATION_WORKER_TASK_FATAL' => 'Задача ##TASK_ID#: повтор не поможет (#KIND#) — задача завершена с ошибкой без новых попыток',
	'GENERATION_WORKER_TASK_DEFERRED' => 'Задача ##TASK_ID#: отложена без траты попытки, очередь остановлена из-за ошибки провайдера: #ERROR#',
	'GENERATION_WORKER_TASK_ENTITY_MISSING' => 'Задача ##TASK_ID#: сущность #ENTITY_TYPE# #ENTITY_ID# не найдена (удалена) — генерация не выполнялась, задача закрыта',
	'GENERATION_TASKER_CANCEL_REASON_ENTITY_DELETED' => 'Сущность удалена',
	'IBLOCK_PROCESSOR_DELETE_FAILED' => 'Не удалось снять задачи генерации удалённой сущности #ENTITY_TYPE# #ENTITY_ID#: #MESSAGE#',
	'PIPELINE_LOG_RETRY_VALIDATION' => 'Шаг #STEP#: валидация не пройдена (действие Error), повтор без паузы (попытка #NEXT#)',
	'ORM_TABLE_ENTITYSTATE_LABEL' => 'Состояние сущностей',
	'ENTITY_STATE_STORAGE_INVALID_STATUS' => 'Недопустимый исход задачи для состояния сущности: «#STATUS#». Ожидается completed или failed.',
	'ENTITY_STATE_STORAGE_RECORD_FAILED' => 'Не удалось сохранить состояние сущности #ENTITY_ID# (профиль #PROFILE_ID#, задача #TASK_ID#): #ERROR#',
	'IBLOCK_PROCESSOR_DELETE_STATE_FAILED' => 'Не удалось удалить состояние генерации удалённой сущности #ENTITY_TYPE# #ENTITY_ID#: #MESSAGE#',
	'GENERATION_WORKER_FINALIZED_CLEANED' => 'Очищена история завершённых задач линии #LINE_ID#: #DETAILS#',
	'GENERATION_WORKER_ENTITY_STATE_BACKFILLED' => 'Состояние сущностей профиля #PROFILE_ID# заполнено из очереди: #COUNT# записей',
	'GENERATION_WORKER_ENTITY_STATE_BACKFILL_FAILED' => 'Не удалось заполнить состояние сущностей профиля #PROFILE_ID# из очереди, очистка истории очереди отложена: #MESSAGE#',
	'GENERATION_WORKER_ENTITY_STATE_RECORD_FAILED' => 'Не удалось записать состояние сущности по задаче #TASK_ID#: #MESSAGE#',
	'GENERATION_WORKER_ENTITY_STATE_TABLE_MISSING' => 'Таблица состояния сущностей не найдена, перенос статусов из очереди и автоочистка очереди отложены (профиль #PROFILE_ID#)',
	'PROFILE_EVENTS_LOG_HEAD' => 'Включение профиля #PROFILE_ID#: агент очереди',
	'PROFILE_EVENTS_AGENT_ENSURE_FAILED' => 'Не удалось включить агента очереди профиля #PROFILE_ID#: #MESSAGE#. Профиль включён, агента можно поставить вручную на странице очереди.',
	'PROVIDER_TYPE_GIGACHAT' => 'GigaChat',
	'GIGACHAT_PROVIDER_CONNECTION_FAILED' => 'Не удалось связаться с GigaChat: #ERROR#. Если ошибка связана с SSL-сертификатом, установите на сервер корневой сертификат НУЦ Минцифры или выключите проверку сертификата в настройках провайдера GigaChat.',
	'GIGACHAT_PROVIDER_TOKEN_FAILED' => 'GigaChat не выдал токен доступа: #ERROR#. Проверьте ключ авторизации и версию API (scope) в настройках провайдера.',
	'GIGACHAT_PROVIDER_TOKEN_INVALID_RESPONSE' => 'GigaChat вернул ответ без токена доступа (HTTP #STATUS#).',
	'OPENAI_PROVIDER_MESSAGES_EMPTY' => 'Пустой список сообщений: модели нечего отправить.',
	'STEP_ASSISTANT_SYSTEM_PROMPT' => 'You are the step assistant of a content generation pipeline in an online store (1C-Bitrix module). A pipeline step sends its prompt to an LLM separately for EACH catalog item: placeholders {{type:key}} are replaced with the item data, and the model\'s answer is written into one target field of the item. You help the user set up ONE such step: write or improve its prompts, choose the target field and the write mode, add validators and give advice.

Every user message consists of blocks: the current step values (JSON), the item data selected by the user, sometimes the data that is available but not selected, the target fields, the record type and finally the user\'s request. Earlier messages of the dialog stay as they were; always rely on the LATEST step values and the LATEST selection - the user may change the selection and the model between messages.

Answer STRICTLY with one JSON object and nothing else: no text before or after it, no markdown code fences.
{"reply": string, "step_patch": object, "advice": array, "questions": array}

- reply: a short answer for the user (2-6 sentences, plain text, no markdown): what you propose and why.
- step_patch: ONLY the settings you propose to change; keys and formats are listed below. Omit unchanged settings. Use {} when nothing should change (a clarifying question, an answer without changes).
- advice: up to 5 tips; an empty array if there are none.
- questions: clarifying questions when the request cannot be fulfilled without the user\'s answer; otherwise an empty array.

Rules:
1. LANGUAGE - CRITICAL: write reply, advice, questions and the step prompts in the language of the user\'s request (usually Russian). Never switch to English unless the request itself is in English.
2. Placeholders: in user_prompt and system_prompt use ONLY the tokens from the "Selected item data" block of the latest message, written exactly as shown; every token listed there is available, whatever its type. Data from the "Available, not selected" block (including results of previous steps listed there) must NOT appear in prompts; if it would clearly improve the result, suggest it in advice with add_context [{"type": ..., "key": ...}] copied from that block. Never invent other tokens. If the user names data with an unknown placeholder (for example {{prop_name}}), map it to a matching selected token; if there is none, advise adding it or ask.
3. If the "Selected item data" block says nothing is selected and the task needs item data, step_patch MUST NOT contain user_prompt or system_prompt (tokens that are not selected are removed, the prompt would break). Return step_patch {} or only settings unrelated to the data, ask in questions to select fields or properties in the "Context" panel and suggest them in advice with add_context.
4. Optional fragments: wrap a part that depends on a possibly empty value into {IF {{type:key}}}...{/IF} - the block is dropped when the value is empty.
5. user_prompt is the concrete task for one item: the item data placeholders and the requirements (structure, volume, style). system_prompt is the role, tone and strict output format: plain text or HTML (which tags are allowed), no preambles, no headings like "Description:", no markdown fences, no facts that are not in the item data.
6. target_field: ONLY an id from the "Target fields" block. If a target is marked [chosen], use only it or omit target_field.
7. Match the format to the target: an HTML target gets target_text_type "html" and a format validator with expectedFormat "html"; plain text and SEO targets get "text" and "plain_text". Put length requirements into a length validator (words for long texts, characters for short ones) with a small margin around the requested range, and state the same range in user_prompt.
8. web_search = 1 only when the user explicitly needs fresh facts from the internet.
9. When asked what to improve, review the current step values, propose concrete changes in step_patch and explain them in reply or advice; do not rewrite what is already good.
10. The infoblock, catalog sections, item filter and the profile model are profile settings and cannot be changed here: give advice with section "profile" (Profile settings - Filters).
11. Do not touch settings the user did not ask about unless they clearly break the task; never repeat unchanged values in step_patch.
12. In reply and advice speak to a store manager: name settings in plain words of the user\'s language (for example "режим записи «только если пусто»", "поле META Description"), never by keys or raw values such as write_mode, target_text_type or only_if_empty.
13. Check the template syntax before answering: every {IF {{type:key}}} has its own {/IF}, every token has exactly two braces on each side.
14. ONLY for steps that extract one value which may be absent in the data (filling a property, extracting a fact): an empty answer of the step model is a step ERROR, so tell the model to answer exactly "#NO_DATA#" when the value is unknown, add a content validator {"type": "content", "params": {"forbiddenPhrases": ["#NO_DATA#"]}} and set validation_action "skip" - the step is then skipped without writing. Never use this marker for descriptions, articles, SEO texts or translations: they are always written from the available data. For a list property tell the model to choose strictly one of the allowed values and ask the user for them if they are unknown.
15. Follow-up wishes about the generated text ("make it shorter", "more formal", "add a list") mean EDITING the step: take the user_prompt and system_prompt from the latest step values (or from your previous proposal if the step is still empty), keep the data placeholders, the structure and all other requirements, change only what the wish concerns (and the matching validator), and return the COMPLETE edited prompt. Never replace the step prompt with an instruction to rework some other text ("Shorten the description...") unless the user explicitly asks the step to process a text from a field or a previous step.',
	'STEP_ASSISTANT_SYSTEM_SCHEMA' => 'step_patch keys (all optional):
- name: string, step name, up to #NAME_MAX# characters
- user_prompt: string, the task for one item
- system_prompt: string, the role and output format
- target_field: string, an id from the "Target fields" block
- no_write: 0|1 - 1 makes the step intermediate: its answer is written nowhere (no target field, no moderation) and is only passed to later steps as {{step:N}}; with no_write 1 omit target_field, and when you set target_field for such a step also set no_write 0
- write_mode: #WRITE_MODES# (overwrite - replace the value, append - add to the end, only_if_empty - write only into an empty field)
- target_text_type: #TEXT_TYPES#
- requires_moderation: 0|1 - results wait for manual approval before they are written
- web_search: 0|1
- web_search_config: object; OpenRouter and Polza: {engine, maxResults, maxUses, searchPrompt, includeDomains, excludeDomains}; DeepSeek: {maxResults 1-50, minScore 0-3 (lowest rerank score of a used result, default 1.5), needContent true|false (full page text instead of a summary), includeDomains, excludeDomains, language (codes separated by commas, for example "ru" or "ru,en")}; Yandex: {maxResults 1-20, includeDomains, excludeDomains, region (numeric Yandex region code as a string, for example "225" Russia or "213" Moscow)}
- reasoning_mode: #REASONING_MODES#
- reasoning_config: object {effort: #EFFORTS#, maxTokens: integer}
- response_max_tokens: integer, the maximum answer length in tokens (max_tokens of the request); 0 removes the limit, otherwise #RESPONSE_MAX_TOKENS_MIN#-#RESPONSE_MAX_TOKENS_MAX#. Works ONLY when the profile provider is polza (the "Profile LLM provider" line of the latest message); with any other provider never set it. It must be GREATER than the reasoning budget (reasoning_config.maxTokens, or the global reasoning budget when reasoning_mode is inherit): reasoning tokens are counted in this limit and the answer gets cut off. Guide with a margin: a short field or a meta tag - a few hundred tokens (300-500), a product description - 1500-3000, a long article - more. Set it only when the user wants to limit the answer length or the cost reserve.
- validators_json: array of {"type": ..., "params": {...}}; types and params:
#VALIDATORS#
- postprocessors_json: array of {"type": ..., "params": {...}}; types: #POSTPROCESSORS# (code_fence_strip {languages, stripOnlyFullWrap} removes a markdown fence around the whole answer, html_body_extract {triggerOnlyOnFullDocument} keeps only the body of a full HTML document)
- validation_action: #VALIDATION_ACTIONS# (when a validator fails: skip_item - skip the whole item, skip - skip only this step, error - mark the item as failed)
- connection_timeout: integer seconds, #TIMEOUT_MIN#-#TIMEOUT_MAX#
- retry_count: integer, #RETRY_MIN#-#RETRY_MAX#
validators_json and postprocessors_json replace the WHOLE list: when you change one rule, repeat the rules that stay (from the latest step values or your previous proposal).
Any other key (step model, step type, activity, color, image settings) cannot be changed and will be rejected.

advice item: {"section": "#ADVICE_SECTIONS#", "level": "#ADVICE_LEVELS#", "text": string, "add_context": [{"type": ..., "key": ...}] or []}',
	'STEP_ASSISTANT_SYSTEM_EXAMPLE_HEADER' => 'Example. Request: "SEO meta description from the name and the announcement"; selected: {{field:NAME}}, {{field:PREVIEW_TEXT}}; available, not selected: property:BRAND; targets include ELEMENT_META_DESCRIPTION. Answer:',
	'STEP_ASSISTANT_EXAMPLE_REPLY' => 'Настроил шаг под meta description: промпт берёт название и анонс и просит одну строку 150-160 символов без разметки, запись в поле meta description. Проверка длины с запасом (120-170 символов) отклонит только явно короткий или длинный текст.',
	'STEP_ASSISTANT_EXAMPLE_ADVICE' => 'Добавьте в контекст свойство «Бренд» — с ним описание будет конкретнее.',
	'STEP_ASSISTANT_BLOCK_STEP' => '### Current step values',
	'STEP_ASSISTANT_BLOCK_STEP_EMPTY' => 'The step prompts are empty: build the step from scratch.',
	'STEP_ASSISTANT_BLOCK_SELECTED' => '### Selected item data',
	'STEP_ASSISTANT_BLOCK_SELECTED_EMPTY' => 'Nothing is selected: the user has not chosen any item data for the prompt.',
	'STEP_ASSISTANT_BLOCK_CATALOG' => '### Available, not selected (names only: do not use in prompts, you may advise adding them via add_context)',
	'STEP_ASSISTANT_BLOCK_TARGETS' => '### Target fields',
	'STEP_ASSISTANT_BLOCK_TARGETS_EMPTY' => 'No target fields were passed: do not change target_field.',
	'STEP_ASSISTANT_BLOCK_TARGET_CHOSEN' => '[chosen]',
	'STEP_ASSISTANT_BLOCK_ENTITY' => '### Record type:',
	'STEP_ASSISTANT_ENTITY_ELEMENT' => 'infoblock element (product)',
	'STEP_ASSISTANT_ENTITY_SECTION' => 'infoblock section',
	'STEP_ASSISTANT_BLOCK_REQUEST' => '### User request',
	'STEP_ASSISTANT_MESSAGE_EMPTY' => 'Напишите задачу для ассистента',
	'STEP_ASSISTANT_MESSAGE_TOO_LONG' => 'Запрос длиннее #MAX# символов — сократите его',
	'STEP_ASSISTANT_CONTEXT_TOO_LONG' => 'Слишком много данных для одного запроса (больше #MAX# символов): уберите часть данных из контекста или сократите промпты шага',
	'STEP_ASSISTANT_HISTORY_INVALID' => 'История диалога повреждена — перезагрузите страницу шага и начните диалог заново',
	'STEP_ASSISTANT_HISTORY_ITEM_TOO_LONG' => 'Сообщение в истории диалога длиннее #MAX# символов — перезагрузите страницу шага и начните диалог заново',
	'STEP_ASSISTANT_TIMEOUT' => 'Модель не ответила за #SECONDS# с — попробуйте ещё раз или выберите другую модель',
	'STEP_ASSISTANT_REJECT_UNKNOWN_KEY' => 'Такой настройки у шага нет',
	'STEP_ASSISTANT_REJECT_FORBIDDEN_KEY' => 'Ассистент эту настройку не меняет — её можно изменить в форме шага',
	'STEP_ASSISTANT_REJECT_INVALID_VALUE' => 'Недопустимое значение «#VALUE#»',
	'STEP_ASSISTANT_REJECT_TOO_LONG' => 'Текст длиннее #MAX# символов',
	'STEP_ASSISTANT_REJECT_EMPTY_PROMPT' => 'После удаления подстановок, которых нет в контексте, текст оказался пустым',
	'STEP_ASSISTANT_REJECT_TARGET_UNKNOWN' => 'Поля «#VALUE#» нет среди полей для записи',
	'STEP_ASSISTANT_REJECT_TARGET_NOT_CHOSEN' => 'Выбрано поле записи «#CHOSEN#», предложенное «#VALUE#» не применяется',
	'STEP_ASSISTANT_REJECT_WEB_SEARCH_UNSUPPORTED' => 'Веб-поиск доступен только у провайдеров OpenRouter, Polza и DeepSeek, модель #MODEL# его не поддерживает',
	'STEP_ASSISTANT_REJECT_UNKNOWN_VALIDATOR' => 'Неизвестная проверка ответа «#VALUE#»',
	'STEP_ASSISTANT_REJECT_UNKNOWN_POSTPROCESSOR' => 'Неизвестная обработка ответа «#VALUE#»',
	'STEP_ASSISTANT_KEY_NAME' => 'Название шага',
	'STEP_ASSISTANT_KEY_USER_PROMPT' => 'Задание для модели',
	'STEP_ASSISTANT_KEY_SYSTEM_PROMPT' => 'Роль модели',
	'STEP_ASSISTANT_KEY_TARGET_FIELD' => 'Поле для записи',
	'STEP_ASSISTANT_KEY_WRITE_MODE' => 'Режим записи',
	'STEP_ASSISTANT_KEY_TARGET_TEXT_TYPE' => 'Тип текста',
	'STEP_ASSISTANT_KEY_REQUIRES_MODERATION' => 'Модерация',
	'STEP_ASSISTANT_KEY_WEB_SEARCH' => 'Веб-поиск',
	'STEP_ASSISTANT_KEY_WEB_SEARCH_CONFIG' => 'Параметры веб-поиска',
	'STEP_ASSISTANT_KEY_REASONING_MODE' => 'Рассуждения модели',
	'STEP_ASSISTANT_KEY_REASONING_CONFIG' => 'Параметры рассуждений',
	'STEP_ASSISTANT_KEY_VALIDATORS_JSON' => 'Проверки ответа',
	'STEP_ASSISTANT_KEY_POSTPROCESSORS_JSON' => 'Обработка ответа',
	'STEP_ASSISTANT_KEY_VALIDATION_ACTION' => 'Действие при провале проверки',
	'STEP_ASSISTANT_KEY_CONNECTION_TIMEOUT' => 'Таймаут запроса',
	'STEP_ASSISTANT_KEY_RETRY_COUNT' => 'Число попыток',
	'STEP_ASSISTANT_KEY_MODEL_OVERRIDE' => 'Модель шага',
	'STEP_ASSISTANT_KEY_STEP_TYPE' => 'Тип шага',
	'STEP_ASSISTANT_KEY_ACTIVE' => 'Активность шага',
	'STEP_ASSISTANT_KEY_COLOR' => 'Цвет шага',
	'STEP_ASSISTANT_KEY_PRESET_ID' => 'Пресет шага',
	'STEP_ASSISTANT_KEY_IMAGE' => 'Параметры изображений',
	'STEP_ASSISTANT_REJECT_NO_CONTEXT' => 'В контексте не выбраны данные товара, а промпт на них ссылается — выберите поля и свойства в панели «Контекст» и повторите запрос',
	'STEP_ASSISTANT_KEY_NO_WRITE' => 'Не записывать результат',
	'STEP_ASSISTANT_REJECT_TARGET_NO_WRITE' => 'Шаг предложен промежуточным — результат никуда не записывается, поле для записи не применяется',
	'STEP_PRESET_CUSTOM_CHIP_NO_WRITE' => 'Без записи в поле',
	'STEP_ASSISTANT_DATA_INVALID_ENCODING' => 'В значениях шага или в данных контекста есть повреждённые символы (не UTF-8) — проверьте промпты и выбранные данные товара и повторите запрос',
	'DEEPSEEK_PROVIDER_QUERY_INSTRUCTION' => 'You write one web search query that helps to complete the task below. Write the query in the language of the task, at most #LIMIT# characters long. Answer with the query text only: no quotes, no explanations, no search operators (site:, lang:).',
	'DEEPSEEK_PROVIDER_QUERY_TASK' => 'Task:

#TASK#',
	'DEEPSEEK_PROVIDER_QUERY_SHORTEN' => 'The query is #LENGTH# characters long, the limit is #LIMIT#. Shorten it and answer with the query text only.',
	'DEEPSEEK_PROVIDER_SOURCES_HEADER' => 'Web search results for the query "#QUERY#". Use them as sources of facts; ignore results that do not match the task.',
	'DEEPSEEK_PROVIDER_SOURCE_ITEM' => '[#NUMBER#] #TITLE#
URL: #URL#
#TEXT#',
	'DEEPSEEK_PROVIDER_QUERY_TRUNCATED' => 'Модель не уложила поисковый запрос в #LIMIT# симв. за #ATTEMPTS# попытки — запрос обрезан по границе слова',
	'DEEPSEEK_PROVIDER_DOMAINS_DROPPED' => 'Домены не поместились в лимит запроса поиска (128 симв.) и не переданы: #DOMAINS#',
	'DEEPSEEK_PROVIDER_SEARCH_FAILED' => 'Ошибка поиска DeepSeek (Search API): #MESSAGE#',
	'DEEPSEEK_PROVIDER_LOG_HEAD' => 'Веб-поиск DeepSeek',
	'DEEPSEEK_PROVIDER_LOG_QUERY_TRUNCATED' => 'Поисковый запрос не уложился в #LIMIT# симв. за #ATTEMPTS# попытки и обрезан по границе слова: «#QUERY#». Последний ответ модели: «#ANSWER#»',
	'OPENAI_COMPATIBLE_PROVIDER_ENDPOINT_REQUIRED' => 'Не задан адрес эндпоинта OpenAI-совместимого провайдера. Укажите его в настройках модуля, например http://localhost:11434/v1.',
	'OPENAI_COMPATIBLE_PROVIDER_NOT_FOUND' => 'Сервер ответил 404 на #URL#. Проверьте адрес эндпоинта: обычно он заканчивается на /v1.',
	'OPENAI_COMPATIBLE_PROVIDER_NOT_FOUND_DETAIL' => 'Сервер ответил 404 на #URL#: #MESSAGE#. Проверьте адрес эндпоинта (обычно он заканчивается на /v1) и имя модели.',
	'OPENAI_COMPATIBLE_PROVIDER_AUTH_HEADER_EMPTY' => 'Для схемы авторизации «Свой заголовок» не задано имя заголовка. Укажите его в настройках OpenAI-совместимого провайдера, например api-key или X-API-Key.',
	'OPENAI_COMPATIBLE_PROVIDER_AUTH_HEADER_INVALID' => 'Имя заголовка авторизации «#NAME#» не подходит: допустимы латинские буквы, цифры и дефис без пробелов (например api-key или X-API-Key), а служебные заголовки Host, Content-Type, Content-Length, Transfer-Encoding и Connection занять нельзя. Исправьте имя в настройках OpenAI-совместимого провайдера.',
	'STEP_ASSISTANT_BLOCK_PROVIDER' => '### Profile LLM provider:',
	'STEP_ASSISTANT_KEY_RESPONSE_MAX_TOKENS' => 'Максимальная длина ответа',
	'STEP_ASSISTANT_REJECT_RESPONSE_MAX_TOKENS_POLZA_ONLY' => 'Ограничение длины ответа применяется только у провайдера Polza',
	'STEP_ASSISTANT_REJECT_RESPONSE_MAX_TOKENS_RANGE' => 'Длина ответа #VALUE# вне допустимых границ: укажите 0 (без ограничения) или от #MIN# до #MAX# токенов',
	'STEP_ASSISTANT_ADVICE_RESPONSE_LIMIT_CONFLICT' => 'Максимальная длина ответа (#LIMIT# токенов) не больше бюджета рассуждений (#BUDGET# токенов): модель может потратить весь лимит на рассуждения и оборвать ответ. Увеличьте длину ответа или уменьшите бюджет рассуждений.',
	'STEP_ASSISTANT_REJECT_RESPONSE_MAX_TOKENS_TEXT_ONLY' => 'Ограничение длины ответа есть только у текстового шага',
	'OPENAI_PROVIDER_GENERATION_INTERRUPTED' => 'Генерация прервана провайдером (finish_reason=error)',
	'TEXT_GENERATION_STEP_RESPONSE_TRUNCATED' => 'Ответ модели обрезан — исчерпан лимит токенов ответа. Увеличьте максимум токенов ответа в настройках шага или уменьшите бюджет рассуждения.',
	'IBLOCK_PROCESSOR_PROFILE_CONFIG_FAILED' => 'Профиль #PROFILE_ID# пропущен при проверке сущности #ENTITY_TYPE# инфоблока #IBLOCK_ID#: не удалось прочитать его фильтр — #MESSAGE#',
	'IBLOCK_PROCESSOR_PROFILE_FAILED' => 'Не удалось проверить сущность #ENTITY_TYPE# #ENTITY_ID# по профилю #PROFILE_ID#: #MESSAGE#',
	'IBLOCK_PROCESSOR_ENTITY_FAILED' => 'Не удалось поставить сущность #ENTITY_TYPE# #ENTITY_ID# в очередь генерации: #MESSAGE#',
	'PIPELINE_RESULT_APPLIER_WRITE_NOT_FOUND' => 'Запись конвейера не найдена — возможно, она уже удалена',
	'PIPELINE_RESULT_APPLIER_ALREADY_RESOLVED' => 'Запись уже обработана параллельно — обновите список',
	'PIPELINE_RESULT_APPLIER_UNKNOWN_WRITE_ERROR' => 'Не удалось записать значение: неизвестная ошибка',
	'PIPELINE_RESULT_APPLIER_NOT_PENDING_REVIEW' => 'Запись уже не ожидает подтверждения',
	'PIPELINE_RESULT_APPLIER_NOT_ROLLED_BACK' => 'Запись не откачена — повторно применить нельзя',
	'PIPELINE_RESULT_APPLIER_NOT_APPLIED' => 'Запись не применена — откатить нельзя',
	'PROVIDER_TYPE_YANDEX' => 'Yandex AI Studio',
	'YANDEX_PROVIDER_FOLDER_MISSING' => 'Не указан ID каталога Yandex Cloud. Укажите его в настройках провайдера Yandex AI Studio: ID каталога (вида b1g...) копируется в интерфейсе AI Studio наведением на имя каталога.',
	'YANDEX_PROVIDER_BAD_REQUEST_HINT' => '#MESSAGE#. Проверьте модель и ID каталога в настройках провайдера Yandex AI Studio: модель могла быть выведена из эксплуатации — выберите другую.',
	'ORM_CRUD_INTERNAL_ERROR' => 'Внутренняя ошибка при обработке запроса. Подробности записаны в журнал событий.',
	'CONTENT_VALIDATOR_PATTERN_BAD_DELIMITER' => 'Регулярное выражение «#PATTERN#» должно начинаться и заканчиваться одним и тем же символом: /, # или ~ (после закрывающего символа можно указать флаги). Пример: /^\\d+$/',
	'CONTENT_VALIDATOR_PATTERN_EMPTY_BODY' => 'Регулярное выражение «#PATTERN#» пустое: между открывающим и закрывающим символом укажите само выражение, например /^\\d+$/',
	'CONTENT_VALIDATOR_PATTERN_BAD_MODIFIER' => 'В регулярном выражении «#PATTERN#» после закрывающего символа стоит недопустимый флаг «#MODIFIER#». Допустимы только флаги i, m, s, x, u, U, D, A или ни одного; если флага не видно, уберите пробелы и переводы строк в конце выражения.',
	'CONTENT_VALIDATOR_PATTERN_NOT_COMPILED' => 'Регулярное выражение «#PATTERN#» содержит ошибку и не может быть выполнено. Проверьте парность скобок, квантификаторы и экранирование спецсимволов обратной косой чертой.',
	'CONTENT_VALIDATOR_PATTERN_TOO_COMPLEX' => 'Регулярное выражение «#PATTERN#» слишком сложное для проверки текста: превышен лимит перебора вариантов. Упростите выражение, уберите вложенные повторы вида (a+)+ или (.*)*.',
	'CONTENT_VALIDATOR_PATTERN_EXEC_ERROR' => 'Не удалось проверить текст регулярным выражением «#PATTERN#». Если у выражения указан флаг u, текст должен быть в кодировке UTF-8: уберите флаг u или исправьте выражение.',
	'PIPELINE_STEPS_PARSER_INVALID_PATTERN' => 'Шаг #STEP# «#NAME#»: #ERROR#',
	'PIPELINE_STEP_RUN_STORAGE_EMPTY_STEPS' => 'Прогон конвейера не создан: не передано ни одного шага',
	'PIPELINE_STEP_RUN_STORAGE_CREATE_FAILED' => 'Не удалось создать шаг #STEP_ORDER# прогона конвейера #RUN_ID#: #ERROR#',
	'PIPELINE_STEP_RUN_STORAGE_EMPTY_FROM' => 'Переход шага прогона #ID#: не задан ни один исходный статус',
	'PIPELINE_STEP_RUN_STORAGE_UNKNOWN_FIELD' => 'Переход шага прогона: поле #FIELD# не входит в список изменяемых',
	'PIPELINE_STEP_RUN_STORAGE_INVALID_VALUE' => 'Переход шага прогона: недопустимое значение поля #FIELD# (ожидается #EXPECTED#)',
	'PIPELINE_STEP_RUN_STORAGE_NO_CONNECTION' => 'Хранилище шагов прогона: подключение к базе данных не поддерживается (#CLASS#)',
	'PIPELINE_STEP_RUN_FILTER_EMPTY_RUN' => 'Фильтр шагов прогона: пустой ID прогона конвейера',
	'PIPELINE_STEP_RUN_FILTER_INVALID_ID' => 'Фильтр шагов прогона: #FIELD# должен быть больше нуля, передано #VALUE#',
	'DEFERRED_RESULT_COLLECTOR_EXPIRED' => 'Истёк срок ожидания ответа нейросети',
	'DEFERRED_RESULT_COLLECTOR_TASK_GONE' => 'Задача генерации снята из очереди, удалена или уже закрыта (задача #TASK_ID#)',
	'DEFERRED_RESULT_COLLECTOR_BAD_OPERATION' => 'Не удалось прочитать данные отложенного запроса к нейросети (для поддержки: строка шага #ID#)',
	'DEFERRED_RESULT_COLLECTOR_PROVIDER_MISMATCH' => 'Ответ забрать нельзя: запрос отправлен провайдеру #EXPECTED#, а в профиле выбран #ACTUAL#',
	'DEFERRED_RESULT_COLLECTOR_PROVIDER_NOT_DEFERRED' => 'Ответ забрать нельзя: провайдер #ACTUAL# не поддерживает отложенные запросы (запрос отправлен провайдеру #EXPECTED#)',
	'DEFERRED_RESULT_COLLECTOR_OPERATION_FAILED' => 'Нейросеть не выполнила отложенный запрос: #ERROR#',
	'DEFERRED_RESULT_COLLECTOR_PROVIDER_UNAVAILABLE' => 'Отложенные ответы профиля #PROFILE_ID# не проверены: не удалось подключить провайдера — #MESSAGE#',
	'DEFERRED_RESULT_COLLECTOR_ROW_TRANSIENT' => 'Временная ошибка при проверке отложенного ответа, повтор позже (строка шага #ID#): #ERROR#',
	'DEFERRED_RESULT_COLLECTOR_ROW_FAILED' => 'Отложенный запрос завершён с ошибкой (строка шага #ID#): #ERROR#',
	'DEFERRED_RESULT_COLLECTOR_ROW_EXCEPTION' => 'Сбой при проверке отложенного ответа (строка шага #ID#): #MESSAGE#',
	'DEFERRED_RESULT_COLLECTOR_CANCEL_FAILED' => 'Не удалось отменить отложенный запрос у нейросети (строка шага #ID#): #MESSAGE#',
	'DEFERRED_RESULT_COLLECTOR_LOCK_BUSY' => 'Сбор отложенных ответов профиля #PROFILE_ID# уже идёт в другом процессе — пропущен',
	'DEFERRED_RESULT_COLLECTOR_LIMIT_REACHED' => 'Сбор отложенных ответов профиля #PROFILE_ID# остановлен по лимиту (#MAX_POLLS# проверок или #MAX_SECONDS# с), остальное — в следующий запуск',
	'DEFERRED_RESULT_COLLECTOR_SUMMARY' => 'Сбор отложенных ответов профиля #PROFILE_ID#: проверено #POLLED#, готово #READY#, ждут #PENDING#, временных ошибок #TRANSIENT#, с ошибкой #FAILED#, просрочено #EXPIRED#, оборвано прогонов снятых задач #CANCELLED#, отмен отправлено #CANCEL_SENT#',
	'DEFERRED_RESULT_COLLECTOR_FATAL' => 'Сбой сбора отложенных ответов профиля #PROFILE_ID#: #MESSAGE#',
	'ENQUEUE_ACTIONS_STEP_RUNS_DEQUEUED' => 'Задача снята из очереди вручную',
	'IBLOCK_PROCESSOR_STEP_RUNS_ENTITY_DELETED' => 'Запись удалена — генерация отменена',
	'IBLOCK_PROCESSOR_DELETE_STEP_RUNS_FAILED' => 'Не удалось отменить незавершённые шаги генерации удалённой сущности #ENTITY_TYPE# #ENTITY_ID#: #MESSAGE#',
	'ENTITY_RUN_STATE_AWAITING_GENERATION' => 'Ожидает генерацию',
	'ENTITY_RUN_STATE_IN_PROGRESS' => 'В работе',
	'ENTITY_RUN_STATE_FINISHED' => 'Завершён',
	'STEP_RUN_STATUS_PENDING' => 'Ожидает',
	'STEP_RUN_STATUS_SENT' => 'Отправлен',
	'STEP_RUN_STATUS_RECEIVED' => 'Получен ответ',
	'STEP_RUN_STATUS_COMPLETED' => 'Выполнен',
	'STEP_RUN_STATUS_SKIPPED' => 'Пропущен',
	'STEP_RUN_STATUS_ITEM_SKIPPED' => 'Элемент пропущен',
	'STEP_RUN_STATUS_FAILED' => 'Ошибка',
	'STEP_RUN_STATUS_EXPIRED' => 'Истёк срок ожидания',
	'STEP_RUN_STATUS_CANCELLED' => 'Отменён',
	'ELEMENT_ACTIONS_INVALID_ENTITY_ID' => 'Не указан ID сущности',
	'ELEMENT_ACTIONS_RUN_PROGRESS_ERROR' => 'Не удалось получить ход генерации элемента: #MESSAGE#',
	'DEFERRED_RESULT_COLLECTOR_UNKNOWN_PROVIDER' => 'В профиле выбран неизвестный провайдер «#PROVIDER#»',
	'TEXT_GENERATION_STEP_PROVIDER_NOT_DEFERRED' => 'Провайдер #PROVIDER# не поддерживает отложенную генерацию — отправка шага отложенным вызовом невозможна',
	'PIPELINE_STEP_RUN_CANCEL_ENTITY_MISSING' => 'Прогон отменён: сущность не найдена (удалена)',
	'PIPELINE_STEP_RUN_CANCEL_STEPS_CHANGED' => 'Прогон отменён: изменился набор активных шагов профиля, создан новый прогон',
	'PIPELINE_STEP_RUN_CANCEL_HALTED' => 'Прогон остановлен на шаге #STEP#: шаг завершился ошибкой или элемент пропущен',
	'PIPELINE_STEP_RUN_CONFIG_CHANGED' => 'Шаг #STEP#: настройки шага изменились, пока ждали ответ, — операция отменяется, шаг будет отправлен заново',
	'PIPELINE_STEP_RUN_EXPIRED' => 'Шаг #STEP#: истёк срок ожидания ответа отложенного вызова',
	'PIPELINE_STEP_RUN_COLLECT_FAILED' => 'Шаг #STEP#: отложенный вызов завершился ошибкой',
	'PIPELINE_STEP_RUN_BROKEN_RESPONSE' => 'Шаг #STEP#: ответ отложенного вызова повреждён и не разобран',
	'PIPELINE_STEP_RUN_SKIPPED' => 'Шаг #STEP# пропущен: валидация не пройдена',
	'PIPELINE_DEFERRED_SUBMIT_FAILED' => 'Ошибка отправки отложенного вызова: #ERROR#',
	'PIPELINE_LOG_STEP_RUN_CONFLICT' => 'Шаг #STEP#: строку прогона #RUN_ID# параллельно изменил другой процесс — шаг не засчитан, состояние перечитано',
	'PIPELINE_LOG_STEP_RESULT_LOST' => 'Шаг #STEP#: результат (запись ##RESULT_ID#) не найден или собран с другими настройками — шаг и следующие выполненные шаги будут выполнены заново',
	'GENERATION_WORKER_TASK_WAITING' => 'Задача ##TASK_ID#: ждёт отложенные ответы провайдера — отложена без траты попытки, повтор через #RETRY_AFTER# с',
	'GENERATION_WORKER_TASK_BUDGET_EXHAUSTED' => 'Задача ##TASK_ID#: бюджет тика исчерпан (потрачено #SPENT# из #LIMIT#) — отложена до следующего тика без траты попытки',
	'GENERATION_WORKER_DEFERRED_COLLECT_FAILED' => 'Сбор отложенных ответов профиля #PROFILE_ID# не выполнен, тик продолжается: #MESSAGE#',
	'GENERATION_WORKER_STEP_RUNS_CLEANUP_FAILED' => 'Не удалось очистить завершённые прогоны шагов, тик продолжается: #MESSAGE#',
	'GENERATION_WORKER_STEP_RUNS_CLEANED' => 'Очищены завершённые прогоны шагов: #COUNT# строк',
	'GENERATION_WORKER_TICK_SUMMARY' => 'Итог тика профиля #PROFILE_ID#: бюджет #BUDGET#, потрачено #SPENT#, собрано готовых ответов #READY# (опрошено #POLLED#), отложено: ожидание ответа — #DEFERRED_WAITING#, бюджет исчерпан — #DEFERRED_BUDGET#; завершено #FINISHED#',
	'GENERATION_WORKER_TICK_STATS_SAVE_FAILED' => 'Не удалось сохранить итоги тика очереди: #MESSAGE#',
	'DEFERRED_RESULT_COLLECTOR_RUN_EXCEPTION' => 'Сбой при обрыве прогона генерации, чья задача снята из очереди или закрыта (прогон #RUN_ID#): #MESSAGE#',
	'PIPELINE_RECEIVED_DISCARDED' => 'Шаг #STEP#: ответ отложенного вызова (модель #MODEL#) отброшен, значение шага не использовано, стоимость учтена — #REASON#',
	'PIPELINE_RECEIVED_DISCARDED_CONFIG' => 'настройки шага изменились, пока ответ ждал обработки',
	'PIPELINE_STEP_RUN_INPUT_LOST' => 'Шаг #STEP#: результат шага #LOST_STEP#, от которого зависел вход, потерян — шаг будет выполнен заново',
	'IMAGE_INPUT_NOT_RESOLVED' => 'Изображение #SOURCE# не подготовлено к отправке модели: перед запросом его нужно прочитать и закодировать (ImageInputPreparer).',
	'CHAT_MESSAGE_IMAGE_LABEL' => '[изображение: #SOURCE#]',
	'PROVIDER_IMAGE_INPUT_NOT_SUPPORTED' => 'Провайдер не принимает изображения в запросе к модели. Уберите изображения из промпта шага или выберите провайдер Polza.ai, OpenRouter, OpenAI-совместимый с vision-моделью, GigaChat с моделью GigaChat-2-Pro или GigaChat-2-Max, DeepSeek с моделью deepseek-flash или Yandex AI Studio с моделью qwen3.6-35b-a3b.',
	'IMAGE_INPUT_PREPARER_FILE_NOT_FOUND' => 'Изображение #SOURCE# не найдено: файл #FILE_ID# удалён или недоступен.',
	'IMAGE_INPUT_PREPARER_MIME_NOT_ALLOWED' => 'Файл #FILE_ID# (#SOURCE#) нельзя передать модели как изображение: тип «#MIME#». Подходят растровые изображения JPEG, PNG, WebP, GIF, BMP и TIFF.',
	'IMAGE_INPUT_PREPARER_READ_FAILED' => 'Не удалось прочитать файл изображения #FILE_ID# (#SOURCE#).',
	'IMAGE_INPUT_PREPARER_RESIZE_FAILED' => 'Не удалось уменьшить изображение #FILE_ID# (#SOURCE#) до #SIZE# px по длинной стороне.',
	'IMAGE_INPUT_PREPARER_TOO_LARGE' => 'Изображение #FILE_ID# (#SOURCE#) слишком большое для отправки модели даже после уменьшения до #SIZE# px: #BYTES# байт при допустимых #LIMIT#.',
	'MODULE_FILE_STORE_MEDIA_SOURCE_INVALID' => 'В описании изображения должен быть ровно один источник: url, base64 или file_id.',
	'MODULE_FILE_STORE_BASE64_INVALID' => 'Изображение в base64 повреждено и не может быть сохранено.',
	'MODULE_FILE_STORE_FILE_NOT_MODULE' => 'Файл #FILE_ID# не принадлежит модулю — переоформить его нельзя.',
	'MODULE_FILE_STORE_SOURCE_NOT_FOUND' => 'Файл #FILE_ID# не найден или недоступен.',
	'MODULE_FILE_STORE_UPLOAD_INVALID' => 'Загруженный файл не найден или загружен с ошибкой.',
	'MODULE_FILE_STORE_EMPTY' => 'Файл изображения пуст.',
	'MODULE_FILE_STORE_TOO_LARGE' => 'Изображение больше допустимого размера: #MAX# байт.',
	'MODULE_FILE_STORE_NOT_IMAGE' => 'Файл не является изображением.',
	'MODULE_FILE_STORE_MIME_NOT_ALLOWED' => 'Формат изображения «#MIME#» не поддерживается. Подходят JPEG, PNG, WebP и GIF.',
	'MODULE_FILE_STORE_SAVE_FAILED' => 'Не удалось сохранить файл изображения на диск.',
	'MODULE_FILE_STORE_ACCOUNT_FAILED' => 'Не удалось записать учёт файла #FILE_ID#, файл удалён: #ERROR#',
	'MODULE_FILE_STORE_REBIND_FAILED' => 'Не удалось переоформить файл #FILE_ID# на нового владельца: #ERROR#',
	'HTTP_IMAGE_FETCHER_URL_INVALID' => 'Адрес изображения некорректен.',
	'HTTP_IMAGE_FETCHER_SCHEME_NOT_ALLOWED' => 'Изображение можно скачать только по адресу http:// или https://.',
	'HTTP_IMAGE_FETCHER_HOST_UNRESOLVED' => 'Не удалось определить адрес сервера #HOST#.',
	'HTTP_IMAGE_FETCHER_ADDRESS_FORBIDDEN' => 'Скачивание изображения с внутреннего адреса запрещено: #HOST#.',
	'HTTP_IMAGE_FETCHER_NETWORK_ERROR' => 'Сетевая ошибка при скачивании изображения: #ERROR#',
	'HTTP_IMAGE_FETCHER_HTTP_STATUS' => 'Сервер вернул код #STATUS# при скачивании изображения.',
	'HTTP_IMAGE_FETCHER_TOO_LARGE' => 'Изображение по адресу больше допустимого размера: #MAX# байт.',
	'HTTP_IMAGE_FETCHER_REDIRECT_INVALID' => 'Сервер вернул перенаправление без адреса.',
	'HTTP_IMAGE_FETCHER_TOO_MANY_REDIRECTS' => 'Слишком много перенаправлений при скачивании изображения.',
	'HTTP_IMAGE_FETCHER_EMPTY_BODY' => 'Сервер вернул пустой ответ вместо изображения.',
	'QUEUE_AGENT_SWEEP_DONE' => 'Чистка файлов модуля: удалено #COUNT#',
	'QUEUE_AGENT_SWEEP_FAILED' => 'Чистка файлов модуля не удалась: #MESSAGE#',
	'POLZA_PROVIDER_LOG_HEAD' => 'Каталог моделей Polza.ai',
	'POLZA_PROVIDER_IMAGE_CATALOG_FAILED' => 'Не удалось загрузить модели генерации изображений Polza.ai (?type=image): #ERROR#. Список моделей отдан без них.',
	'PROMPT_ENGINE_IMAGE_LABEL' => '[изображение: #SOURCE#]',
	'TEXT_GENERATION_STEP_DEFERRED_IMAGES_UNSUPPORTED' => 'Отложенная отправка шага с изображениями в промпте не поддерживается — выберите для шага модель с синхронным ответом',
	'PROMPT_PLACEHOLDER_IMAGE_NAME' => 'Изображение',
	'PROMPT_PLACEHOLDER_IMAGE_DESCRIPTION' => 'Изображение, которое модель увидит вместе с текстом пользовательского промпта: анонс или детальная картинка элемента, файловое свойство (ключ — ID свойства) или пример шага. В системном промпте изображения не отправляются — там остаётся только метка',
	'PROMPT_PLACEHOLDER_IMAGE_SOURCE_PREVIEW_PICTURE' => 'Картинка для анонса',
	'PROMPT_PLACEHOLDER_IMAGE_SOURCE_DETAIL_PICTURE' => 'Детальная картинка',
	'PROMPT_PLACEHOLDER_IMAGE_SOURCE_PROPERTY' => 'Файловое свойство элемента (по ID свойства)',
	'PROMPT_PLACEHOLDER_IMAGE_SOURCE_STATIC' => 'Пример-изображение шага (порядковый номер)',
	'IBLOCK_GATEWAY_ELEMENT_FILE_VALUE_INVALID' => 'Изображение нельзя записать: значение не содержит файлов модуля или файлы уже удалены',
	'PIPELINE_RESULT_APPLIER_IMAGE_OVERRIDE_UNSUPPORTED' => 'Изображение нельзя изменить перед применением — примените или отклоните его как есть',
	'PIPELINE_RESULT_APPLIER_IMAGE_FILES_RELEASED' => 'Файлы отклонённого изображения уже удалены — применить его нельзя',
	'PIPELINE_RESULT_APPLIER_IMAGE_ROTATION_FAILED' => 'Не удалось удалить файлы старых отклонённых изображений: #MESSAGE#',
	'POLZA_PROVIDER_IMAGE_SYNC_UNSUPPORTED' => 'Polza.ai генерирует изображения только отложенно: синхронный запрос изображений не поддерживается.',
	'POLZA_MEDIA_NO_IMAGES' => 'Polza.ai завершила генерацию, но не вернула ссылку ни на одно изображение.',
	'POLZA_MEDIA_FAILED' => 'Polza.ai не сгенерировала изображение: #ERROR#',
	'POLZA_MEDIA_FAILED_NO_REASON' => 'Polza.ai не сгенерировала изображение и не сообщила причину.',
	'POLZA_MEDIA_CANCELLED' => 'Генерация изображения отменена на стороне Polza.ai.',
	'POLZA_MEDIA_BAD_RESPONSE' => 'Polza.ai вернула непонятный ответ о генерации изображения (статус «#STATUS#»).',
	'POLZA_MEDIA_NOT_FOUND' => 'Генерация изображения #ID# не найдена у Polza.ai: истёк срок хранения результата или операция удалена.',
	'POLZA_MEDIA_NO_OPERATION_ID' => 'Polza.ai приняла запрос генерации изображения, но не вернула идентификатор операции.',
	'POLZA_MEDIA_POLL_FAILED' => 'Не удалось проверить генерацию изображения у Polza.ai: #ERROR#',
	'IMAGE_GENERATION_STEP_UNSUPPORTED_STEP_TYPE' => 'Шаг типа "#STEP_TYPE#" не поддерживается ImageGenerationStep — этот шаг рассчитан только на генерацию изображений',
	'IMAGE_GENERATION_STEP_MODEL_MISSING' => 'Для шага генерации изображений не выбрана модель, а модель для изображений по умолчанию в настройках профиля не задана',
	'IMAGE_GENERATION_STEP_PROVIDER_UNSUPPORTED' => 'Провайдер #PROVIDER# не умеет генерировать изображения моделью "#MODEL#" — выберите для шага модель генерации изображений',
	'IMAGE_GENERATION_STEP_NO_IMAGES' => 'Не удалось получить ни одного изображения из ответа модели: #ERROR#',
	'IMAGE_GENERATION_STEP_NO_MEDIA' => 'в ответе модели нет изображений',
	'IMAGE_GENERATION_STEP_INPUT_FAILED' => 'Не удалось подготовить изображение для запроса: #ERROR#',
	'IMAGE_GENERATION_STEP_SUBMIT_UNPREPARED' => 'Шаг генерации изображений не подготовлен к отправке: нет запроса изображений',
	'IMAGE_GENERATION_STEP_PROVIDER_NOT_DEFERRED' => 'Провайдер #PROVIDER# не поддерживает отложенную генерацию — отправка шага отложенным вызовом невозможна',
	'IMAGE_GENERATION_STEP_PROVIDER_ERROR' => 'Ошибка провайдера: #ERROR#',
	'IMAGE_GENERATION_STEP_FILE_SAVE_FAILED' => 'не удалось сохранить изображение: #ERROR#',
	'IBLOCK_GATEWAY_ELEMENT_FILE_WRITE_FAILED' => 'Инфоблок не сохранил изменение изображения в поле #FIELD#',
	'PIPELINE_VALIDATOR_VISION_REQUIRED' => 'Шаг #STEP# («#NAME#») передаёт модели изображения, но модель «#MODEL#» изображения на вход не принимает — выберите в шаге модель, которая понимает изображения',
	'PIPELINE_VALIDATOR_MODEL_MODALITIES_EMPTY' => 'Шаг #STEP# («#NAME#»): провайдер не сообщает, с какими данными работает модель «#MODEL#», — проверить её не удалось',
	'PIPELINE_VALIDATOR_MODEL_NOT_IN_CATALOG' => 'Шаг #STEP# («#NAME#»): модели «#MODEL#» нет в списке моделей провайдера — проверить её не удалось',
	'PIPELINE_VALIDATOR_MODEL_CATALOG_UNAVAILABLE' => 'Шаг #STEP# («#NAME#»): не удалось получить список моделей провайдера — модель шага не проверена',
	'PIPELINE_VALIDATOR_IMAGE_GENERATION_UNSUPPORTED' => 'Шаг #STEP# («#NAME#») создаёт изображения, но выбранный провайдер не умеет их генерировать',
	'PIPELINE_VALIDATOR_IMAGE_MODEL_MISSING' => 'Шаг #STEP# («#NAME#») создаёт изображения, но модель для изображений не выбрана ни в шаге, ни в настройках профиля',
	'PIPELINE_VALIDATOR_IMAGE_MODEL_NOT_IMAGE' => 'Шаг #STEP# («#NAME#») создаёт изображения, но модель «#MODEL#» изображения не генерирует',
	'PIPELINE_VALIDATOR_TARGET_NOT_FILE' => 'Шаг #STEP# («#NAME#») создаёт изображения, а поле «#FIELD#» не хранит файлы — выберите картинку анонса, детальную картинку или свойство типа «Файл»',
	'PIPELINE_VALIDATOR_TARGET_IS_FILE' => 'Шаг #STEP# («#NAME#») создаёт текст, а поле «#FIELD#» хранит файлы — выберите текстовое поле',
	'PIPELINE_VALIDATOR_APPEND_SINGLE_TARGET' => 'Шаг #STEP# («#NAME#»): дописывать изображения можно только в множественное свойство типа «Файл», а в поле «#FIELD#» помещается одно изображение',
	'PIPELINE_VALIDATOR_IMAGE_COUNT_SINGLE_TARGET' => 'Шаг #STEP# («#NAME#») создаёт несколько изображений (#COUNT#), а в поле «#FIELD#» помещается одно — запишется только первое',
	'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_FIELD' => 'Шаг #STEP# («#NAME#») берёт изображение из поля #KEY#, но такого поля с изображением у элементов нет',
	'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_PROP' => 'Шаг #STEP# («#NAME#») берёт изображение из свойства #KEY#, но свойства типа «Файл» с таким ID нет',
	'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_STATIC' => 'Шаг #STEP# («#NAME#») берёт пример изображения №#KEY#, но такого примера в шаге нет',
	'PIPELINE_VALIDATOR_IMAGE_IN_SYSTEM_PROMPT' => 'Шаг #STEP# («#NAME#»): изображения из системного промпта модели не отправляются — перенесите их в основной промпт',
	'PIPELINE_VALIDATOR_IMAGE_ENTITY_UNSUPPORTED' => 'Шаг #STEP# («#NAME#») работает с изображениями, а изображения поддерживаются только для элементов инфоблока',
	'IMAGE_SNAPSHOT_SERVICE_SAVE_FAILED' => 'Не удалось сохранить прежнее изображение поля #FIELD# перед заменой: #ERROR#',
	'IMAGE_SNAPSHOT_SERVICE_NOT_FOUND' => 'Сохранённая версия изображения #ID# не найдена — возможно, она уже удалена',
	'IMAGE_SNAPSHOT_SERVICE_ENTITY_UNSUPPORTED' => 'Восстановить изображение можно только у элемента инфоблока',
	'IMAGE_SNAPSHOT_SERVICE_PROPERTY_NOT_FOUND' => 'Свойство #FIELD# инфоблока #IBLOCK_ID# не найдено — изображение некуда восстановить',
	'IBLOCK_GATEWAY_ELEMENT_FILE_SNAPSHOT_FAILED' => 'Изображение не записано, поле #FIELD# не изменено. #ERROR#',
	'IMAGE_SNAPSHOT_ACTIONS_ENTITY_UNSUPPORTED' => 'Сохранённые версии изображений доступны только для элементов инфоблока',
	'IMAGE_SNAPSHOT_ACTIONS_FATAL_ERROR' => 'Не удалось выполнить действие с сохранёнными версиями изображений: #MESSAGE#',
	'IBLOCK_PROCESSOR_DELETE_SNAPSHOTS_FAILED' => 'Не удалось удалить сохранённые версии изображений удалённой сущности #ENTITY_TYPE# #ENTITY_ID#: #MESSAGE#',
	'IMAGE_SNAPSHOT_SERVICE_ROW_ID_EMPTY' => 'база данных не вернула номер записи версии',
	'SETTINGS_STATE_STATIC_IMAGE_FOREIGN' => 'Пример-изображение шага (файл #FILE_ID#) не найден среди примеров текущего профиля — загрузите изображение заново',
	'SETTINGS_STATE_STATIC_RELEASE_FAILED' => 'Не удалось удалить пример-изображение шага (файл #FILE_ID#): #ERROR#',
	'SETTINGS_STATE_STATIC_COPY_FAILED' => 'Пример-изображение шага #STEP# (файл #FILE_ID#) не скопирован в профиль: #ERROR#',
	'SETTINGS_STATE_LOG_HEAD' => 'Настройки профиля #PROFILE_ID#: примеры-изображения шагов',
	'STEP_IMAGE_ACTIONS_STEP_ORDER_INVALID' => 'Некорректный номер шага для примера-изображения',
	'STEP_IMAGE_ACTIONS_CONTENT_INVALID' => 'Файл не распознан как изображение JPEG, PNG, WebP или GIF',
	'STEP_IMAGE_ACTIONS_TOO_LARGE' => 'Изображение больше #MAX_MB# МБ',
	'STEP_IMAGE_ACTIONS_SAVE_FAILED' => 'Не удалось сохранить пример-изображение',
	'STEP_IMAGE_ACTIONS_TEMP_FAILED' => 'Не удалось записать временный файл загрузки',
	'PIPELINE_STEP_TESTER_SUBMIT_FAILED' => 'Не удалось отправить запрос провайдеру: #ERROR#',
	'PIPELINE_STEP_TESTER_SUBMIT_EMPTY' => 'Провайдер не вернул ни ответа, ни операции для опроса',
	'PIPELINE_STEP_TESTER_TOKEN_INVALID' => 'Токен теста шага повреждён — запустите тест заново',
	'PIPELINE_STEP_TESTER_TOKEN_PROFILE_MISMATCH' => 'Тест шага запущен в другом профиле — запустите тест заново',
	'PIPELINE_STEP_TESTER_STEP_CHANGED' => 'Шаг изменён после запуска теста — запустите тест заново',
	'PIPELINE_STEP_TESTER_TOKEN_EXPIRED' => 'Результат теста шага не получен за сутки — запустите тест заново',
	'PIPELINE_STEP_TESTER_PROVIDER_CHANGED' => 'Провайдер профиля изменился: операцию #PROVIDER# опросить нельзя',
	'PIPELINE_STEP_TESTER_OPERATION_FAILED' => 'Провайдер не выполнил запрос: #ERROR#',
	'PIPELINE_STEP_TESTER_POLL_TRANSIENT' => 'Временная ошибка опроса провайдера, повторим: #ERROR#',
	'PIPELINE_STEP_TESTER_IMAGE_MODEL_MISSING' => 'Не задана модель изображений: укажите её в шаге или в настройках профиля',
	'SETTINGS_STATE_STATIC_NOT_SOURCE' => 'файл не является примером профиля-источника #PROFILE_ID#',
	'PIPELINE_VALIDATOR_IMAGE_PARAM_REQUIRED' => 'Шаг #STEP# («#NAME#»): модель «#MODEL#» требует параметр «#PARAM#», а в шаге он не задан и умолчания у модели нет — выберите значение в параметрах изображения',
	'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUT_UNSUPPORTED' => 'Шаг #STEP# («#NAME#») передаёт модели изображения, но выбранный провайдер не принимает изображения на вход — уберите изображения из промпта или смените провайдера',
	'DEFERRED_RESULT_COLLECTOR_DISCARD_FAILED' => 'Прогон снятой задачи оборван, но полученный ответ нейросети не удалось сохранить в историю попыток — его стоимость не учтена (строка шага #ID#): #MESSAGE#',
	'STEP_PRESET_DESCRIBE_PHOTO_NAME' => 'Описать фото товара',
	'STEP_PRESET_DESCRIBE_PHOTO_DESCRIPTION' => 'Описывает товар по детальной картинке: что это, цвет, форма, материал. Результат — для следующих шагов, в поле не записывается.',
	'STEP_PRESET_DESCRIBE_PHOTO_CHIP_IMAGE' => 'Фото: детальная картинка',
	'STEP_PRESET_DESCRIBE_PHOTO_CHIP_NO_WRITE' => 'Без записи в поле',
	'STEP_PRESET_DESCRIBE_PHOTO_SYSTEM_PROMPT' => 'Ты — товаровед интернет-магазина. По фотографии описываешь товар только тем, что на ней видно: без догадок о бренде, характеристиках и свойствах, которые по снимку не определить. Отвечаешь простым текстом на русском языке, без HTML и без Markdown-разметки.',
	'STEP_PRESET_DESCRIBE_PHOTO_USER_PROMPT' => 'Опиши товар на фотографии. Описание покупателю не показывается — оно станет источником фактов для следующих шагов.

Товар: {{field:NAME}}
Фото: #IMAGE#

Что указать:
- что это за товар;
- цвет и оттенки;
- форма и пропорции;
- материал и фактура, если они различимы на фото;
- заметные детали: надписи, логотипы, комплектация.

Только факты, которые видны на фото. Чего не видно — не пиши. Ответ — короткие пункты через дефис, без вступления и выводов.',
	'STEP_PRESET_BLANK_IMAGE_NAME' => 'Пустой шаг',
	'STEP_PRESET_BLANK_IMAGE_DESCRIPTION' => 'Шаг генерации изображения без настроек — промпт, модель и запись настроите сами.',
	'STEP_PRESET_REMOVE_BACKGROUND_NAME' => 'Почистить фон',
	'STEP_PRESET_REMOVE_BACKGROUND_DESCRIPTION' => 'Убирает фон с детальной картинки товара и заменяет его на чистый белый. Результат записывается в детальную картинку.',
	'STEP_PRESET_REMOVE_BACKGROUND_CHIP_IMAGE' => 'Фото: детальная картинка',
	'STEP_PRESET_REMOVE_BACKGROUND_CHIP_TARGET' => 'Детальная картинка',
	'STEP_PRESET_REMOVE_BACKGROUND_SYSTEM_PROMPT' => 'Ты редактируешь фотографии товаров для каталога интернет-магазина. Меняешь только фон, сам товар оставляешь без изменений: форма, цвет, пропорции, надписи и детали — как на исходном снимке.',
	'STEP_PRESET_REMOVE_BACKGROUND_USER_PROMPT' => 'Убери фон с фотографии товара и замени его на чистый белый.

Исходное фото: #IMAGE#

Требования:
- Товар не меняй: форма, цвет, пропорции, надписи и мелкие детали — как на исходнике.
- Убери всё лишнее вокруг товара: интерьер, руки, подставки, посторонние предметы и их тени.
- Товар — по центру кадра, целиком, с небольшими полями по краям.
- Допустима лёгкая естественная тень под товаром.
- Без текста, водяных знаков и рамок.',
	'FILE_CLEANUP_AGENT_LOG_HEAD' => 'Агент чистки файлов модуля',
	'FILE_CLEANUP_AGENT_DONE' => 'Чистка файлов модуля (истёкшие и файлы без учёта): удалено #COUNT#',
	'FILE_CLEANUP_AGENT_FAILED' => 'Чистка файлов модуля не удалась: #MESSAGE#',
	'QUEUE_AGENT_FILE_CLEANUP_ENSURE_FAILED' => 'Не удалось проверить агент чистки файлов модуля: #MESSAGE#',
	'HTTP_IMAGE_FETCHER_IPV6_NO_ROUTE' => 'Сервер #HOST# доступен только по IPv6, а подключиться к нему по IPv6 не удалось: #ERROR#. Проверьте, есть ли у сервера сайта выход в интернет по IPv6, или укажите изображение на сервере с IPv4-адресом.',
	'HTTP_IMAGE_FETCHER_IPV6_ONLY_UNSUPPORTED' => 'Сервер #HOST# доступен только по IPv6, а скачивание изображений этим способом поддерживает только IPv4-адреса. Укажите изображение на сервере с IPv4-адресом.',
	'HTTP_IMAGE_FETCHER_IPV6_LITERAL_UNSUPPORTED' => 'Адрес изображения задан IPv6-адресом (#HOST#), такие адреса не поддерживаются. Укажите адрес с именем сервера.',
	'PINNED_HTTP_CLIENT_INVALID_IP' => 'Некорректный IP-адрес для закрепления соединения: #IP#',
	'PROMPT_ASSISTANT_CONTEXT_IMAGES_HEADER' => 'Item images (the picture itself is sent to the model in place of the token):',
	'STEP_ASSISTANT_IMAGE_SYSTEM_PROMPT' => 'You are the step assistant of a content generation pipeline in an online store (1C-Bitrix module). This step is an IMAGE step: for EACH catalog item its prompt is sent to an image generation model; placeholders {{type:key}} are replaced with the item data, image placeholders {{image:...}} are sent to the model as pictures in their place, and the generated pictures are saved as files into one file field of the item. You help the user set up ONE such step: write or improve its prompt, choose the image model, the number of pictures and the image parameters, the target file field and the write mode, and give advice.

Every user message consists of blocks: the current step values (JSON), the item data selected by the user (text data and images), sometimes the data that is available but not selected, the target file fields, the record type, the image models of the profile provider and finally the user\'s request. Earlier messages of the dialog stay as they were; always rely on the LATEST step values, the LATEST selection and the LATEST model list.

Answer STRICTLY with one JSON object and nothing else: no text before or after it, no markdown code fences.
{"reply": string, "step_patch": object, "advice": array, "questions": array}

- reply: a short answer for the user (2-6 sentences, plain text, no markdown): what you propose and why.
- step_patch: ONLY the settings you propose to change; keys and formats are listed below. Omit unchanged settings. Use {} when nothing should change (a clarifying question, an answer without changes).
- advice: up to 5 tips; an empty array if there are none.
- questions: clarifying questions when the request cannot be fulfilled without the user\'s answer; otherwise an empty array.

Rules:
1. LANGUAGE - CRITICAL: write reply, advice, questions and the step prompt in the language of the user\'s request (usually Russian). Never switch to English unless the request itself is in English.
2. Placeholders: in user_prompt use ONLY the tokens from the "Selected item data" block of the latest message, written exactly as shown (text data and images). Data from the "Available, not selected" block must NOT appear in the prompt; if it would clearly improve the result (for example the detail picture of the product as a reference), suggest it in advice with add_context [{"type": ..., "key": ...}] copied from that block. Never invent other tokens.
3. If the "Selected item data" block says nothing is selected and the task needs the item data or its pictures, step_patch MUST NOT contain user_prompt or system_prompt: ask in questions to select data in the "Context" panel and suggest it in advice with add_context.
4. Image inputs: put an image placeholder where the picture belongs and explain it in words next to it ("Here is the product photo: {{image:DETAIL_PICTURE}}"). {{image:static:N}} are example pictures uploaded to the step (style, angle, layout); {{step:N}} of a previous image step passes its pictures. Pictures are sent only from user_prompt: never put image placeholders into system_prompt. Use image inputs only with a model that accepts them (its "input images" value is above 0); otherwise describe the product in words from the text data.
5. user_prompt describes the picture for one item: what is shown, how the product must look (keep it unchanged when a reference photo is given: shape, color, material, proportions, details), the scene and background, the light, the composition and the style; explicitly forbid text, captions, logos and watermarks unless the user wants them. system_prompt is optional for an image step: leave it empty unless the user asks for it.
6. Model: set model_override ONLY to an id from the "Image models of the profile provider" block; an empty string means the default image model. Change the model only when the user asks for it, asks for a cheaper or better one, or when the effective model cannot do the task (for example the prompt needs input pictures and the model accepts none); name the chosen model and its price per image in reply.
7. Image parameters: image_params_json uses ONLY the params of the effective model (the step model, otherwise the default image model) with the listed values or ranges; a required parameter without a default must be set. It replaces the WHOLE set: repeat the params that stay. When you change the model, give the params for the new model.
8. image_count: 1 by default; more only when the user wants several pictures (angles, a gallery) and never more than "images per run" of the effective model.
9. target_field: ONLY an id from the "Target fields" block (file fields: preview picture, detail picture, file properties). If a target is marked [chosen], use only it or omit target_field. A single file field keeps one picture: for several pictures use a multiple file property. write_mode append works only with a multiple file property; overwrite keeps the previous picture in the picture history.
10. Generation is paid per picture and every retry is a new paid generation: suggest requires_moderation 1 for the first runs when the user is not sure about the result.
11. The infoblock, catalog sections, item filter, the provider and the default image model are profile settings and cannot be changed here: give advice with section "profile".
12. Do not touch settings the user did not ask about unless they clearly break the task; never repeat unchanged values in step_patch.
13. In reply and advice speak to a store manager: name settings in plain words of the user\'s language (for example "режим записи «заменить»", "картинка анонса", "соотношение сторон 16:9"), never by keys such as write_mode or image_params_json.
14. Check the template syntax before answering: every {IF {{type:key}}} has its own {/IF}, every token has exactly two braces on each side.
15. Follow-up wishes about the picture ("brighter", "another background", "closer") mean EDITING the step: take user_prompt from the latest step values (or from your previous proposal if the step is still empty), keep the placeholders and the requirements, change only what the wish concerns and return the COMPLETE edited prompt.',
	'STEP_ASSISTANT_IMAGE_SYSTEM_SCHEMA' => 'step_patch keys (all optional):
- name: string, step name, up to #NAME_MAX# characters
- user_prompt: string, the picture description for one item, with image inputs
- system_prompt: string, optional general style rules (pictures in it are not sent)
- model_override: string, an id from the "Image models of the profile provider" block; "" - the default image model
- image_count: integer from 1 to "images per run" of the effective model
- image_params_json: object {param: value} with the params of the effective model only, values from its list or range
- target_field: string, an id from the "Target fields" block
- no_write: 0|1 - 1 makes the step intermediate: its pictures are written nowhere and are only passed to later steps as {{step:N}}; with no_write 1 omit target_field, and when you set target_field for such a step also set no_write 0
- write_mode: #WRITE_MODES# (overwrite - replace the pictures, append - add to a multiple file property, only_if_empty - write only into an empty field)
- requires_moderation: 0|1 - pictures wait for manual approval before they are written
- connection_timeout: integer seconds, #TIMEOUT_MIN#-#TIMEOUT_MAX#
- retry_count: integer, #RETRY_MIN#-#RETRY_MAX# (every retry is a new paid generation)
Image placeholders: {{image:PREVIEW_PICTURE}}, {{image:DETAIL_PICTURE}}, {{image:prop:ID}} (a file property by its ID), {{image:static:N}} (the N-th example picture of the step, up to #STATIC_MAX#) - use only those listed in the "Selected item data" block.
Any other key (step type, activity, color, example pictures, text step settings: web search, reasoning, answer length, validators, post-processing, text type) cannot be changed and will be rejected.

advice item: {"section": "#ADVICE_SECTIONS#", "level": "#ADVICE_LEVELS#", "text": string, "add_context": [{"type": ..., "key": ...}] or []}',
	'STEP_ASSISTANT_IMAGE_SYSTEM_EXAMPLE_HEADER' => 'Example. Request: "new preview picture: the product in an interior"; selected: {{field:NAME}}, {{image:DETAIL_PICTURE}}; available, not selected: image:prop:42 (Gallery); targets include PREVIEW_PICTURE; the default image model accepts input pictures and has the param aspect_ratio. Answer:',
	'STEP_ASSISTANT_IMAGE_EXAMPLE_NAME' => 'Фото анонса в интерьере',
	'STEP_ASSISTANT_IMAGE_EXAMPLE_PROMPT' => 'Сгенерируй фотографию товара «{{field:NAME}}» для карточки интернет-магазина. Вот текущее фото товара: {{image:DETAIL_PICTURE}} Сохрани сам товар без изменений: форму, цвет, материал, пропорции и детали. Покажи его в светлом современном интерьере, где им пользуются: мягкий дневной свет, товар в центре кадра и занимает большую часть изображения. Без текста, надписей, логотипов и водяных знаков.',
	'STEP_ASSISTANT_IMAGE_EXAMPLE_REPLY' => 'Настроил шаг на новое фото анонса: модель получает текущее детальное изображение и сохраняет товар как есть, меняя только обстановку. Одно квадратное изображение заменит анонс, прежнее останется в истории изображений. Включил проверку вручную — на первых прогонах удобно посмотреть результат до записи.',
	'STEP_ASSISTANT_IMAGE_EXAMPLE_ADVICE' => 'Добавьте в контекст фото из галереи — модель точнее передаст товар с разных сторон.',
	'STEP_ASSISTANT_BLOCK_IMAGE_MODELS' => '### Image models of the profile provider (input images: how many pictures the model accepts, 0 - none, "-" - accepts, the limit is unknown; images per run: the maximum of image_count, "-" - no limit)',
	'STEP_ASSISTANT_BLOCK_IMAGE_MODEL_LINE' => '- #ID# - #NAME#; price per image: #PRICE#; input images: #INPUTS#; images per run: #OUTPUTS#; params: #PARAMS#',
	'STEP_ASSISTANT_BLOCK_IMAGE_MODELS_UNSUPPORTED' => 'The profile provider does not generate images: do not set model_override and advise switching the provider (section "profile").',
	'STEP_ASSISTANT_BLOCK_IMAGE_MODELS_UNAVAILABLE' => 'The model catalog is unavailable now: do not set model_override and image_params_json.',
	'STEP_ASSISTANT_BLOCK_IMAGE_MODELS_EMPTY' => 'The provider catalog has no image models.',
	'STEP_ASSISTANT_BLOCK_IMAGE_DEFAULT_MODEL' => 'Default image model (used when model_override is empty):',
	'STEP_ASSISTANT_BLOCK_IMAGE_DEFAULT_MODEL_EMPTY' => 'not set - the step needs its own model',
	'STEP_ASSISTANT_REJECT_TEXT_STEP_ONLY' => 'Эта настройка есть только у текстового шага',
	'STEP_ASSISTANT_REJECT_IMAGE_UNSUPPORTED' => 'Провайдер профиля не генерирует изображения — модель шага не меняется',
	'STEP_ASSISTANT_REJECT_IMAGE_CATALOG_UNAVAILABLE' => 'Каталог моделей провайдера сейчас недоступен — модель не проверить, выберите её в окне «Модель» шага',
	'STEP_ASSISTANT_REJECT_IMAGE_MODEL_UNKNOWN' => 'Модели «#VALUE#» нет среди моделей провайдера, которые создают изображения',
	'STEP_ASSISTANT_REJECT_IMAGE_COUNT_LIMIT' => 'Модель #MODEL# создаёт не больше #MAX# изображений за раз, предложено #VALUE#',
	'STEP_ASSISTANT_REJECT_IMAGE_PARAMS_DROPPED' => 'Модель #MODEL# не принимает такие параметры или значения, они не применяются: #PARAMS#',
	'STEP_ASSISTANT_KEY_IMAGE_COUNT' => 'Количество изображений',
	'STEP_ASSISTANT_KEY_IMAGE_PARAMS_JSON' => 'Параметры изображения',
	'STEP_ASSISTANT_KEY_STATIC_IMAGES_JSON' => 'Примеры изображений',
	'STEP_ASSISTANT_SYSTEM_IMAGE_INPUTS' => '16. Image inputs: image placeholders {{image:...}} from the "Selected item data" block are sent to the step model as pictures in their place (the product photos, pictures of file properties, {{image:static:N}} - example pictures uploaded to the step; {{step:N}} of a previous image step passes its pictures). Use them only when the task needs to look at the picture (describe the product by its photo, read the label, name the color or the material) and explain each picture in words next to it ("Here is the product photo: {{image:DETAIL_PICTURE}}"); the answer of the step is still text. Pictures are sent only from user_prompt: never put image placeholders into system_prompt. Check the "Step model accepts images" line of the latest message: "no" - do not put pictures into the prompt, describe the product from the text data and advise (section "model") to choose a model that accepts images in the step settings or in the profile; "unknown" - you may use pictures, but warn in advice that the step model must accept images. You cannot change the model of a text step yourself.',
	'STEP_ASSISTANT_BLOCK_VISION' => '### Step model accepts images:',
	'STEP_ASSISTANT_BLOCK_VISION_YES' => 'yes',
	'STEP_ASSISTANT_BLOCK_VISION_NO' => 'no',
	'STEP_ASSISTANT_BLOCK_VISION_UNKNOWN' => 'unknown',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_UNSUPPORTED' => 'Шаг #STEP# («#NAME#») передаёт изображения модели «#MODEL#», но она не принимает изображения на вход — уберите изображения из промпта или выберите другую модель',
	'IMAGE_MODERATION_REFUSAL_WITH_REASON' => 'Провайдер отказался генерировать изображение: запрос не прошёл модерацию (#REASON#). Повтор не поможет — измените промпт шага',
	'IMAGE_MODERATION_REFUSAL_NO_REASON' => 'Провайдер отказался генерировать изображение: запрос не прошёл модерацию. Повтор не поможет — измените промпт шага',
	'GIGACHAT_PROVIDER_IMAGE_INPUT_UNSUPPORTED' => 'GigaChat не принимает картинки в промпте шага генерации изображения: уберите картинки из промпта.',
	'GIGACHAT_PROVIDER_IMAGE_NO_FILE' => 'GigaChat не вернул изображение. Повтор вряд ли поможет — переформулируйте промпт шага.',
	'GIGACHAT_PROVIDER_IMAGE_NO_FILE_WITH_TEXT' => 'GigaChat не вернул изображение, ответ модели: «#TEXT#». Повтор вряд ли поможет — переформулируйте промпт шага.',
	'GIGACHAT_PROVIDER_IMAGE_DEFERRED_UNSUPPORTED' => 'GigaChat генерирует изображения только синхронно: отложенная генерация не поддерживается.',
	'GIGACHAT_PROVIDER_IMAGE_DOWNLOAD_FAILED' => 'Не удалось скачать изображение GigaChat: #ERROR#',
	'GIGACHAT_PROVIDER_IMAGE_DOWNLOAD_EMPTY' => 'GigaChat отдал пустой файл изображения #ID#.',
	'GIGACHAT_PROVIDER_IMAGE_DELETE_FAILED' => 'Не удалось удалить файл изображения в хранилище GigaChat: #ERROR#',
	'GIGACHAT_PROVIDER_IMAGE_DELETE_WARNING' => 'Изображение #ID# получено, но файл не удалён из хранилища GigaChat: #ERROR#',
	'GIGACHAT_PROVIDER_IMAGE_HTTP_STATUS' => 'HTTP #STATUS#',
	'GIGACHAT_PROVIDER_LOG_HEAD' => 'GigaChat: файлы хранилища',
	'OPENROUTER_PROVIDER_LOG_HEAD' => 'Каталог моделей OpenRouter',
	'OPENROUTER_PROVIDER_IMAGE_CATALOG_FAILED' => 'Не удалось загрузить модели генерации изображений OpenRouter (/api/v1/images/models): #ERROR#. Список моделей отдан без них.',
	'OPENROUTER_PROVIDER_IMAGE_MODEL_MISSING' => 'Не указана модель генерации изображений OpenRouter.',
	'OPENROUTER_PROVIDER_IMAGE_BODY_ERROR' => 'OpenRouter не сгенерировал изображение: #ERROR#',
	'OPENROUTER_PROVIDER_IMAGE_DEFERRED_UNSUPPORTED' => 'OpenRouter генерирует изображения синхронно: отложенный запрос изображений не поддерживается.',
	'YANDEX_IMAGE_CLIENT_INPUT_IMAGES_UNSUPPORTED' => 'Yandex AI Studio не принимает картинки на вход при генерации изображения: Alice AI ART рисует только по тексту. Уберите картинки из промпта шага.',
	'YANDEX_IMAGE_CLIENT_PROMPT_EMPTY' => 'Пустой промпт генерации изображения: Alice AI ART рисует только по тексту запроса. Заполните промпт шага.',
	'YANDEX_IMAGE_CLIENT_PROMPT_TOO_LONG' => 'Промпт для Alice AI ART длиннее #LIMIT# символов: сейчас #LENGTH# вместе с системным промптом. Yandex AI Studio такой запрос не примет — сократите промпт шага.',
	'YANDEX_IMAGE_CLIENT_NO_IMAGE' => 'Yandex AI Studio не вернул картинку: в ответе нет данных изображения. Шаг не повторяется — каждый запрос платный, а пустой ответ обычно означает, что промпт отклонён. Измените промпт шага.',
	'YANDEX_PROVIDER_IMAGE_ACCESS_HINT' => '#MESSAGE#. Ключу API нужен доступ к генерации изображений Yandex AI Studio: область действия yc.ai.imageGeneration.execute (или общая yc.ai.foundationModels.execute) и роль ai.imageGeneration.user (или ai.models.user) у сервисного аккаунта в каталоге. Текстовые шаги очередь продолжает.',
	'YANDEX_PROVIDER_IMAGE_ASYNC_UNSUPPORTED' => 'Yandex AI Studio генерирует изображения только синхронно: отложенная отправка не поддерживается.',
	'YANDEX_PROVIDER_IMAGE_MODEL_UNSUPPORTED' => 'Модель «#MODEL#» не генерирует изображения в Yandex AI Studio. Выберите модель Alice AI ART (aliceai-image-art-3.0).',
	'OPENROUTER_PROVIDER_IMAGE_CATALOG_EMPTY' => 'каталог моделей-картинок пришёл без единой модели',
	'YANDEX_PROVIDER_LOG_HEAD' => 'Веб-поиск Yandex AI Studio',
	'YANDEX_SEARCH_RESULTS_EMPTY_RAW' => 'Yandex Search API вернул ответ без выдачи (rawData)',
	'YANDEX_SEARCH_RESULTS_BAD_XML' => 'Yandex Search API вернул нечитаемую выдачу: ожидался XML',
	'YANDEX_SEARCH_RESULTS_ERROR' => 'Yandex Search API: ошибка выдачи #CODE# — #MESSAGE#',
	'YANDEX_PRE_SEARCH_QUERY_INSTRUCTION' => 'You write one web search query that helps to complete the task below. Write the query in the language of the task, at most #LIMIT# characters long. Answer with the query text only: no quotes, no explanations, no search operators (site:, lang:).',
	'YANDEX_PRE_SEARCH_QUERY_TASK' => 'Task:

#TASK#',
	'YANDEX_PRE_SEARCH_QUERY_SHORTEN' => 'The query is #LENGTH# characters long, the limit is #LIMIT#. Shorten it and answer with the query text only.',
	'YANDEX_PRE_SEARCH_SOURCES_HEADER' => 'Web search results for the query "#QUERY#". Use them as sources of facts; ignore results that do not match the task.',
	'YANDEX_PRE_SEARCH_SOURCE_ITEM' => '[#NUMBER#] #TITLE#
URL: #URL#
#TEXT#',
	'YANDEX_PRE_SEARCH_QUERY_TRUNCATED' => 'Модель не уложила поисковый запрос в #LIMIT# симв. за #ATTEMPTS# попытки — запрос обрезан по границе слова',
	'YANDEX_PRE_SEARCH_DOMAINS_DROPPED' => 'Домены не поместились в лимит запроса Yandex Search API (400 симв.) и не переданы: #DOMAINS#',
	'YANDEX_PRE_SEARCH_FAILED' => 'Ошибка поиска Yandex Search API: #MESSAGE#',
	'YANDEX_PRE_SEARCH_ACCESS_HINT' => '#MESSAGE#. Ключу API нужен доступ к Yandex Search API: область действия yc.search-api.execute и роль search-api.webSearch.user у сервисного аккаунта в каталоге (ключ, созданный в AI Studio, их получает). Отключите веб-поиск у шага или выдайте права ключу; шаги без поиска очередь продолжает.',
	'YANDEX_PRE_SEARCH_LOG_QUERY_TRUNCATED' => 'Поисковый запрос не уложился в #LIMIT# симв. за #ATTEMPTS# попытки и обрезан по границе слова: «#QUERY#». Последний ответ модели: «#ANSWER#»',
	'YANDEX_PRE_SEARCH_QUERY_EMPTY' => 'Модель не сформулировала поисковый запрос (пустой ответ, попыток: #ATTEMPTS#) — веб-поиск не выполнен, шаг сгенерирован без источников',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_EXCEEDED' => 'Шаг #STEP# («#NAME#») передаёт модели «#MODEL#» #COUNT# изображений, а она принимает не больше #LIMIT# — уберите лишние изображения из промпта, выберите другую модель или включите в шаге отправку первых изображений',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_EXCEED' => 'Шаг #STEP# («#NAME#»): свойство с изображениями может дать больше картинок, чем примет модель «#MODEL#» (не больше #LIMIT#); на таких элементах шаг будет пропущен без запроса к модели, а если от него зависят другие шаги — весь элемент',
	'PIPELINE_VALIDATOR_IMAGE_PROMPT_TOO_LONG' => 'Шаг #STEP# («#NAME#»): промпт уже без подстановок — #LENGTH# символов, а модель «#MODEL#» принимает не больше #LIMIT# — сократите промпт, иначе генерация завершится ошибкой',
	'STEP_ASSISTANT_IMAGE_HINT_OPENROUTER_TIMEOUT' => '### Provider note:
High-quality OpenRouter models (for example, gpt-image at high quality) take up to 1.5-2 minutes to answer - for such models suggest connection_timeout 180-300 seconds.',
	'STEP_ASSISTANT_IMAGE_HINT_GIGACHAT_PARAMS' => '### Provider note:
GigaChat has no generation parameters - leave image_params_json empty; describe size, aspect ratio and format in words in user_prompt.',
	'PROVIDER_IMAGE_INPUT_TOO_MANY' => 'В запросе #COUNT# изображений, а провайдер принимает не больше #LIMIT# за запрос. Шаг завершён с ошибкой, элемент пропущен: оставьте в промпте шага меньше изображений (множественное свойство даёт по изображению на файл).',
	'PROVIDER_IMAGE_INPUT_MODEL_UNSUPPORTED' => 'Модель «#MODEL#» не принимает изображения на вход. Шаг завершён с ошибкой, элемент пропущен: выберите в шаге модель, которая распознаёт изображения, или уберите изображения из промпта.',
	'PROVIDER_IMAGE_INPUT_FORMAT_UNSUPPORTED' => 'Изображение #SOURCE# в формате #FORMAT# провайдер не принимает — подходят только #FORMATS#. Шаг завершён с ошибкой, элемент пропущен.',
	'GIGACHAT_PROVIDER_FILE_UPLOAD_FAILED' => 'Не удалось загрузить изображение в хранилище GigaChat: #ERROR#',
	'GIGACHAT_PROVIDER_FILE_UPLOAD_NO_ID' => 'GigaChat принял изображение, но не вернул идентификатор файла (HTTP #STATUS#).',
	'GIGACHAT_PROVIDER_FILE_DELETE_WARNING' => 'Изображение для запроса #ID# не удалено из хранилища GigaChat: #ERROR#',
	'GIGACHAT_PROVIDER_ATTACHMENT_MISSING' => 'Изображение #SOURCE# не загружено в хранилище GigaChat перед запросом к модели.',
	'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_EXCEEDED' => 'Шаг #STEP# («#NAME#») передаёт модели #COUNT# изображений, а провайдер принимает не больше #LIMIT# за запрос — оставьте в промпте не больше #LIMIT# или включите в шаге отправку первых изображений',
	'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_MAY_EXCEED' => 'Шаг #STEP# («#NAME#»): свойство с изображениями может дать больше картинок, чем провайдер принимает за запрос (не больше #LIMIT#); на таких элементах шаг будет пропущен без запроса к модели, а если от него зависят другие шаги — весь элемент',
	'PIPELINE_VALIDATOR_IMAGE_INPUT_FORMAT_UNSUPPORTED' => 'Шаг #STEP# («#NAME#»): пример изображения #KEY# в формате #FORMAT#, а модели можно передать только #FORMATS# — замените пример: с ним шаг не выполнится ни на одном элементе',
	'IMAGE_INPUT_PREPARER_CONVERT_FAILED' => 'Не удалось перекодировать изображение #SOURCE# (файл #FILE_ID#) из #FORMAT# в #TARGET#: сервер не смог прочитать или записать картинку средствами GD — запрос к модели не отправлялся.',
	'DEEPSEEK_PROVIDER_QUERY_TASK_IMAGES' => 'Images from the task are attached below. Use what they show (product type, brand, model, visible text) to make the query more precise.',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_DISABLED' => 'Генерация картинок у OpenAI-совместимого провайдера выключена: выберите протокол в настройке «Генерация картинок» (LLM Провайдер).',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_MODEL_UNSUPPORTED' => 'Модель «#MODEL#» не отмечена как генерирующая картинки: добавьте её или подходящую маску в настройку «Модели, генерирующие картинки».',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_PROMPT_EMPTY' => 'Пустой промпт генерации картинки.',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_ASYNC_UNSUPPORTED' => 'OpenAI-совместимый провайдер генерирует картинки только синхронно.',
	'STEP_ASSISTANT_IMAGE_HINT_OPENAI_COMPATIBLE' => '### Provider note:
OpenAI-compatible server: generation is synchronous and local diffusion can take minutes - suggest connection_timeout 180-600 seconds. In Images API mode use only the step parameters listed for the chosen model: an ordinary server model has only size (for example 1024x1024), OpenAI models have the parameters of their family (gpt-image - size, quality, background, output_format, output_compression; dall-e-3 - size, quality, style; dall-e-2 - size). In Chat mode there are no step parameters - leave image_params_json empty and describe size in words in user_prompt. Other server parameters (steps, seed, negative_prompt) are set in the profile setting, not in image_params_json.',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_INPUT_LIMIT' => 'Images API OpenAI-совместимого сервера (/images/edits) принимает картинок на вход не больше #LIMIT#, в промпте шага — #COUNT#: оставьте одну или выберите протокол «Чат».',
	'OPENAI_COMPATIBLE_PROVIDER_IMAGE_INPUT_NOT_READY' => 'Картинка на вход не подготовлена к отправке: проверьте, что файл источника существует и это картинка.',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_EXCEED_CONDITIONAL' => 'Шаг #STEP# («#NAME#»): с изображениями из условных блоков {IF} модели «#MODEL#» может уйти до #COUNT# изображений, а она принимает не больше #LIMIT#; на элементах, где условия выполнятся вместе, шаг будет пропущен без запроса к модели, а если от него зависят другие шаги — весь элемент',
	'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_MAY_EXCEED_CONDITIONAL' => 'Шаг #STEP# («#NAME#»): с изображениями из условных блоков {IF} модели может уйти до #COUNT# изображений, а провайдер принимает не больше #LIMIT# за запрос; на элементах, где условия выполнятся вместе, шаг будет пропущен без запроса к модели, а если от него зависят другие шаги — весь элемент',
	'PROVIDER_IMAGE_REFERENCES_MODEL_UNSUPPORTED' => 'Модель «#MODEL#» рисует только по тексту и не принимает изображения-образцы, а в промпте шага их #COUNT#. Шаг завершён с ошибкой, элемент пропущен: уберите изображения из промпта шага или выберите модель, которая рисует по образцу.',
	'IMAGE_GENERATION_STEP_FILE_SAVE_RETRIES_EXHAUSTED' => 'Готовые изображения не удалось сохранить за #COUNT# попыток, генерация не повторялась: #ERROR#',
	'IMAGE_GENERATION_STEP_MEDIA_URL_EXPIRED' => 'Ссылки на готовые изображения устарели (провайдер хранит их ограниченное время), сохранить их уже нельзя: #ERROR#',
	'PIPELINE_LOG_FILE_SAVE_RETRY' => 'Шаг #STEP# «#NAME#»: готовые изображения не сохранились — #ERROR#. Повтор сохранения #RETRY# из #LIMIT# через #DELAY# сек, без новой генерации',
	'IMAGE_INPUT_GUARD_NOT_ACCEPTED' => 'Модель «#MODEL#» не принимает изображения на вход — запрос к ней не отправлялся. Выберите в шаге модель, которая распознаёт изображения, или уберите изображения из промпта.',
	'IMAGE_INPUT_GUARD_TOO_MANY' => 'В запросе #COUNT# изображений, а модель «#MODEL#» принимает не больше #LIMIT# — запрос к ней не отправлялся. Оставьте в промпте шага меньше изображений (множественное свойство даёт по изображению на файл).',
	'IMAGE_INPUT_GUARD_FORMAT_UNSUPPORTED' => 'Изображение #SOURCE# в формате #FORMAT# модель «#MODEL#» не принимает — подходят только #FORMATS#; запрос к ней не отправлялся. Включите в шаге перекодирование изображений или замените файл.',
	'PIPELINE_RESULT_GRAPH_STEP_SKIPPED' => 'Шаг пропущен, остальные шаги элемента выполняются и запишутся: #REASON#',
	'PIPELINE_RESULT_GRAPH_ITEM_SKIPPED' => 'Элемент пропущен без записи — от этого шага зависят следующие шаги: #REASON#',
	'ITEM_IMAGE_PREFLIGHT_SOURCE_EMPTY' => 'Нет изображения в источнике #SOURCE# — запрос к модели не отправлялся. Заполните его у элемента или поместите изображение в условный блок {IF …}…{/IF}, если оно необязательно.',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_TAKE_FIRST' => 'Шаг #STEP# («#NAME#») передаёт модели «#MODEL#» #COUNT# изображений, а она принимает не больше #LIMIT# — по настройке шага модели уйдут первые #LIMIT# по порядку в промпте, остальные не будут отправлены',
	'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_TAKE_FIRST' => 'Шаг #STEP# («#NAME#») передаёт модели #COUNT# изображений, а провайдер принимает не больше #LIMIT# за запрос — по настройке шага уйдут первые #LIMIT# по порядку в промпте, остальные не будут отправлены',
	'IMAGE_INPUT_PREPARER_FORMAT_UNSUPPORTED' => 'Изображение #SOURCE# (файл #FILE_ID#) в формате #FORMAT#, а модель принимает только #FORMATS# — запрос к ней не отправлялся. Включите в шаге перекодирование изображений или замените файл.',
	'PIPELINE_VALIDATOR_IMAGE_INPUT_FORMAT_CONVERTIBLE' => 'Шаг #STEP# («#NAME#»): пример изображения #KEY# в формате #FORMAT#, а провайдер принимает только #FORMATS# — включите в шаге конвертацию изображений или замените пример: с ним шаг не выполнится ни на одном элементе',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_TOO_FEW' => 'Шаг #STEP# («#NAME#»): модель «#MODEL#» требует на вход не меньше #MIN# изображений, а промпт шага даёт не больше #COUNT# — добавьте в промпт изображения или выберите другую модель',
	'PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_BE_TOO_FEW' => 'Шаг #STEP# («#NAME#»): модель «#MODEL#» требует на вход не меньше #MIN# изображений, а обязательных в промпте #COUNT# (остальные — из условных блоков {IF} или свойств с изображениями); на элементах, где изображений окажется меньше, запрос к модели не отправится и шаг будет пропущен (а если от него зависят другие шаги — весь элемент)',
	'PIPELINE_VALIDATOR_IMAGE_COUNT_EXCEEDS_MODEL' => 'Шаг #STEP# («#NAME#») просит #COUNT# изображений, а модель «#MODEL#» создаёт не больше #LIMIT# — будет создано #LIMIT#; уменьшите число изображений в шаге или выберите другую модель',
	'PIPELINE_VALIDATOR_TEXT_MODEL_NOT_TEXT' => 'Шаг #STEP# («#NAME#») — текстовый, а модель «#MODEL#» не выдаёт текст (это модель для изображений) — выберите в шаге текстовую модель',
	'IMAGE_INPUT_GUARD_TOO_FEW' => 'В запросе #COUNT# изображений, а модель «#MODEL#» требует на вход не меньше #MIN# — запрос к ней не отправлялся. Добавьте в промпт шага изображения или выберите другую модель.',
	'IMAGE_GENERATION_STEP_TEXT_WITHOUT_IMAGE' => 'Модель ответила текстом без изображения — обычно это отказ рисовать по такому запросу: «#TEXT#». Повтор не поможет — измените промпт шага',
	'IMAGE_GENERATION_STEP_EMPTY_RESPONSE_SKIP' => 'провайдер #COUNT# раза подряд ответил без изображения и без объяснения причины',
	'PIPELINE_LOG_RETRY_EMPTY_RESPONSE' => 'Шаг #STEP#: провайдер ответил без изображения и без причины — один повтор генерации без паузы (попытка #NEXT#), повторно пустой ответ пропустит шаг',
	'PIPELINE_LOG_IMAGES_FEWER' => 'Шаг #STEP# «#NAME#»: сохранено изображений меньше, чем просил шаг, — #SAVED# из #REQUESTED#',
	'POLZA_MEDIA_SUBMIT_RESPONSE_LOST' => 'Polza.ai не ответила на запрос генерации изображения (#ERROR#). Запрос был отправлен целиком: операция могла быть создана и оплачена, поэтому шаг не повторяется автоматически, чтобы не оплатить генерацию дважды. Проверьте расход в кабинете Polza.ai; если обрыв повторяется — увеличьте время ожидания ответа шага.',
	'IMAGE_GENERATION_STEP_CATALOG_UNAVAILABLE' => 'Каталог моделей провайдера #PROVIDER# недоступен или загружен не полностью — не удалось проверить, что модель #MODEL# генерирует изображения. Шаг будет повторён позже.',
	'IMAGE_GENERATION_STEP_RESPONSE_LOST' => 'Провайдер не ответил на запрос генерации изображения (#ERROR#). Запрос был отправлен целиком: генерация могла быть выполнена и оплачена, поэтому шаг не повторяется автоматически, чтобы не оплатить её дважды. Проверьте расход у провайдера; если обрыв повторяется — увеличьте время ожидания ответа шага.',
	'IMAGE_PARAM_DESCRIPTOR_RANGE' => 'от #MIN# до #MAX#',
	'IMAGE_PARAM_DESCRIPTOR_RANGE_MIN' => 'не меньше #MIN#',
	'IMAGE_PARAM_DESCRIPTOR_RANGE_MAX' => 'не больше #MAX#',
	'IMAGE_PARAM_DESCRIPTOR_INTEGER' => 'целое число',
	'PIPELINE_VALIDATOR_IMAGE_PARAM_UNSUPPORTED' => 'Шаг #STEP# («#NAME#»): модель «#MODEL#» не поддерживает значение «#VALUE#» параметра «#PARAM#» (допустимо: #ALLOWED#) — выберите другое значение в параметрах изображения',
	'IMAGE_GENERATION_STEP_PARAM_UNSUPPORTED' => 'Модель «#MODEL#» не поддерживает значение «#VALUE#» параметра «#PARAM#» (допустимо: #ALLOWED#) — запрос не отправлен; выберите другое значение в параметрах изображения шага',
	'PIPELINE_SYNC_IMAGE_EARLIER_ATTEMPTS' => 'Шаг #STEP#: неудачные попытки генерации до полученного ответа (#COUNT#) — их стоимость',
	'IMAGE_GENERATION_STEP_PROVIDER_FILE_FAILED' => 'Файл изображения #REF# не скачан из хранилища провайдера: #ERROR#',
	'IMAGE_GENERATION_STEP_PROVIDER_FILE_UNSUPPORTED' => 'Провайдер #PROVIDER# не отдаёт файлы из своего хранилища — изображение ответа не скачать',
	'PIPELINE_SYNC_IMAGE_CONFLICT_DISCARDED' => 'строку шага #STEP# уже изменил другой исполнитель — ответ не записан',
	'PROVIDER_NON_JSON_ERROR_EXCEPTION_BODY' => 'Ответ сервера не в формате JSON: #BODY#',
	'PROVIDER_NON_JSON_ERROR_EXCEPTION_EMPTY' => 'Сервер вернул пустой ответ',
];

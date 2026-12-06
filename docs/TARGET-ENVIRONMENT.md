# Паспорт целевой среды CodeMatrix B24 AI Activity

**Последняя сверка:** 06.12.2026  
**Режим доступа:** только чтение. Установка и изменения на стенде не выполнялись.

## 1. Фактически подтверждено на целевой BitrixVM

| Параметр | Значение | Источник проверки |
|---|---|---|
| PHP CLI | 8.2.30 | Выполненная на стенде read-only проверка |
| Bizproc | 26.200.0 | `bitrix/modules/bizproc/install/version.php`, VERSION_DATE 2026-01-16 16:33:00 |
| Main | Версия не подтверждена | На целевой VM Main не считывался; в source-снимке отсутствует `bitrix/modules/main/install/version.php` |
| Штатное PHP activity | `CBPLogActivity` | Прочитаны `.description.php`, `logactivity.php`, `properties_dialog.php` |

По штатному `CBPLogActivity` подтверждены классический базовый класс `CBPActivity`, описание через `$arActivityDescription`, статические методы диалога и `Execute()`, строковое свойство `RETURN`.

## 2. Что известно только по source-снимку

Текущий source HEAD: `4ee5fe1ea75bc2fd384b5d1f0b6236df5bd91832`. В доступном снимке присутствуют:
- классический компонент `bitrix:bizproc.workflow.edit`;
- новый компонент `bitrix:bizprocdesigner.editor`;
- legacy-маршрут настройки PHP activity через `GetPropertiesDialog()` и `GetPropertiesDialogValues()`;
- общий селектор выходных свойств предыдущих узлов, читающий `ReturnProperties`;
- делегирование обнаружения activity из `CBPRuntime` в сервис `ActivitySearcher`.

Реализация Searcher в source отсутствует по пути `bitrix/modules/bizproc/lib/Runtime/ActivitySearcher/Searcher.php`; фактические каталоги и порядок поиска по этому снимку не установлены. При этом `getActivityReturnProperties()` в Runtime читает описание `RETURN` и нормализует типы через `Bizproc\FieldType::normalizeProperty()`. Это подтверждает получение метаданных выходных свойств, но не доказывает доступность конкретного `RETURN.Response` в целевом дизайнере и runtime.

Версия `bizprocdesigner` в source-снимке — **26.0.0**. Настройка `bizproc.legacy_properties_dialog` в исходнике имеет default `1`; фактическое значение на целевой VM не получено. В source-снимке Main HttpClient defaults: `redirect=true`, `redirectMax=5`, `privateIp=true`, `sslVerify=true`; это не подтверждает настройки или версию Main на целевой VM.

## 3. Не установлено на целевой среде

- редакция и версия коробочного продукта;
- релиз BitrixVM;
- версия PHP web/FPM;
- фактическая версия Main;
- установленная версия `bizprocdesigner`;
- фактический редактор конкретного шаблона и значение `bizproc.legacy_properties_dialog`;
- реализация ActivitySearcher, каталоги поиска и их приоритет;
- кеширование/инвалидация списка пользовательских actions;
- поведение runtime-ошибки и допустимое время синхронного выполнения.

## 4. Версии официальных модулей на дату сверки

Официальные истории версий на 06.12.2026 показывают:
- Bizproc — 26.1800.0 от 14.09.2026;
- bizprocdesigner — 26.1500.0 от 24.09.2026.

Это более новые версии, чем установленный на целевой VM Bizproc 26.200.0 и source-снимок bizprocdesigner 26.0.0. Версии модулей независимы друг от друга. Эти сведения нужны для обозначения границ применимости исследований; они не означают, что целевая VM автоматически обновлена до указанных версий.

## 5. Следующий read-only этап

1. Получить фактическую реализацию Searcher/список каталогов на целевой Bizproc 26.200.0.
2. Установить версию `bizprocdesigner`, маршрут редактора и значение `bizproc.legacy_properties_dialog`.
3. После анализа согласовать отдельный минимальный end-to-end эксперимент локального PHP activity.

До отдельного разрешения не создавать файлы, не копировать actions, не устанавливать модуль, не очищать кеш и не менять настройки стенда.

## 6. Источники

- [Официальная история Bizproc](https://dev.1c-bitrix.ru/docs/versions.php?lang=ru&module=bizproc)
- [Официальная история bizprocdesigner](https://dev.1c-bitrix.ru/docs/versions.php?lang=ru&module=bizprocdesigner)
- [Официальный курс по пользовательским действиям](https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=57&LESSON_ID=23034)
- Подробная фиксация source-снимка и путей файлов: [TECHNICAL-RESEARCH-ARCHIVE.md](TECHNICAL-RESEARCH-ARCHIVE.md).

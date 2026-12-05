# AI-провайдеры и совместимость API

**Дата фиксации:** 2026-12-05  
**Статус:** предварительная карта провайдеров. Совместимость необходимо проверять по актуальной документации и тестовым запросом.

## 1. Базовый протокол

Предполагаемый основной интерфейс MVP — OpenAI-compatible Chat Completions:
- HTTP POST;
- endpoint вида `/v1/chat/completions` (конкретный base URL зависит от провайдера);
- JSON с массивом `messages`;
- авторизация Bearer, если её использует провайдер;
- ответ обычно содержит `choices`, но обработчик должен проверять структуру безопасно.

Важно: «OpenAI-compatible» не означает стопроцентную совместимость. Параметры, модели, JSON mode, лимиты, заголовки и структура ошибок могут отличаться.

## 2. Кандидаты

| Провайдер/сервер | Предварительный base URL | Статус |
|---|---|---|
| DeepSeek | `https://api.deepseek.com` | Проверить актуальный endpoint и model IDs |
| OpenAI | `https://api.openai.com/v1` | Официальный API |
| OpenRouter | `https://openrouter.ai/api/v1` | OpenAI-compatible агрегатор |
| ProxyAPI | `https://api.proxyapi.ru` или endpoint из актуальной документации | Проверить точный URL и модели |
| VseGPT | `https://api.vsegpt.ru/v1` | Проверить документацию |
| AITUNNEL | `https://api.aitunnel.ru/v1` | Проверить документацию и endpoint |
| Ollama | `http://HOST:11434/v1` | Локальный сервер, OpenAI-compatible API |
| vLLM | `http://HOST:8000/v1` (типовая конфигурация) | Локальный сервер, порт настраивается |
| LM Studio | `http://HOST:1234/v1` (типовая конфигурация) | Локальный сервер, порт настраивается |
| Yandex AI Studio | Определяется документацией сервиса | Есть совместимый интерфейс, отдельно проверить auth и идентификатор модели |
| GigaChat | Собственный API | Не включать в базовый OpenAI-compatible адаптер без отдельной проверки |

Адреса локальных серверов — примеры, а не универсальные значения. Порты, TLS и сетевой доступ зависят от развёртывания.

## 3. Что проверить для каждого провайдера

- точный base URL и endpoint;
- метод авторизации и срок жизни токена;
- обязательные HTTP-заголовки;
- идентификаторы моделей;
- поддерживаемые параметры запроса;
- лимиты контекста и ответа;
- rate limits и формат ошибок;
- JSON mode / structured outputs;
- streaming (для MVP, вероятно, не нужен);
- политика хранения и обработки данных;
- возможность оплаты российским юридическим лицом и наличие закрывающих документов — проверять отдельно, не выводить из факта наличия API.

## 4. Ошибка, которую нельзя переносить в интерфейс

Не подставлять `https://deepseek.com` как API URL: это адрес сайта, а не базовый адрес API. Для DeepSeek в документации используется `https://api.deepseek.com`.

Не фиксировать пример модели вроде `deepseek-flash` без проверки официального списка моделей. Названия моделей меняются; поле модели должно быть свободным текстом.

## 5. Обработка ответа

Минимально:
- извлечь текст из ожидаемой структуры Chat Completions;
- проверить HTTP-код;
- распознать JSON ошибки провайдера;
- не предполагать наличие usage/token usage;
- не предполагать, что все провайдеры возвращают одинаковые поля;
- сохранять техническую диагностику без секретов и содержимого персональных данных.

## 6. Источники для дальнейшей проверки

- DeepSeek: https://api-docs.deepseek.com/
- OpenAI: https://platform.openai.com/docs/api-reference/chat
- OpenRouter: https://openrouter.ai/docs/api-reference/overview
- ProxyAPI: https://proxyapi.ru/docs
- VseGPT: https://vsegpt.ru/
- AITUNNEL: https://aitunnel.ru/
- Ollama: https://github.com/ollama/ollama/blob/main/docs/openai.md
- vLLM: https://docs.vllm.ai/
- LM Studio: https://lmstudio.ai/docs
- Yandex AI Studio: https://yandex.cloud/ru/docs/ai-studio/
- GigaChat: https://developers.sber.ru/docs/ru/gigachat/api/overview

Все URL и функции перепроверять на дату реализации: документация провайдеров и тарифы могут меняться.

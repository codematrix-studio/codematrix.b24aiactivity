<?php


namespace Despi\Aiconnector\Main\Enum;

enum ProviderType: string
{
    case DeepSeek = 'deepseek';
    case GigaChat = 'gigachat';
    case OpenAICompatible = 'openai_compatible';
    case OpenRouter = 'openrouter';
    case Polza = 'polza';
    case Yandex = 'yandex';
}

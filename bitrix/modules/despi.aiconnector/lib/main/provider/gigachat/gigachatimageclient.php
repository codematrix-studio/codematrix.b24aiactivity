<?php


namespace Despi\Aiconnector\Main\Provider\Gigachat;

use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;

final class GigachatImageClient
{
    
    public const ENDPOINT = 'https://api.giga.chat/v2/chat/completions';

    
    public const FILES_URL = 'https://api.giga.chat/v1/files';

    
    public const TOOL_NAME = 'image_generate';

    
    public const DOWNLOAD_ACCEPT = 'application/jpg';

    
    public const FALLBACK_MIME = 'image/jpeg';

    
    private const SIGNATURES = ["\xFF\xD8\xFF" => 'image/jpeg', "\x89PNG" => 'image/png', 'GIF8' => 'image/gif'];

    
    private const FAILED_TOOL_STATUSES = ['fail', 'failed', 'error'];

    
    private const IMG_TAG_PATTERN = '/<img\b[^>]*\bsrc\s*=\s*["\']([0-9A-Za-z-]{8,64})["\'][^>]*>/i';

    
    private const FILE_ID_PATTERN = '/^[0-9A-Za-z_-]{1,64}$/';

    




    public static function modelGeneratesImages(string $model): bool
    {
        $model = trim($model);

        return preg_match('/^GigaChat(?:-Pro|-Max)?$/i', $model) === 1
            || preg_match('/^GigaChat-[23](?:-[0-9A-Za-z.\-]+)?$/i', $model) === 1;
    }

    






    public static function buildRequestBody(ImageRequest $request, string $model): array
    {
        $messages = [];
        $system = trim($request->systemPrompt);
        if ($system !== '') {
            $messages[] = ['role' => 'system', 'content' => [['text' => $system]]];
        }
        $messages[] = ['role' => 'user', 'content' => [['text' => $request->prompt]]];

        return [
            'model' => $model,
            'messages' => $messages,
            'tool_config' => ['mode' => 'forced', 'tool_name' => self::TOOL_NAME],
            'tools' => [[self::TOOL_NAME => new \stdClass()]],
        ];
    }

    








    public static function parseResponse(array $response): array
    {
        $acc = [
            'files' => [],
            'texts' => [],
            'censored' => false,
            'tool_status' => '',
            'finish_reason' => self::stringOf($response['finish_reason'] ?? null),
            'tool_state_id' => self::stateIdOf($response),
        ];
        foreach (self::messagesOf($response) as [$message, $choiceFinish]) {
            self::collectMessage($message, $choiceFinish, $acc);
        }

        $joined = implode("\n", $acc['texts']);
        $files = $acc['files'] !== [] ? array_values($acc['files']) : self::filesFromText($joined);
        $text = trim((string)preg_replace('/[ \t]{2,}/', ' ', (string)preg_replace(self::IMG_TAG_PATTERN, '', $joined)));

        return [
            'files' => $files,
            'text' => $text,
            'finish_reason' => $acc['finish_reason'],
            'censored' => $acc['censored'],
            'tool_status' => $acc['tool_status'],
            'tool_state_id' => $acc['tool_state_id'],
        ];
    }

    





    public static function isRefusal(array $parsed): bool
    {
        return str_contains(strtolower($parsed['finish_reason']), 'blacklist')
            || $parsed['censored']
            || in_array($parsed['tool_status'], self::FAILED_TOOL_STATUSES, true);
    }

    



    public static function detectMime(string $bytes, string $contentType = '', string $hint = ''): string
    {
        foreach (self::SIGNATURES as $signature => $mime) {
            if (str_starts_with($bytes, $signature)) {
                return $mime;
            }
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        foreach ([$contentType, $hint] as $candidate) {
            $mime = self::normalizeImageMime($candidate);
            if ($mime !== '') {
                return $mime;
            }
        }

        return self::FALLBACK_MIME;
    }

    






    public static function extractTokenUsage(array $response): TokenUsage
    {
        $usage = $response['usage'] ?? null;
        if (!is_array($usage)) {
            return new TokenUsage(0, 0);
        }

        if (is_numeric($usage['input_tokens'] ?? null) || is_numeric($usage['output_tokens'] ?? null)) {
            $input = max(0, self::intOf($usage['input_tokens'] ?? null));
            $details = $usage['input_tokens_details'] ?? null;
            $cached = is_array($details) ? max(0, self::intOf($details['cached_tokens'] ?? null)) : 0;

            return new TokenUsage($input, max(0, self::intOf($usage['output_tokens'] ?? null)), min($cached, $input));
        }

        $precached = max(0, self::intOf($usage['precached_prompt_tokens'] ?? null));

        return new TokenUsage(
            max(0, self::intOf($usage['prompt_tokens'] ?? null)) + $precached,
            max(0, self::intOf($usage['completion_tokens'] ?? null)),
            $precached,
        );
    }

    public static function downloadUrl(string $fileId): string
    {
        return self::FILES_URL . '/' . rawurlencode($fileId) . '/content';
    }

    public static function deleteUrl(string $fileId): string
    {
        return self::FILES_URL . '/' . rawurlencode($fileId) . '/delete';
    }

    





    private static function collectMessage(array $message, string $choiceFinish, array &$acc): void
    {
        $acc['finish_reason'] = self::firstNonEmpty($acc['finish_reason'], $choiceFinish, self::stringOf($message['finish_reason'] ?? null));
        $acc['tool_state_id'] = self::firstNonEmpty($acc['tool_state_id'], self::stateIdOf($message));

        foreach (self::partsOf($message) as $part) {
            self::collectPart($part, $acc);
        }
    }

    






    private static function collectPart(array $part, array &$acc): void
    {
        $text = self::stringOf($part['text'] ?? null);
        if ($text !== '') {
            $acc['texts'][] = $text;
        }
        foreach (self::filesOf($part['files'] ?? null) as $file) {
            $acc['files'][$file['id']] ??= $file;
        }

        $execution = $part['tool_execution'] ?? null;
        if (!is_array($execution)) {
            return;
        }
        $acc['censored'] = $acc['censored'] || self::isTrue($execution['censored'] ?? null);
        $status = strtolower(self::stringOf($execution['status'] ?? null));
        if ($status !== '' && ($acc['tool_status'] === '' || in_array($status, self::FAILED_TOOL_STATUSES, true))) {
            $acc['tool_status'] = $status;
        }
    }

    






    private static function partsOf(array $message): array
    {
        $content = $message['content'] ?? null;
        $parts = is_string($content) ? [['text' => $content]] : (is_array($content) ? $content : []);
        if (is_array($message['files'] ?? null)) {
            $parts[] = ['files' => $message['files']];
        }

        return array_values(array_filter($parts, 'is_array'));
    }

    




    private static function filesFromText(string $text): array
    {
        if (preg_match_all(self::IMG_TAG_PATTERN, $text, $matches) < 1) {
            return [];
        }

        return array_map(static fn(string $id): array => ['id' => $id, 'mime' => ''], array_values(array_unique($matches[1])));
    }

    private static function firstNonEmpty(string ...$values): string
    {
        foreach ($values as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    





    private static function messagesOf(array $response): array
    {
        $result = [];
        foreach (is_array($response['messages'] ?? null) ? $response['messages'] : [] as $message) {
            if (is_array($message) && self::isAssistant($message)) {
                $result[] = [$message, ''];
            }
        }
        foreach (is_array($response['choices'] ?? null) ? $response['choices'] : [] as $choice) {
            if (is_array($choice) && is_array($choice['message'] ?? null) && self::isAssistant($choice['message'])) {
                $result[] = [$choice['message'], self::stringOf($choice['finish_reason'] ?? null)];
            }
        }

        return $result;
    }

    


    private static function isAssistant(array $message): bool
    {
        $role = $message['role'] ?? null;

        return !is_string($role) || $role === '' || $role === 'assistant';
    }

    




    private static function filesOf(mixed $raw): array
    {
        $files = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $file = self::fileOf(is_string($item) ? ['id' => $item] : $item);
            if ($file !== null) {
                $files[] = $file;
            }
        }

        return $files;
    }

    




    private static function fileOf(mixed $file): ?array
    {
        if (!is_array($file)) {
            return null;
        }
        $id = trim(self::stringOf($file['id'] ?? null));
        $target = strtolower(self::stringOf($file['target'] ?? null));
        if (preg_match(self::FILE_ID_PATTERN, $id) !== 1 || !in_array($target, ['', 'image'], true)) {
            return null;
        }

        return ['id' => $id, 'mime' => self::normalizeImageMime(self::stringOf($file['mime'] ?? null))];
    }

    




    private static function stateIdOf(array $data): string
    {
        foreach (['tool_state_id', 'tools_state_id', 'functions_state_id'] as $key) {
            $value = self::stringOf($data[$key] ?? null);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    


    private static function normalizeImageMime(string $value): string
    {
        $mime = strtolower(trim(explode(';', $value)[0]));
        if (!str_starts_with($mime, 'image/') || strlen($mime) <= 6) {
            return '';
        }

        return $mime === 'image/jpg' ? 'image/jpeg' : $mime;
    }

    private static function isTrue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || (is_string($value) && strtolower($value) === 'true');
    }

    private static function stringOf(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function intOf(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}

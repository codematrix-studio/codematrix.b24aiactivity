<?php

namespace Bestrank\BusinessAiHelper\V2;

use Bitrix\Main\Web\Json;

/**
 * Разбор ответа Responses API (Yandex / OpenAI-совместимый).
 */
class ResponsesAnswerParser
{
    public static function getStatus(?array $data): string
    {
        if ($data === null) {
            return '';
        }
        $status = $data['status'] ?? '';

        return is_string($status) ? strtolower($status) : '';
    }

    /**
     * Whether the status is terminal (no further polling makes sense).
     * Non-terminal statuses: '', 'queued', 'in_progress', 'requires_action'.
     */
    public static function isTerminalStatus(string $status): bool
    {
        if ($status === '') {
            return false;
        }

        return !in_array($status, ['queued', 'in_progress', 'requires_action'], true);
    }

    /**
     * Extract `incomplete_details.reason` from a Responses API payload, if present.
     */
    public static function extractIncompleteReason(?array $data): string
    {
        if ($data === null) {
            return '';
        }

        $details = $data['incomplete_details'] ?? null;
        if (is_array($details)) {
            $reason = $details['reason'] ?? '';

            return is_string($reason) ? $reason : '';
        }

        if (is_string($details)) {
            return $details;
        }

        return '';
    }

    public static function extractOperationId(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }
        $id = $data['id'] ?? $data['operation_id'] ?? null;
        if ($id === null || $id === '') {
            return null;
        }

        return (string)$id;
    }

    public static function extractResultText(?array $data): string
    {
        if ($data === null) {
            return '';
        }

        // Responses API: output[].content[].text
        if (!empty($data['output']) && is_array($data['output'])) {
            $parts = [];
            foreach ($data['output'] as $block) {
                if (!is_array($block)) {
                    continue;
                }
                if (($block['type'] ?? '') === 'message' || isset($block['content'])) {
                    foreach ($block['content'] ?? [] as $c) {
                        if (!is_array($c)) {
                            continue;
                        }
                        if (($c['type'] ?? '') === 'output_text' || isset($c['text'])) {
                            $parts[] = (string)($c['text'] ?? '');
                        }
                    }
                }
            }
            $joined = implode('', $parts);
            if ($joined !== '') {
                return $joined;
            }
        }

        // Плоский output_text
        if (isset($data['output_text']) && is_string($data['output_text'])) {
            return $data['output_text'];
        }

        // Chat-completions fallback
        $choices = $data['choices'] ?? [];
        if (is_array($choices) && isset($choices[0]['message']['content'])) {
            return (string)$choices[0]['message']['content'];
        }

        // Альтернативы Yandex legacy внутри ответа
        $alts = $data['result']['alternatives'] ?? $data['alternatives'] ?? [];
        if (is_array($alts) && isset($alts[0]['message']['text'])) {
            return (string)$alts[0]['message']['text'];
        }

        return '';
    }

    public static function extractUsage(?array $data): array
    {
        $usage = $data['usage'] ?? $data['result']['usage'] ?? [];
        if (!is_array($usage)) {
            return [0, 0, 0];
        }

        $prompt = (int)($usage['input_tokens'] ?? $usage['prompt_tokens'] ?? $usage['inputTextTokens'] ?? 0);
        $completion = (int)($usage['output_tokens'] ?? $usage['completion_tokens'] ?? $usage['completionTokens'] ?? 0);
        $total = (int)($usage['total_tokens'] ?? $usage['totalTokens'] ?? ($prompt + $completion));

        return [$prompt, $completion, $total];
    }

    public static function extractErrorMessage(?array $data): string
    {
        if ($data === null) {
            return '';
        }
        $err = $data['error'] ?? null;
        if (is_string($err)) {
            return $err;
        }
        if (is_array($err)) {
            return (string)($err['message'] ?? $err['msg'] ?? Json::encode($err));
        }

        return '';
    }

    /**
     * Perplexity returns citations array at top level or inside output items.
     * @return string[]
     */
    public static function extractCitations(?array $data): array
    {
        if ($data === null) {
            return [];
        }

        if (!empty($data['citations']) && is_array($data['citations'])) {
            return array_values(array_filter($data['citations'], 'is_string'));
        }

        if (!empty($data['output']) && is_array($data['output'])) {
            foreach ($data['output'] as $block) {
                if (is_array($block) && !empty($block['citations']) && is_array($block['citations'])) {
                    return array_values(array_filter($block['citations'], 'is_string'));
                }
            }
        }

        return [];
    }

    /**
     * Extract thinking/reasoning text from output blocks.
     */
    public static function extractThinking(?array $data): string
    {
        if ($data === null || empty($data['output']) || !is_array($data['output'])) {
            return '';
        }

        $parts = [];
        foreach ($data['output'] as $block) {
            if (!is_array($block)) {
                continue;
            }

            $blockType = (string)($block['type'] ?? '');

            if ($blockType === 'reasoning') {
                foreach ($block['summary'] ?? [] as $s) {
                    if (is_array($s) && isset($s['text'])) {
                        $parts[] = (string)$s['text'];
                    } elseif (is_string($s)) {
                        $parts[] = $s;
                    }
                }

                if (isset($block['text']) && is_string($block['text']) && $block['text'] !== '') {
                    $parts[] = $block['text'];
                }

                continue;
            }

            if ($blockType === 'message' || isset($block['content'])) {
                foreach ($block['content'] ?? [] as $contentPart) {
                    if (!is_array($contentPart)) {
                        continue;
                    }
                    $contentType = (string)($contentPart['type'] ?? '');
                    if (
                        in_array($contentType, ['reasoning', 'reasoning_text', 'thinking'], true)
                        && isset($contentPart['text'])
                    ) {
                        $parts[] = (string)$contentPart['text'];
                    }
                }
            }
        }

        return implode("\n", array_filter($parts, static fn(string $part): bool => $part !== ''));
    }
}

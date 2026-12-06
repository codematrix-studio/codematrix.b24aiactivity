<?php

namespace Bestrank\BusinessAiHelper\Helpers;

/**
 * Normalizes Responses API input messages to OpenAI/BotHub-compatible content part types.
 */
final class ResponsesInputNormalizer
{
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function normalizePayload(array $payload): array
    {
        if (!isset($payload['input']) || !is_array($payload['input'])) {
            return $payload;
        }

        $payload['input'] = self::normalizeInputMessages($payload['input']);

        return $payload;
    }

    /**
     * @param array<int, mixed> $messages
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeInputMessages(array $messages): array
    {
        $normalized = [];

        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }

            $role = (string)($message['role'] ?? 'user');
            $content = $message['content'] ?? '';

            if (is_string($content)) {
                $trimmed = trim($content);
                if ($trimmed === '') {
                    continue;
                }
                $parts = self::normalizeContentParts([
                    ['type' => 'text', 'text' => $content],
                ]);
            } elseif (is_array($content)) {
                $parts = self::normalizeContentParts($content);
            } else {
                continue;
            }

            if ($parts === []) {
                continue;
            }

            $normalized[] = [
                'role' => $role,
                'content' => $parts,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<int, mixed> $parts
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeContentParts(array $parts): array
    {
        $normalized = [];

        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }

            $normalizedPart = self::normalizeContentPart($part);
            if ($normalizedPart !== null) {
                $normalized[] = $normalizedPart;
            }
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $part
     * @return array<string, mixed>|null
     */
    private static function normalizeContentPart(array $part): ?array
    {
        $type = (string)($part['type'] ?? '');

        if ($type === 'text' || $type === 'input_text') {
            $text = (string)($part['text'] ?? '');
            if ($text === '') {
                return null;
            }

            return [
                'type' => 'input_text',
                'text' => $text,
            ];
        }

        if ($type === 'image_url') {
            $url = self::extractUrlFromPart($part, 'image_url');
            if ($url === '') {
                return null;
            }

            return [
                'type' => 'input_image',
                'image_url' => $url,
            ];
        }

        if ($type === 'input_image') {
            $url = is_string($part['image_url'] ?? null)
                ? (string)$part['image_url']
                : self::extractUrlFromPart($part, 'image_url');
            if ($url === '') {
                return null;
            }

            return [
                'type' => 'input_image',
                'image_url' => $url,
            ];
        }

        if ($type === 'file_url') {
            $url = self::extractFileUrl($part);
            if ($url === '') {
                return null;
            }

            return [
                'type' => 'input_file',
                'file_url' => $url,
            ];
        }

        if ($type === 'input_file') {
            $url = is_string($part['file_url'] ?? null)
                ? (string)$part['file_url']
                : self::extractFileUrl($part);
            if ($url === '') {
                return null;
            }

            return [
                'type' => 'input_file',
                'file_url' => $url,
            ];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $part
     */
    private static function extractUrlFromPart(array $part, string $typeKey): string
    {
        $nested = $part[$typeKey] ?? null;
        if (is_string($nested)) {
            return $nested;
        }
        if (is_array($nested) && isset($nested['url'])) {
            return (string)$nested['url'];
        }

        return '';
    }

    /**
     * @param array<string, mixed> $part
     */
    private static function extractFileUrl(array $part): string
    {
        $url = self::extractUrlFromPart($part, 'file_url');
        if ($url !== '') {
            return $url;
        }

        if (isset($part['file_url']['file']) && is_string($part['file_url']['file'])) {
            return $part['file_url']['file'];
        }

        if (isset($part['file']) && is_string($part['file'])) {
            return $part['file'];
        }

        return '';
    }
}

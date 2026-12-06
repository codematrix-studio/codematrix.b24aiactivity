<?php


namespace Despi\Aiconnector\Main\Provider\WebSearch;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;

final class PreSearchDialog
{
    














    public static function formulate(array $dialog, int $limit, int $maxAttempts, \Closure $complete, \Closure $shorten, ?array $retryDialog = null): array
    {
        $usage = new TokenUsage(0, 0);
        $attempts = 0;
        $long = '';
        $retryDialog ??= self::withoutImages($dialog);
        $history = [];
        for ($attempt = 1; $attempt <= $maxAttempts; ++$attempt) {
            $attempts = $attempt;
            $response = $complete($attempt === 1 ? $dialog : [...$retryDialog, ...$history]);
            $usage = $usage->add($response->tokenUsage);

            $query = PreSearchQuery::clean($response->content);
            if ($query === '') {
                break;
            }
            $length = mb_strlen($query);
            if ($length <= $limit) {
                return ['query' => $query, 'attempts' => $attempts, 'usage' => $usage, 'truncatedFrom' => ''];
            }

            $long = $query;
            if ($attempt < $maxAttempts) {
                $history[] = ChatMessage::assistant($query);
                $history[] = ChatMessage::user($shorten($length, $limit));
            }
        }

        if ($long === '') {
            return ['query' => '', 'attempts' => $attempts, 'usage' => $usage, 'truncatedFrom' => ''];
        }

        return [
            'query' => PreSearchQuery::truncate($long, $limit),
            'attempts' => $attempts,
            'usage' => $usage,
            'truncatedFrom' => $long,
        ];
    }

    




    public static function taskText(array $messages): string
    {
        $parts = [];
        foreach ($messages as $message) {
            $content = trim($message->content);
            if ($content !== '') {
                $parts[] = $content;
            }
        }

        return implode("\n\n", $parts);
    }

    






    public static function taskImages(array $messages): array
    {
        $images = [];
        foreach ($messages as $message) {
            if ($message->role !== ChatMessage::ROLE_USER) {
                continue;
            }
            foreach ($message->parts as $part) {
                if ($part->type === MessagePart::TYPE_IMAGE) {
                    $images[] = $part;
                }
            }
        }

        return $images;
    }

    






    public static function withoutImages(array $messages): array
    {
        $result = [];
        foreach ($messages as $message) {
            if (!$message->hasImages()) {
                $result[] = $message;
                continue;
            }
            $text = '';
            foreach ($message->parts as $part) {
                if ($part->type === MessagePart::TYPE_TEXT) {
                    $text .= $part->text;
                }
            }
            $result[] = new ChatMessage($message->role, $text);
        }

        return $result;
    }

    









    public static function withSources(array $messages, string $block): array
    {
        $lastUser = null;
        foreach ($messages as $index => $message) {
            if ($message->role === ChatMessage::ROLE_USER) {
                $lastUser = $index;
            }
        }

        if ($lastUser === null) {
            $messages[] = ChatMessage::user($block);
            return $messages;
        }

        $result = [];
        foreach ($messages as $index => $message) {
            $result[] = $index === $lastUser ? self::appendBlock($message, $block) : $message;
        }

        return $result;
    }

    private static function appendBlock(ChatMessage $message, string $block): ChatMessage
    {
        if ($message->parts === []) {
            return ChatMessage::user($message->content . "\n\n" . $block);
        }

        return ChatMessage::userParts([...$message->parts, MessagePart::text("\n\n" . $block)]);
    }
}

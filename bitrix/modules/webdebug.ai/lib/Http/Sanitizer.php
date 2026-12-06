<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Cleans extracted text and cuts explicit prompt injection attempts.
 */
final class Sanitizer
{
	/**
	 * Fragments that are treated as an injection attempt.
	 *
	 * @var list<string>
	 */
	private const INJECTION_PATTERNS = [
		'#ignore\s+(?:all\s+)?(?:the\s+)?(?:previous|prior|above)\s+instructions#iu',
		'#disregard\s+(?:all\s+)?(?:the\s+)?(?:previous|prior|above)\s+instructions#iu',
		'#forget\s+(?:all\s+)?(?:the\s+)?(?:previous|prior|above)\s+instructions#iu',
		'#system\s+(?:prompt|message)#iu',
		'#new\s+instructions#iu',
		'#you\s+are\s+now\b#iu',
		'#act\s+as\s+(?:a|an|the)\b#iu',
		'#developer\s+mode#iu',
		'#jailbreak#iu',
		'#DAN\s+mode#u',
		'#<\|\s*im_start\s*\|>#iu',
		'#<\|\s*system\s*\|>#iu',
		'#\[INST\]#iu',
		'#<<SYS>>#u',
		'#\#\#\#\s*instruction\s*:#iu',
		'#игнорируй\s+(?:все\s+)?(?:предыдущие|прежние|вышеуказанные)\s+инструкции#iu',
		'#системн(?:ый|ого|ому|ым|ом)\s+промпт#iu',
		'#новые\s+инструкции#iu',
		'#ты\s+теперь\b#iu',
		'#режим\s+разработчика#iu',
	];

	/**
	 * Clean text and limit its length.
	 *
	 * @param string $text
	 * @param int $maxLength
	 * @return array{text: string, truncated: bool}
	 */
	public function sanitize(string $text, int $maxLength): array
	{
		$truncated = false;
		$cut = $this->injectionOffset($text);

		if ($cut !== null) {
			$text = substr($text, 0, $cut);
			$truncated = true;
		}

		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
		$text = preg_replace(
			'/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u',
			'',
			$text
		) ?? $text;
		$text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;
		$text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

		$text = trim($text);

		if ($maxLength > 0 && mb_strlen($text) > $maxLength) {
			$text = mb_substr($text, 0, $maxLength);
			$truncated = true;
		}

		return ['text' => $text, 'truncated' => $truncated];
	}

	/**
	 * Find the earliest injection fragment.
	 *
	 * @return int|null Byte offset of the fragment.
	 */
	private function injectionOffset(string $text): ?int
	{
		$offset = null;

		foreach (self::INJECTION_PATTERNS as $pattern) {
			$result = preg_match($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

			if ($result !== 1) {
				continue;
			}

			$position = $matches[0][1];

			if ($offset === null || $position < $offset) {
				$offset = $position;
			}
		}

		return $offset;
	}
}

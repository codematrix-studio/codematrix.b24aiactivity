<?php

namespace Synapsea\BpAgent;

/**
 * Ответы и ошибки.
 *
 * Ошибка всегда одной формы: код, сообщение, необязательные детали.
 * Агент разбирает её программно, поэтому code — из фиксированного набора,
 * а message пишется для человека и меняться может свободно.
 */
class Http
{
	/** @var array<string,int> код ошибки -> статус */
	private const STATUS = [
		'BAD_REQUEST' => 400,
		'UNAUTHORIZED' => 401,
		'FORBIDDEN' => 403,
		'SCOPE_DENIED' => 403,
		'CODE_SCOPE_DENIED' => 403,
		'NOT_FOUND' => 404,
		'METHOD_NOT_ALLOWED' => 405,
		'PRECONDITION_REQUIRED' => 428,
		'CONFLICT' => 409,
		'VALIDATION_FAILED' => 422,
		'UNSUPPORTED_ROOT' => 422,
		'ROUNDTRIP_FAILED' => 500,
		'COLUMN_OVERFLOW' => 422,
		'INTERNAL' => 500,
	];

	public static function json($data, int $status = 200): void
	{
		if (!headers_sent())
		{
			http_response_code($status);
			header('Content-Type: application/json; charset=utf-8');
			header('Cache-Control: no-store');
			header('X-Content-Type-Options: nosniff');
		}

		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
		$json = json_encode($data, $flags);

		if ($json === false)
		{
			// Битрикс отдаёт сообщения об ошибках в кодировке сайта, а она
			// на многих порталах cp1251. json_encode на таких байтах молча
			// возвращает false, и клиент получает ПУСТОЕ ТЕЛО с осмысленным
			// кодом ответа. Отладить это почти нечем: ошибка есть, текста
			// нет. Поэтому перекодируем и пробуем снова.
			$json = json_encode(self::toUtf8($data), $flags);
		}

		if ($json === false)
		{
			$json = json_encode([
				'error' => [
					'code' => 'INTERNAL',
					'message' => 'ответ не удалось закодировать в JSON',
					'details' => ['json_error' => json_last_error_msg()],
				],
			]);
		}

		echo $json;
	}

	/**
	 * Привести все строки к UTF-8.
	 *
	 * Определяем по факту: если строка уже валидный UTF-8, не трогаем —
	 * повторная перекодировка испортила бы русский текст.
	 */
	private static function toUtf8($value)
	{
		if (is_string($value))
		{
			return mb_check_encoding($value, 'UTF-8')
				? $value
				: mb_convert_encoding($value, 'UTF-8', 'Windows-1251');
		}

		if (is_array($value))
		{
			$out = [];
			foreach ($value as $key => $item)
			{
				$newKey = is_string($key) ? self::toUtf8($key) : $key;
				$out[$newKey] = self::toUtf8($item);
			}

			return $out;
		}

		return $value;
	}

	public static function error(string $code, string $message, array $details = [], ?int $status = null): void
	{
		$payload = ['error' => ['code' => $code, 'message' => $message]];
		if ($details)
		{
			$payload['error']['details'] = $details;
		}

		self::json($payload, $status ?? (self::STATUS[$code] ?? 500));
	}

	/**
	 * Тело запроса как массив.
	 * Пустое тело и невалидный JSON — разные вещи: первое законно для GET,
	 * второе всегда ошибка клиента.
	 */
	public static function body(): array
	{
		$raw = file_get_contents('php://input');
		if ($raw === '' || $raw === false)
		{
			return [];
		}

		$data = json_decode($raw, true);
		if (!is_array($data))
		{
			self::error('BAD_REQUEST', 'тело запроса не разобралось как JSON-объект');
			exit;
		}

		return $data;
	}

	public static function headers(): array
	{
		if (function_exists('getallheaders'))
		{
			return getallheaders() ?: [];
		}

		$out = [];
		foreach ($_SERVER as $key => $value)
		{
			if (str_starts_with($key, 'HTTP_'))
			{
				$name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
				$out[$name] = $value;
			}
		}

		return $out;
	}

	public static function header(string $name): ?string
	{
		foreach (self::headers() as $key => $value)
		{
			if (strcasecmp($key, $name) === 0)
			{
				return (string)$value;
			}
		}

		return null;
	}
}

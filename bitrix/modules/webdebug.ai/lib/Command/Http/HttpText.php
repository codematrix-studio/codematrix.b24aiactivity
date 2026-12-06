<?php

declare(strict_types=1);

namespace WD\AI\Command\Http;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Http\Client;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Http\ForeignContent;
use WD\AI\Http\Sanitizer;
use WD\AI\Http\TextConverter;

/**
 * Downloads an external document and returns its text representation.
 *
 * The content is untrusted: it is cleaned, wrapped in explicit markers and
 * never stored in the audit log.
 */
#[ReadCommand(id: 'http:text')]
final class HttpText extends AbstractCommand
{
	private const MAX_LENGTH = 500_000;

	private const MAX_LENGTH_DEFAULT = 100_000;

	private const TIMEOUT = 20;

	private const TIMEOUT_DEFAULT = 5;

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'url' => [
					'description' => $this->loc('PARAM_URL'),
					'type' => 'string',
				],
				'max_length' => [
					'default' => self::MAX_LENGTH_DEFAULT,
					'description' => $this->loc('PARAM_MAX_LENGTH', [
						'#DEFAULT#' => self::MAX_LENGTH_DEFAULT,
						'#MAX#' => self::MAX_LENGTH,
					]),
					'maximum' => self::MAX_LENGTH,
					'minimum' => 1,
					'type' => 'integer',
				],
				'timeout' => [
					'default' => self::TIMEOUT_DEFAULT,
					'description' => $this->loc('PARAM_TIMEOUT', [
						'#DEFAULT#' => self::TIMEOUT_DEFAULT,
						'#MAX#' => self::TIMEOUT,
					]),
					'maximum' => self::TIMEOUT,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['url'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'CHARSET' => ['type' => 'string'],
				'CONTENT_TYPE' => ['type' => 'string'],
				'FINAL_URL' => ['type' => 'string'],
				'FORMAT' => ['type' => 'string'],
				'LENGTH' => ['type' => 'integer'],
				'STATUS' => ['type' => 'integer'],
				'TEXT' => ['type' => 'string'],
				'TITLE' => ['type' => ['string', 'null']],
				'TRUNCATED' => ['type' => 'boolean'],
				'URL' => ['type' => 'string'],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_UNTRUSTED'),
			$this->loc('HINT_MATERIAL'),
			$this->loc('HINT_LINKS'),
			$this->loc('HINT_UNSUPPORTED'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'url' => 'https://example.com/docs/page.html',
			'max_length' => 50000,
			'timeout' => 5,
		];
	}

	/**
	 * Keep only metadata in the audit log.
	 *
	 * @param array<mixed> $result
	 * @return array<mixed>
	 */
	public function getAuditResult(array $result): array
	{
		unset($result['TEXT']);

		return $result;
	}

	protected function doExecute(array $params): array
	{
		$url = trim((string)($params['url'] ?? ''));
		$maxLength = $this->limit((int)($params['max_length'] ?? self::MAX_LENGTH_DEFAULT), self::MAX_LENGTH);
		$timeout = $this->limit((int)($params['timeout'] ?? self::TIMEOUT_DEFAULT), self::TIMEOUT);

		try {
			$response = (new Client())->fetch($url, $timeout);
			$document = (new TextConverter())->convert($response);
		} catch (HttpException $error) {
			throw new CommandException($error->getMessage(), 0, $error);
		}

		$sanitized = (new Sanitizer())->sanitize($document->text, $maxLength);

		return [
			'URL' => $response->url,
			'FINAL_URL' => $response->finalUrl,
			'STATUS' => $response->status,
			'CONTENT_TYPE' => $response->contentType,
			'FORMAT' => $document->format->value,
			'CHARSET' => $response->charset !== '' ? $response->charset : 'UTF-8',
			'TITLE' => $document->title,
			'TEXT' => ForeignContent::wrap($sanitized['text']),
			'LENGTH' => mb_strlen($sanitized['text']),
			'TRUNCATED' => $response->truncated || $sanitized['truncated'],
		];
	}

	/**
	 * Keep an integer parameter between one and its limit.
	 *
	 * @return int
	 */
	private function limit(int $value, int $max): int
	{
		return max(1, min($value, $max));
	}
}

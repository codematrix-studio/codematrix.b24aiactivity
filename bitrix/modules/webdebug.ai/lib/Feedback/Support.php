<?php

declare(strict_types=1);

namespace WD\AI\Feedback;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Http\Url;
use WD\AI\Localization\Loc;
use WD\AI\Provider\Proxy;
use WD\AI\Support\Encoding;
use WD\AI\Support\Json;

/**
 * Sends a feedback request to the Webdebug feedback API.
 */
final class Support
{
	private const URL = 'https://www.webdebug.ru/api/feedback';

	private const MAX_FILE_SIZE = 10 * 1024 * 1024;

	/**
	 * @param array<string, mixed> $fields
	 * @param array<string, mixed>|null $file
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return array<string, mixed>
	 */
	public function send(array $fields, ?array $file = null): array
	{
		$name = trim((string)($fields['name'] ?? ''));
		$email = trim((string)($fields['email'] ?? ''));
		$message = trim((string)($fields['message'] ?? ''));

		if ($name === '') {
			throw new InvalidArgumentException($this->msg('ERROR_NAME'));
		}

		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new InvalidArgumentException($this->msg('ERROR_EMAIL'));
		}

		if ($message === '') {
			throw new InvalidArgumentException($this->msg('ERROR_MESSAGE'));
		}

		$post = [
			'name' => $this->utf8($name),
			'contact' => $this->utf8($email),
			'message' => $this->utf8($message),
			'consent' => true,
			'consent_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'source' => WD_AI,
			'page' => $this->siteUrl(),
		];

		if ($file !== null) {
			$post['files[]'] = $this->prepareFile($file);
		}

		$http = (new Proxy())->createClient([
			'redirect' => true,
			'socketTimeout' => 30,
			'streamTimeout' => 30,
		]);
		$http->setHeader('User-Agent', 'Webdebug AI feedback');
		$http->post(self::URL, $post, true);

		$errors = $http->getError();

		if ($errors !== []) {
			throw new RuntimeException(implode('; ', array_values($errors)));
		}

		$status = (int)$http->getStatus();

		if ($status < 200 || $status >= 300) {
			throw new RuntimeException('HTTP ' . $status);
		}

		$decoded = Json::tryDecode((string)$http->getResult());

		if (!is_array($decoded)) {
			throw new RuntimeException($this->msg('ERROR_RESPONSE'));
		}

		if (($decoded['status'] ?? '') !== 'success') {
			throw new RuntimeException($this->responseError($decoded));
		}

		return $decoded;
	}

	/**
	 * @param array<string, mixed> $file
	 * @throws InvalidArgumentException
	 * @return array<string, string>
	 */
	private function prepareFile(array $file): array
	{
		$error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);

		if ($error !== UPLOAD_ERR_OK) {
			throw new InvalidArgumentException($this->msg('ERROR_FILE_UPLOAD'));
		}

		$path = (string)($file['tmp_name'] ?? '');
		$size = (int)($file['size'] ?? 0);

		if ($path === '' || !is_file($path)) {
			throw new InvalidArgumentException($this->msg('ERROR_FILE_UPLOAD'));
		}

		if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
			throw new InvalidArgumentException($this->msg('ERROR_FILE_SIZE', [
				'#SIZE#' => '10 МБ',
			]));
		}

		$content = file_get_contents($path);

		if (!is_string($content) || $content === '') {
			throw new InvalidArgumentException($this->msg('ERROR_FILE_READ'));
		}

		$name = basename((string)($file['name'] ?? 'file'));

		return [
			'content' => $content,
			'contentType' => (string)($file['type'] ?? 'application/octet-stream'),
			'filename' => $name,
		];
	}

	/**
	 * @param array<string, mixed> $response
	 * @return string
	 */
	private function responseError(array $response): string
	{
		$messages = [];
		$errors = $response['errors'] ?? [];

		if (is_array($errors)) {
			foreach ($errors as $error) {
				if (is_array($error) && isset($error['message']) && is_string($error['message'])) {
					$messages[] = $error['message'];
				}
			}
		}

		return $messages !== []
			? implode('; ', $messages)
			: $this->msg('ERROR_RESPONSE');
	}

	private function siteUrl(): string
	{
		$domain = (string)(Url::getDomain() ?? '');

		if ($domain === '') {
			return '';
		}

		return (Url::isHttps() ? 'https://' : 'http://') . $domain;
	}

	private function utf8(string $value): string
	{
		return Encoding::toUtf8($value);
	}

	/**
	 * @param array<string, string>|null $replace
	 */
	private function msg(string $name, ?array $replace = null): string
	{
		return (string)Loc::getMessage($name, $replace, class: self::class);
	}
}

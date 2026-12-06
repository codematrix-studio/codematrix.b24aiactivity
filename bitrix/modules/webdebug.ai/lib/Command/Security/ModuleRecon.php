<?php

declare(strict_types=1);

namespace WD\AI\Command\Security;

use DirectoryIterator;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\File\FileData;
use WD\AI\Support\Encoding;

/**
 * Deterministic recon pass over one Bitrix module directory.
 *
 * It maps target PHP/template files and dangerous code signals for the
 * security-audit-module skill. It does not execute module code.
 */
#[ReadCommand(id: 'security:module.recon')]
final class ModuleRecon extends AbstractCommand
{
	private const MAX_FILE_BYTES = 2_000_000;

	private const MAX_MATCHES_PER_CATEGORY = 200;

	private const SNIPPET_LENGTH = 240;

	private const IGNORED_DIRS = [
		'.git', '.svn', '.idea', '.vscode', 'node_modules', 'vendor', 'composer', '__pycache__',
	];

	private const CODE_SUFFIXES = ['php'];

	private const PATTERNS = [
		'Bitrix Controllers' => '~\\\\Bitrix\\\\Main\\\\Engine\\\\Controller|configureActions|'
			. '\'prefilters\'\s*=>\s*\[\s*\]|-prefilters~',
		'AJAX endpoints' => '~\$_REQUEST\[\'action\'\]|ajax\.php|vote_ajax|create_vote_ajax~',
		'Source: HTTP superglobals' => '~\$_GET\b|\$_POST\b|\$_REQUEST\b|\$_FILES\b|\$_SERVER\b|\$_COOKIE\b~',
		'Source: Bitrix request' => '~getRequest\(\)|HttpRequest|Context::getCurrent~',
		'Sink: code exec' => '~\beval\s*\(|\bassert\s*\(|create_function\s*\(|'
			. 'preg_replace\s*\([^)]*/[a-zA-Z]*e[a-zA-Z]*[\'"]~',
		'Regex injection (var pattern)' => '~preg_(match|replace|match_all|split)\s*\(\s*[^,]*\$~',
		'Sink: OS command' => '~\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\(|escapeshellcmd~',
		'Weak crypto compare' => '~(md5|sha1|hash_hmac|crc32)\s*\([^)]*\)\s*(==|!=)~',
		'Insecure TLS' => '~CURLOPT_SSL_VERIFYPEER|CURLOPT_SSL_VERIFYHOST|verify\s*=>\s*false~',
		'Sink: deserialize' => '~\bunserialize\s*\(~',
		'Sink: include/require var' => '~\b(include|require)(_once)?\s*[\(\s]*\$~',
		'Sink: SQL' => '~CDatabase::Query|->Query\s*\(\s*"[^"]*\$|'
			. 'Application::getConnection|getConnection\(\)->query\s*\(~',
		'Sink: HTML echo of request' => '~<\?=\s*\$_(GET|POST|REQUEST)|echo\s+\$_(GET|POST|REQUEST)~',
		'Sink: file ops on var' => '~file_get_contents\s*\(\s*\$|'
			. 'file_put_contents\s*\(\s*\$|fopen\s*\(\s*\$|unlink\s*\(\s*\$|'
			. 'IncludeFile\s*\(\s*\$~',
		'Sink: SSRF' => '~CHTTP|HttpClient|curl_setopt|curl_exec~',
		'Sink: file upload' => '~move_uploaded_file~',
		'Escaping (context)' => '~htmlspecialcharsbx|htmlspecialchars\s*\(~',
		'Sink: SSTI' => '~new\s+\\\\?Twig|Twig\\\\Environment|createTemplate\s*\(|'
			. 'Smarty|->fetch\s*\(\s*\$|->display\s*\(\s*\$~',
		'Sink: XXE' => '~simplexml_load_(string|file)|DOMDocument|->loadXML|XMLReader|'
			. 'xml_parse|libxml_disable_entity_loader|LIBXML_DTDLOAD|LIBXML_NOENT~',
		'Sink: Open Redirect' => '~LocalRedirect\s*\(\s*\$|'
			. 'LocalRedirect\s*\([^)]*\$_(GET|POST|REQUEST)|'
			. 'header\s*\(\s*[\'"]Location:|->redirect\s*\(\s*\$~',
		'Sink: Header Injection' => '~\bmail\s*\(|->setHeader|AddHeader~',
		'Hardcoded secrets' => '~(api[_-]?key|token|secret|password|Bearer)\s*[=:]\s*[\'"][A-Za-z0-9_\-.]{16,}~',
		'Auth checks' => '~IsAuthorized|GetGroupRight|check_bitrix_sessid|'
			. 'ActionFilter\\\\Authentication|ActionFilter\\\\Csrf~',
		'Loader' => '~Loader::includeModule~',
		'SAFETY: unserialize of request' => '~unserialize\s*\(\s*\$_~',
		'SAFETY: direct request echo' => '~<\?=\s*\$_(GET|POST|REQUEST|COOKIE)~',
	];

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
				'path' => [
					'description' => $this->loc('PARAM_PATH'),
					'minLength' => 1,
					'type' => 'string',
				],
			],
			'required' => ['path'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'categories' => [
					'items' => [
						'properties' => [
							'count' => ['type' => 'integer'],
							'items' => [
								'additionalProperties' => ['type' => 'string'],
								'type' => 'object',
							],
							'name' => ['type' => 'string'],
							'truncated' => ['type' => 'boolean'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'module' => [
					'properties' => [
						'code' => ['type' => 'string'],
						'path' => ['type' => 'string'],
						'version' => ['type' => ['string', 'null']],
						'version_date' => ['type' => ['string', 'null']],
					],
					'type' => 'object',
				],
				'scanned_files' => ['type' => 'integer'],
				'target_files' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'total_signals' => ['type' => 'integer'],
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
			$this->loc('HINT_MODULE'),
			$this->loc('HINT_TARGETS'),
			$this->loc('HINT_SIGNALS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/modules/vendor.module'];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$path = trim((string)($params['path'] ?? ''));

		if ($path === '') {
			throw new CommandException($this->loc('ERROR_PATH'));
		}

		$absolute = FileData::resolveExisting($path);

		if (!is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		$versionFile = $absolute . '/install/version.php';

		if (!is_file($versionFile) || !is_readable($versionFile)) {
			throw new CommandException($this->loc('ERROR_VERSION_FILE'));
		}

		$version = $this->parseVersion($versionFile);
		$targetFiles = [];
		$hits = [];
		$truncated = [];

		foreach (array_keys(self::PATTERNS) as $name) {
			$hits[$name] = [];
		}

		$this->scanDirectory($absolute, $absolute, $targetFiles, $hits, $truncated);
		sort($targetFiles);

		if ($targetFiles === []) {
			throw new CommandException($this->loc('ERROR_NO_CODE'));
		}

		$categories = [];
		$total = 0;

		foreach (self::PATTERNS as $name => $pattern) {
			$items = $hits[$name];

			if ($items === []) {
				continue;
			}

			$total += count($items);
			$categories[] = [
				'count' => count($items),
				'items' => $items,
				'name' => $name,
				'truncated' => isset($truncated[$name]),
			];
		}

		return [
			'categories' => $categories,
			'module' => [
				'code' => basename($absolute),
				'path' => FileData::relative($absolute),
				'version' => $version['version'],
				'version_date' => $version['date'],
			],
			'scanned_files' => count($targetFiles),
			'target_files' => $targetFiles,
			'total_signals' => $total,
		];
	}

	/**
	 * @param list<string> $targetFiles
	 * @param array<string, array<string, string>> $hits
	 * @param array<string, bool> $truncated
	 */
	private function scanDirectory(
		string $root,
		string $directory,
		array &$targetFiles,
		array &$hits,
		array &$truncated,
	): void {
		$iterator = new DirectoryIterator($directory);

		foreach ($iterator as $item) {
			if ($item->isDot() || $item->isLink()) {
				continue;
			}

			$path = $item->getPathname();

			if ($item->isDir()) {
				if (!in_array($item->getFilename(), self::IGNORED_DIRS, true)) {
					$this->scanDirectory($root, $path, $targetFiles, $hits, $truncated);
				}

				continue;
			}

			$relative = $this->relative($root, $path);
			$name = strtolower($item->getFilename());
			$suffix = strtolower($item->getExtension());

			if (!in_array($suffix, self::CODE_SUFFIXES, true)) {
				continue;
			}

			if (
				str_contains($name, '.min.')
				|| in_array($name, ['package-lock.json', 'yarn.lock', 'composer.lock', 'poetry.lock'], true)
			) {
				continue;
			}

			if ($item->getSize() > self::MAX_FILE_BYTES) {
				continue;
			}

			$data = file_get_contents($path);

			if (!is_string($data)) {
				continue;
			}

			if (str_contains(substr($data, 0, 4096), "\0")) {
				continue;
			}

			$targetFiles[] = $relative;

			$lines = preg_split('/\R/', $data);

			if (!is_array($lines)) {
				continue;
			}

			foreach ($lines as $index => $line) {
				foreach (self::PATTERNS as $category => $pattern) {
					if (count($hits[$category]) >= self::MAX_MATCHES_PER_CATEGORY) {
						$truncated[$category] = true;
						continue;
					}

					if (preg_match($pattern, $line) !== 1) {
						continue;
					}

					$hits[$category][$relative . ':' . ($index + 1)] = mb_substr(
						Encoding::toUtf8(trim($line)),
						0,
						self::SNIPPET_LENGTH
					);
				}
			}
		}
	}

	/**
	 * Get a path relative to the module root.
	 */
	private function relative(string $root, string $path): string
	{
		$root = rtrim(str_replace('\\', '/', $root), '/');
		$path = str_replace('\\', '/', $path);

		if (str_starts_with($path, $root . '/')) {
			return substr($path, strlen($root) + 1);
		}

		return $path;
	}

	/**
	 * @return array{version: string|null, date: string|null}
	 */
	private function parseVersion(string $file): array
	{
		$content = file_get_contents($file);

		if (!is_string($content)) {
			return ['version' => null, 'date' => null];
		}

		$version = null;
		$date = null;

		if (preg_match('~["\']VERSION["\']\s*=>\s*["\']([^"\']+)["\']~', $content, $match) === 1) {
			$version = trim($match[1]);
		}

		if (preg_match('~["\']VERSION_DATE["\']\s*=>\s*["\']([^"\']+)["\']~', $content, $match) === 1) {
			$date = trim($match[1]);
		}

		return ['version' => $version, 'date' => $date];
	}
}

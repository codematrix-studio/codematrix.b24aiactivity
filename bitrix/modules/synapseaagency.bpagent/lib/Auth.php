<?php

namespace Synapsea\BpAgent;

use Synapsea\BpAgent\Model\TokenTable;

/**
 * Предъявленный ключ и то, что он разрешает.
 */
class Auth
{
	public const SCOPE_READ = 'templates:read';
	public const SCOPE_WRITE = 'templates:write';
	public const SCOPE_WRITE_CODE = 'templates:write_code';
	public const SCOPE_CREATE = 'templates:create';
	public const SCOPE_RUN = 'runs:start';
	public const SCOPE_RUN_AS = 'runs:as_user';
	public const SCOPE_DIRECTORY = 'directory:read';

	public const ALL_SCOPES = [
		self::SCOPE_READ,
		self::SCOPE_WRITE,
		self::SCOPE_WRITE_CODE,
		self::SCOPE_CREATE,
		self::SCOPE_RUN,
		self::SCOPE_RUN_AS,
		self::SCOPE_DIRECTORY,
	];

	private function __construct(
		public readonly int $id,
		public readonly string $title,
		private readonly array $scopes,
		private readonly ?array $documentTypes,
		private readonly ?array $templateIds,
		private readonly int $ownerId = 0
	)
	{}

	/**
	 * Разобрать заголовок Authorization.
	 * Возвращает null, если ключа нет или он не опознан — вызывающий
	 * сам решает, отдать 401 или 403.
	 */
	public static function fromHeaders(array $headers): ?self
	{
		$raw = '';
		foreach ($headers as $name => $value)
		{
			if (strcasecmp($name, 'Authorization') === 0)
			{
				$raw = (string)$value;
				break;
			}
		}

		if (!preg_match('/^Bearer\s+(\S+)$/i', trim($raw), $m))
		{
			return null;
		}

		$row = TokenTable::findByToken($m[1]);
		if (!$row)
		{
			return null;
		}

		TokenTable::touch((int)$row['ID']);

		return new self(
			(int)$row['ID'],
			(string)$row['TITLE'],
			$row['SCOPES'],
			$row['DOCUMENT_TYPES'],
			$row['TEMPLATE_IDS'],
			(int)($row['CREATED_BY'] ?? 0)
		);
	}

	public function scopes(): array
	{
		return $this->scopes;
	}

	public function ownerId(): int
	{
		return $this->ownerId;
	}

	public function has(string $scope): bool
	{
		return in_array($scope, $this->scopes, true);
	}

	/**
	 * Область действия ключа. Пустые списки означают «без ограничений»,
	 * непустые — жёсткий белый список.
	 *
	 * Проверяется по обоим признакам сразу: если заданы и типы документов,
	 * и конкретные ID, шаблон должен пройти оба условия. Так менеджеру
	 * можно выдать ключ на три шаблона одной воронки, а не на всю воронку.
	 */
	public function allowsTemplate(int $id, ?string $documentType): bool
	{
		if ($this->templateIds !== null && !in_array($id, $this->templateIds, true))
		{
			return false;
		}

		if ($this->documentTypes !== null)
		{
			if ($documentType === null || !in_array($documentType, $this->documentTypes, true))
			{
				return false;
			}
		}

		return true;
	}

	public function scopeDescription(): array
	{
		return [
			'document_types' => $this->documentTypes,
			'template_ids' => $this->templateIds,
		];
	}
}

<?php

declare(strict_types=1);

namespace WD\AI\Command;

use WD\AI\Localization\Loc;
use WD\AI\Security\Exception\AccessDeniedException;

/**
 * Base class of all commands.
 *
 * `execute()` is final: it enforces the execution mode, so a command cannot
 * bypass the check by overriding it. Commands implement `doExecute()` only and
 * must check the Bitrix rights of the objects they touch.
 */
abstract class AbstractCommand
{
	public const MODE_ACTION = 'action';

	public const MODE_PLAN = 'plan';

	/**
	 * Human readable command title.
	 * @return string
	 */
	abstract public function getTitle(): string;

	/**
	 * Description written for the AI provider.
	 * @return string
	 */
	abstract public function getDescription(): string;

	/**
	 * JSON Schema of the input parameters.
	 * @return array<string, mixed>
	 */
	abstract public function getParameters(): array;

	/**
	 * JSON Schema of the result.
	 * @return array<string, mixed>
	 */
	abstract public function getResult(): array;

	/**
	 * Practical usage hints for the AI provider.
	 *
	 * Hints explain order of calls, constraints and common mistakes; they are
	 * not part of the JSON Schema.
	 *
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [];
	}

	/**
	 * Example arguments for the AI provider.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getExample(): ?array
	{
		return null;
	}

	/**
	 * Execute the command through the Security Gateway.
	 *
	 * @param array<mixed> $params
	 * @throws AccessDeniedException
	 * @throws CommandAccessDeniedException
	 * @throws CommandException
	 * @return array<mixed>
	 */
	final public function execute(array $params, string $mode): array
	{
		if ($mode !== self::MODE_ACTION && $this->isMutating()) {
			throw new AccessDeniedException('Command is not allowed in plan mode.');
		}

		return $this->doExecute($params);
	}

	/**
	 * Get a lang message of the command class.
	 *
	 * @param array<string, scalar|null>|null $replace
	 * @return string
	 */
	protected function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: static::class);
	}

	/**
	 * Check the command changes data.
	 * @return bool
	 */
	final public function isMutating(): bool
	{
		return CommandAttribute::of($this) instanceof MutatingCommand;
	}

	/**
	 * Prepare the result for the audit log.
	 *
	 * Commands may remove bulky or untrusted fields while keeping metadata.
	 *
	 * @param array<mixed> $result
	 * @return array<mixed>
	 */
	public function getAuditResult(array $result): array
	{
		return $result;
	}

	/**
	 * Prepare the parameters for the audit log.
	 *
	 * Commands must remove secrets such as passwords.
	 *
	 * @param array<mixed> $params
	 * @return array<mixed>
	 */
	public function getAuditParams(array $params): array
	{
		return $params;
	}

	/**
	 * Perform the command action.
	 *
	 * @param array<mixed> $params
	 * @return array<mixed>
	 */
	abstract protected function doExecute(array $params): array;
}

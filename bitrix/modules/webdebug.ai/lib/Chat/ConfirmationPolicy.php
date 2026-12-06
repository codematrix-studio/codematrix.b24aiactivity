<?php

declare(strict_types=1);

namespace WD\AI\Chat;

/**
 * Decides whether a command call must be confirmed by the user.
 *
 * The policy comes from the configuration (`system.confirm`) and can be
 * overridden per conversation. A command approved for the task or the whole
 * conversation is not asked again.
 */
final class ConfirmationPolicy
{
	public const ALL = 'all';

	public const NEVER = 'never';

	public const WRITES = 'writes';

	private const POLICIES = [self::ALL, self::NEVER, self::WRITES];

	/**
	 * Normalize an unknown policy to the safe default.
	 * @return string
	 */
	public static function normalize(string $policy): string
	{
		return in_array($policy, self::POLICIES, true) ? $policy : self::WRITES;
	}

	/**
	 * Check the command call requires confirmation.
	 *
	 * @param list<string> $taskApprovals
	 * @param list<string> $conversationApprovals
	 * @return bool
	 */
	public static function requiresConfirmation(
		string $policy,
		bool $mutating,
		string $command,
		array $taskApprovals,
		array $conversationApprovals,
	): bool {
		$policy = self::normalize($policy);
		$required = $policy === self::ALL || ($policy === self::WRITES && $mutating);

		if (!$required) {
			return false;
		}

		return !in_array($command, $taskApprovals, true)
			&& !in_array($command, $conversationApprovals, true);
	}
}

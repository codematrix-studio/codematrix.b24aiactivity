<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Command\AbstractCommand;

/**
 * Normalizes provider actions before the step is executed.
 */
final class ActionNormalizer
{
	/**
	 * Normalize mode switch requests before the step is executed.
	 *
	 * Only a switch to action mode is meaningful. A switch to plan, to the
	 * active mode or to an unknown mode is treated as the assistant reply so
	 * the task cannot hang without a mode switch button.
	 *
	 * @param list<Action> $actions
	 * @return list<Action>
	 */
	public static function normalizeModeSwitches(array $actions, string $mode): array
	{
		$result = [];

		foreach ($actions as $action) {
			if (
				$action->type === Action::TYPE_SWITCH_MODE
				&& (
					$action->mode !== AbstractCommand::MODE_ACTION
					|| $action->mode === $mode
				)
			) {
				$result[] = new Action(
					Action::TYPE_MESSAGE,
					$action->text,
					title: $action->title
				);
				continue;
			}

			$result[] = $action;
		}

		return $result;
	}
}

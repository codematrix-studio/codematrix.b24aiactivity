<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Change;

/**
 * Subscriber of change journal events.
 */
interface ChangeSubscriberInterface
{
	public function onChange(ChangeEvent $event): void;
}

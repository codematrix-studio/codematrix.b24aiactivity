<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Audit;

/**
 * Subscriber of security audit events.
 */
interface AuditSubscriberInterface
{
	public function onAudit(AuditEvent $event): void;
}

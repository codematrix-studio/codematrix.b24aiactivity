<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Command;

/**
 * Public command contract of a plugin.
 */
interface PluginCommandInterface
{
	public function getId(): string;

	public function getTitle(): string;

	public function getDescription(): string;

	/**
	 * @return array<string, mixed>
	 */
	public function getParameters(): array;

	/**
	 * @return array<string, mixed>
	 */
	public function getResult(): array;

	public function isMutating(): bool;

	/**
	 * @return list<string>
	 */
	public function getHints(): array;

	/**
	 * @return array<string, mixed>|null
	 */
	public function getExample(): ?array;

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public function execute(array $params): array;
}

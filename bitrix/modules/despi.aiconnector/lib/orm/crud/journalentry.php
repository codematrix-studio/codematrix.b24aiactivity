<?php




namespace Despi\Aiconnector\Orm\Crud;

use \Despi\Aiconnector\Core\Journal\Core\JournalAction;

final class JournalEntry
{
	


	private function __construct(
		public readonly ?string $action,
		public readonly array $payload,
		public readonly bool $skip,
		public readonly ?int $profileIdOverride = null,
	) {}

	






	public static function for(array $payload = []): self
	{
		return new self(null, $payload, false);
	}

	






	public static function withAction(string|JournalAction $action, array $payload = []): self
	{
		$value = $action instanceof JournalAction ? $action->value : $action;
		return new self($value, $payload, false);
	}

	






	public function withProfileId(int $profileId): self
	{
		return new self($this->action, $this->payload, $this->skip, $profileId);
	}

	



	public static function skip(): self
	{
		return new self(null, [], true);
	}
}

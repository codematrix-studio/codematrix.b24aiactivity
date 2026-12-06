<?php


namespace Despi\Aiconnector\Core\Debug;

trait Logging
{
	private ?Loger $logger = null;
	
	public function setLogger(Loger $logger): void
	{
		$this->logger = $logger;
	}

	public function addSuccessMessage(string $msg = ''): void
	{
		$this->logger?->addMessage($msg, Message::TYPE_SUCCESS);
	}

	public function addWarningMessage(string $msg = ''): void
	{
		$this->logger?->addMessage($msg, Message::TYPE_WARNING);
	}

	public function addInfoMessage(string $msg = ''): void
	{
		$this->logger?->addMessage($msg, Message::TYPE_INFO);
	}

	public function addErrorMessage(string $msg = ''): void
	{
		$this->logger?->addMessage($msg, Message::TYPE_ERROR);
	}

	


	public function addMessageArray(array $msgs = [], string $type = Message::TYPE_INFO): void
	{
		$this->logger?->addMessageArray($msgs, $type);
	}

	public function addFinishMessage(string $msg = ''): void
	{
		$this->logger?->addFinishMessage($msg);
	}

	public function exportLog(string $msg = ''): void
	{
		$this->logger?->exportLog($msg);
	}

	public function getLogger(): ?Loger
	{
		return $this->logger;
	}
}
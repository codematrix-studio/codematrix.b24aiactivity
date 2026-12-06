<?php


namespace Despi\Aiconnector\Core\Debug;

class Loger
{
    
    private array $messageArray = [];
    
    private array $errorMessageArray = [];
    private float $timeStart = 0;

    public function __construct()
    {
        $this->timeStart = microtime(true);
    }

    public function addSuccessMessage(string $msg = ''): void
    {
        $this->addMessage($msg, Message::TYPE_SUCCESS);
    }

    public function addWarningMessage(string $msg = ''): void
    {
        $this->addMessage($msg, Message::TYPE_WARNING);
    }

    public function addInfoMessage(string $msg = ''): void
    {
        $this->addMessage($msg, Message::TYPE_INFO);
    }

    public function addErrorMessage(string $msg = ''): void
    {
        $this->addMessage($msg, Message::TYPE_ERROR);
    }

    public function addFinishMessage(string $msg = ''): void
    {
        if ($this->hasErrors()) {
            $this->addInfoMessage($msg);
        } else {
            $this->addSuccessMessage($msg);
        }
    }

    public function addMessage(string $msg = '', string $type = Message::TYPE_INFO): static
    {
        $message = new Message($msg, $type);
        if ($message->isValid()) {
            $this->messageArray[] = $message;
            if ($type === Message::TYPE_ERROR) {
                $this->errorMessageArray[] = $message;
            }
        }
        return $this;
    }

    


    public function addMessageArray(array $msgs = [], string $type = Message::TYPE_INFO): static
    {
        foreach ($msgs as $msg) {
            if ($msg instanceof Message && $msg->isValid()) {
                $this->messageArray[] = $msg;
                if ($type === Message::TYPE_ERROR) {
                    $this->errorMessageArray[] = $msg;
                }
            } else {
                
                $this->addMessage($msg, $type);
            }
        }
        return $this;
    }

    


    public function addErrorMessageArray(array $msgs = []): void
    {
        $this->addMessageArray($msgs, Message::TYPE_ERROR);
    }

    


    public function getMessageArray(): array
    {
        return $this->messageArray;
    }

    


    public function getErrorMessageArray(): array
    {
        return $this->errorMessageArray;
    }

    public function hasMessages(): bool
    {
        return count($this->messageArray) > 0;
    }

    public function hasErrors(): bool
    {
        return count($this->errorMessageArray) > 0;
    }

    public function getLogTime(): float
    {
        return round(microtime(true) - $this->timeStart, 4);
    }

    public function exportLog(string $headMsg = ''): void
    {
        (new Writer($headMsg))->setLogerMessages($this->getMessageArray())->exportLog();
        FileController::getInstance()->runScheduledCleanup();
    }
}

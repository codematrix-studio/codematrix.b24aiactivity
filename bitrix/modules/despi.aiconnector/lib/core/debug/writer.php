<?php


namespace Despi\Aiconnector\Core\Debug;

class Writer
{
    private string $headMessage = '';
    private string $logFileName = '';
    
    private array $logMessages = [];

    public function __construct(string $headMessage = '')
    {
        if (empty($headMessage)) {
            $headMessage = 'DEBUG';
        }
        $this->headMessage = $headMessage;
    }

    


    public function setLogerMessages(array $messages = []): static
    {
        if (count($messages) > 0) {
            $this->logMessages = array_merge($this->logMessages, $messages);
        }
        return $this;
    }

    public function setLogFileName(string $logFileName = ''): static
    {
        $this->logFileName = $logFileName;
        return $this;
    }

    public function exportLog(): static
    {
        $dateTime = new \DateTime();

        $file = new File($this->logFileName);

        $file->open();
        $file->write(self::escapeMarkers($this->headMessage) . ' >>> ' . $dateTime->format('d.m.Y H:i:s'));
        if (count($this->logMessages) > 0) {
            foreach($this->logMessages as $msg){
                if($msg instanceof Message && $msg->isValid()){
                    $file->write(self::escapeMarkers($msg->getText()) . ' >>> ' . self::escapeMarkers($msg->getType()));
                } else if(gettype($msg) === 'string') {
                    $file->write(self::escapeMarkers($msg) . ' >>> ' . Message::TYPE_INFO);
                }
            }
        }
        $file->write('<<<>>>');
        $file->close();

        if ($file->isMaxFileSize()) {
            $file->refreshFile();
        }

        return $this;
    }

    









    private static function escapeMarkers(string $text): string
    {
        return str_replace('>>>', '> > >', $text);
    }
}

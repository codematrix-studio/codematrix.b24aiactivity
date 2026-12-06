<?php


namespace Despi\Aiconnector\Core\Debug;

class Message
{
   public const TYPE_MAIN = 'main';
   public const TYPE_ERROR = 'error';
   public const TYPE_INFO = 'info';
   public const TYPE_WARNING = 'warning';
   public const TYPE_SUCCESS = 'success';

   private string $msg = '';
   private string $type = '';

   function __construct(string $msg = '', string $type = '')
   {
      $this->msg = $msg;
      $this->type = $type;
   }

   public static function addError(string $msg): self
   {
      return new self($msg, self::TYPE_ERROR);
   }

   public static function addWarning(string $msg): self
   {
      return new self($msg, self::TYPE_WARNING);
   }

   public static function addInfo(string $msg): self
   {
      return new self($msg, self::TYPE_INFO);
   }

   public static function addMain(string $msg): self
   {
      return new self($msg, self::TYPE_MAIN);
   }

   public static function addSuccess(string $msg): self
   {
      return new self($msg, self::TYPE_SUCCESS);
   }

   public function getText(): string
   {
      return $this->msg;
   }

   public function getType(): string
   {
      return $this->type;
   }

   public function isValid(): bool
   {
      return !empty($this->msg) && !empty($this->type);
   }
}
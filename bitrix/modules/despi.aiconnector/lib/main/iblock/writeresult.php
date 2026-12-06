<?php


namespace Despi\Aiconnector\Main\Iblock;

final class WriteResult
{
    public function __construct(
        public readonly bool $success,
        public readonly mixed $previousValue,
        public readonly ?string $error = null,
        public readonly ?string $previousTextType = null,
        public readonly ?string $writtenValue = null,
    ) {
    }

    



    public static function ok(mixed $previousValue, ?string $previousTextType = null, ?string $writtenValue = null): self
    {
        return new self(true, $previousValue, null, $previousTextType, $writtenValue);
    }

    public static function fail(mixed $previousValue, string $error, ?string $previousTextType = null): self
    {
        return new self(false, $previousValue, $error, $previousTextType);
    }

    


    public function toArray(): array
    {
        $data = [
            'success' => $this->success,
            'previousValue' => $this->previousValue,
        ];
        if ($this->error !== null) {
            $data['error'] = $this->error;
        }
        if ($this->previousTextType !== null) {
            $data['previousTextType'] = $this->previousTextType;
        }
        return $data;
    }
}

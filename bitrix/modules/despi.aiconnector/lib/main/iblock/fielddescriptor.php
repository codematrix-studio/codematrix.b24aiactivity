<?php


namespace Despi\Aiconnector\Main\Iblock;

use Despi\Aiconnector\Main\Enum\IblockFieldPlace;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;

final class FieldDescriptor
{
    public readonly IblockFieldPlace $place;

    


    public readonly array $extraFields;

    


    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly IblockFieldTypes $type,
        public readonly bool $isAttribute,
        public readonly bool $isReadOnly = false,
        public readonly bool $isFile = false,
        public readonly bool $multiple = false,
        ?IblockFieldPlace $place = null,
        array $extraFields = [],
    ) {
        $this->place = $place ?? ($isAttribute ? IblockFieldPlace::Property : IblockFieldPlace::Field);
        $this->extraFields = $extraFields;
    }

    


    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'place' => $this->place->value,
            'is_attribute' => $this->isAttribute,
        ];

        if ($this->isReadOnly) {
            $data['is_read_only'] = true;
        }
        if ($this->isFile) {
            $data['is_file'] = true;
        }
        if ($this->multiple) {
            $data['multiple'] = true;
        }

        $extra = [];
        foreach ($this->extraFields as $key => $value) {
            if ($value === true) {
                $extra[$key] = true;
            }
        }
        if ($extra !== []) {
            $data['extra_fields'] = $extra;
        }

        return $data;
    }
}

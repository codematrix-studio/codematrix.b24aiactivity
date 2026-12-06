<?php


namespace Despi\Aiconnector\Main\Filter\Condition;

class FilterCondition
{
    public readonly string $field;
    public readonly Operator $operator;
    public readonly mixed $value;

    public function __construct(
        string $field,
        Operator $operator,
        mixed $value = null,
    ) {
        if ($operator->needsValue() && $value === null) {
            throw new \InvalidArgumentException(
                "Operator {$operator->value} requires a value for field {$field}"
            );
        }

        $this->field = $field;
        $this->operator = $operator;
        $this->value = $value;
    }

    


    public static function fromArray(array $data): self
    {
        return new self(
            field: $data['field'],
            operator: Operator::from($data['operator']),
            value: $data['value'] ?? null,
        );
    }

    
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'operator' => $this->operator->value,
            'value' => $this->value,
        ];
    }

    


    public function toBitrixFilter(): array
    {
        $prefix = $this->operator->toBitrixPrefix();
        $key = $prefix . $this->field;

        $value = match ($this->operator) {
            Operator::Empty => false,
            Operator::NotEmpty => false,
            Operator::In => (array)$this->value,
            default => $this->value,
        };

        return ['key' => $key, 'value' => $value];
    }
}

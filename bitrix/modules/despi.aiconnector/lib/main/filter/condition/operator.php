<?php


namespace Despi\Aiconnector\Main\Filter\Condition;

enum Operator: string
{
    case Equal = 'eq';
    case NotEqual = 'neq';
    case Contains = 'contains';
    case NotContains = 'not_contains';
    case Empty = 'empty';
    case NotEmpty = 'not_empty';
    case GreaterThan = 'gt';
    case LessThan = 'lt';
    case GreaterThanOrEqual = 'gte';
    case LessThanOrEqual = 'lte';
    case Range = 'range';
    case In = 'in';

    public function needsValue(): bool
    {
        return match ($this) {
            self::Empty, self::NotEmpty => false,
            default => true,
        };
    }

    



    public function forEmptyValue(): self
    {
        return match ($this) {
            self::Equal => self::Empty,
            self::NotEqual => self::NotEmpty,
            default => $this,
        };
    }

    


    public static function fromSettingsCondition(string $condition): self
    {
        return match ($condition) {
            'equals' => self::Equal,
            'not_equals' => self::NotEqual,
            'contains' => self::Contains,
            'not_contains' => self::NotContains,
            'empty' => self::Empty,
            'not_empty' => self::NotEmpty,
            'greater_than' => self::GreaterThan,
            'less_than' => self::LessThan,
            'greater_than_or_equal' => self::GreaterThanOrEqual,
            'less_than_or_equal' => self::LessThanOrEqual,
            'range' => self::Range,
            'in' => self::In,
            default => throw new \InvalidArgumentException("Unknown filter condition: {$condition}"),
        };
    }

    public function toBitrixPrefix(): string
    {
        return match ($this) {
            self::Equal => '=',
            self::NotEqual => '!=',
            self::Contains => '%',
            self::NotContains => '!%',
            self::Empty => '',
            self::NotEmpty => '!',
            self::GreaterThan => '>',
            self::LessThan => '<',
            self::GreaterThanOrEqual => '>=',
            self::LessThanOrEqual => '<=',
            self::Range => '><',
            self::In => '=',
        };
    }
}

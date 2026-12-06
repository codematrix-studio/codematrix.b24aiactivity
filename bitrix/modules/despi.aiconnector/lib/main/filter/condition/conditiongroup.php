<?php


namespace Despi\Aiconnector\Main\Filter\Condition;

class ConditionGroup
{
    
    private array $items = [];

    public function __construct(
        private string $logic = 'AND',
    ) {
        if (!in_array($this->logic, ['AND', 'OR'], true)) {
            throw new \InvalidArgumentException("Logic must be AND or OR, got: {$this->logic}");
        }
    }

    public function getLogic(): string
    {
        return $this->logic;
    }

    
    public function getItems(): array
    {
        return $this->items;
    }

    public function addCondition(FilterCondition $condition): self
    {
        $this->items[] = $condition;
        return $this;
    }

    public function addGroup(self $group): self
    {
        $this->items[] = $group;
        return $this;
    }

    public function isEmpty(): bool
    {
        return count($this->items) === 0;
    }

    


    public function toBitrixFilter(): array
    {
        $filter = [];

        if ($this->logic === 'OR') {
            $orItems = [];
            foreach ($this->items as $item) {
                if ($item instanceof FilterCondition) {
                    $bf = $item->toBitrixFilter();
                    $orItems[$bf['key']] = $bf['value'];
                } else {
                    $subFilter = $item->toBitrixFilter();
                    foreach ($subFilter as $k => $v) {
                        $orItems[$k] = $v;
                    }
                }
            }
            $orItems['LOGIC'] = 'OR';
            $filter[] = $orItems;
            return $filter;
        }

        foreach ($this->items as $item) {
            if ($item instanceof FilterCondition) {
                $bf = $item->toBitrixFilter();
                $filter[$bf['key']] = $bf['value'];
            } else {
                $subFilter = $item->toBitrixFilter();
                if (!empty($subFilter)) {
                    $filter[] = $subFilter;
                }
            }
        }

        return $filter;
    }

    


    public static function fromArray(array $data): self
    {
        $group = new self($data['logic'] ?? 'AND');

        $items = $data['items'] ?? [];

        foreach ($items as $item) {
            if (isset($item['logic']) && is_string($item['logic'])) {
                $rawItems = isset($item['items']) && is_array($item['items']) ? array_values($item['items']) : [];
                
                $subItems = array_filter($rawItems, 'is_array');
                $group->addGroup(self::fromArray(['logic' => $item['logic'], 'items' => $subItems]));
            } elseif (isset($item['field'], $item['operator']) && is_string($item['field']) && is_string($item['operator'])) {
                $condData = [
                    'field' => $item['field'],
                    'operator' => $item['operator'],
                ];
                if (array_key_exists('value', $item)) {
                    $condData['value'] = $item['value'];
                }
                $group->addCondition(FilterCondition::fromArray($condData));
            }
        }

        return $group;
    }

    
    public function toArray(): array
    {
        $items = [];
        foreach ($this->items as $item) {
            $items[] = $item->toArray();
        }

        return [
            'logic' => $this->logic,
            'items' => $items,
        ];
    }
}

<?php



namespace Despi\Aiconnector\Core\Services\System\EntityAdapter;

class EntityAdapterService
{
    
    private array $data = [];
    
    private ?\Closure $dataProvider = null;
    private bool $dataLoaded = false;

    private function __construct() {}

    
    public static function fromArray(array $data): self
    {
        $instance = new self();
        $instance->data = $data;
        $instance->dataLoaded = true;
        return $instance;
    }

    public static function fromCallable(callable $dataProvider): self
    {
        $instance = new self();
        $instance->dataProvider = $dataProvider instanceof \Closure 
            ? $dataProvider 
            : \Closure::fromCallable($dataProvider);
        return $instance;
    }

    private function loadData(): void
    {
        if ($this->dataLoaded) {
            return;
        }

        if ($this->dataProvider !== null) {
            $this->data = ($this->dataProvider)();
        }

        $this->dataLoaded = true;
    }

    
    public function getList(array $params = []): EntityAdapterResult
    {
        $this->loadData();

        $filterRaw = $params['filter'] ?? [];
        $filter = is_array($filterRaw) ? $filterRaw : [];
        $limitRaw = $params['limit'] ?? 0;
        $limit = is_int($limitRaw) ? $limitRaw : (is_scalar($limitRaw) ? (int)$limitRaw : 0);
        $offsetRaw = $params['offset'] ?? 0;
        $offset = is_int($offsetRaw) ? $offsetRaw : (is_scalar($offsetRaw) ? (int)$offsetRaw : 0);

        $filtered = $this->applyFilter($this->data, $filter);

        if ($offset > 0) {
            $filtered = array_slice($filtered, $offset);
        }

        if ($limit > 0) {
            $filtered = array_slice($filtered, 0, $limit);
        }

        
        return new EntityAdapterResult($filtered);
    }

    
    public function count(array $filter = []): int
    {
        $this->loadData();

        if (empty($filter)) {
            return count($this->data);
        }

        return count($this->applyFilter($this->data, $filter));
    }

    




    private function applyFilter(array $data, array $filter): array
    {
        if (empty($filter)) {
            return $data;
        }

        return array_filter($data, function (mixed $item) use ($filter): bool {
            if (!is_array($item)) {
                return false;
            }
            return $this->filterItem($item, $filter);
        });
    }

    



    private function filterItem(array $item, array $filter): bool
    {
        
        $typedItem = $item;
        foreach ($filter as $key => $filterValue) {
            if (!$this->matchFilter($typedItem, $key, $filterValue)) {
                return false;
            }
        }
        return true;
    }

    
    private function matchFilter(array $item, string $key, mixed $value): bool
    {
        $operator = '';
        $fieldName = $key;

        
        if (str_starts_with($key, '!%')) {
            $operator = '!%';
            $fieldName = substr($key, 2);
        } elseif (str_starts_with($key, '!')) {
            $operator = '!';
            $fieldName = substr($key, 1);
        } elseif (str_starts_with($key, '%')) {
            $operator = '%';
            $fieldName = substr($key, 1);
        } elseif (str_starts_with($key, '=')) {
            $operator = '=';
            $fieldName = substr($key, 1);
        }

        if (!array_key_exists($fieldName, $item)) {
            return false;
        }

        $itemValue = $item[$fieldName];

        switch ($operator) {
            case '%':
                
                return mb_stripos(is_scalar($itemValue) || $itemValue === null ? (string)$itemValue : '', is_scalar($value) || $value === null ? (string)$value : '') !== false;

            case '!':
                
                return $itemValue != $value;

            case '!%':
                
                return mb_stripos(is_scalar($itemValue) || $itemValue === null ? (string)$itemValue : '', is_scalar($value) || $value === null ? (string)$value : '') === false;

            case '=':
            default:
                
                return $itemValue == $value;
        }
    }
}

<?php



namespace Despi\Aiconnector\Core\Services\System\EntityAdapter;

class EntityAdapterResult
{
    
    private array $data;
    private int $position = 0;

    
    public function __construct(array $data)
    {
        $this->data = array_values($data);
    }

    
    public function fetch(): ?array
    {
        if ($this->position >= count($this->data)) {
            return null;
        }

        return $this->data[$this->position++];
    }

    
    public function fetchAll(): array
    {
        return $this->data;
    }
}

<?php


namespace Despi\Aiconnector\Core\Tasker\Entity;

use Bitrix\Main\ArgumentNullException;

use Bitrix\Main\Result;
use Bitrix\Main\Error;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Storage\TaskerReader;




class TaskerCollection implements \Iterator, \Countable
{
    private string $lineId;

    
    private array $filter;

    
    private array $order;

    private ?int $limit;

    private ?int $offset;

    
    private array $tasks = [];

    private bool $isLoaded = false;

    private int $position = 0;

    private TaskerReader $reader;

    



    public function __construct(
        string $lineId = 'DEFAULT',
        array $filter = [],
        array $order = ['ID' => 'ASC'],
        ?int $limit = null,
        ?int $offset = null
    ) {
        if (empty($lineId)) {
            throw new ArgumentNullException('lineId');
        }

        $this->lineId = $lineId;
        $this->filter = $filter;
        $this->order = $order;
        $this->limit = $limit;
        $this->offset = $offset;
        $this->reader = new TaskerReader($lineId);
    }

    
    public static function createForActiveItems(string $lineId = 'DEFAULT', array $additionalFilter = []): self
    {
        $filter = array_merge([
            '!STATUS' => [
                TaskerItem::STATUS_COMPLETED,
                TaskerItem::STATUS_FAILED,
                TaskerItem::STATUS_CANCELLED,
            ],
            'IS_LOCKED' => false
        ], $additionalFilter);

        
        
        $filter[] = [
            'LOGIC' => 'OR',
            ['=NEXT_RETRY_AT' => null],
            ['<=NEXT_RETRY_AT' => new DateTime()],
        ];

        return new self($lineId, $filter);
    }

    





    public function count(): int
    {
        if (!$this->isLoaded) {
            $this->load();
        }

        return count($this->tasks);
    }

    
    public function countInDb(): int
    {
        return max(0, $this->reader->getCount($this->filter));
    }

    public function load(): Result
    {
        $result = new Result();

        try {
            $tasks = $this->reader->getList(
                $this->filter,
                $this->order,
                $this->limit,
                $this->offset
            );

            $this->tasks = [];
            foreach ($tasks as $taskData) {
                $this->tasks[] = new TaskerItem($taskData);
            }

            $this->isLoaded = true;
            $this->position = 0;

        } catch (\Throwable $e) {
            $result->addError(Error::createFromThrowable($e));
        }

        return $result;
    }

    public function reload(): Result
    {
        $this->isLoaded = false;
        return $this->load();
    }

    
    public function filter(array $additionalFilter): self
    {
        $newFilter = array_merge($this->filter, $additionalFilter);

        return new self(
            $this->lineId,
            $newFilter,
            $this->order,
            $this->limit,
            $this->offset
        );
    }

    public function limit(int $limit, ?int $offset = null): self
    {
        if ($limit <= 0) {
            throw new \Bitrix\Main\ArgumentException('Limit must be greater than 0', 'limit');
        }

        return new self(
            $this->lineId,
            $this->filter,
            $this->order,
            $limit,
            $offset ?? $this->offset
        );
    }

    
    public function orderBy(array $order): self
    {
        return new self(
            $this->lineId,
            $this->filter,
            $order,
            $this->limit,
            $this->offset
        );
    }

    public function getLineId(): string
    {
        return $this->lineId;
    }

    
    public function getFilter(): array
    {
        return $this->filter;
    }

    public function current(): ?TaskerItem
    {
        if (!$this->isLoaded) {
            $this->load();
        }

        return $this->tasks[$this->position] ?? null;
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        $this->position++;
    }

    public function rewind(): void
    {
        if (!$this->isLoaded) {
            $this->load();
        }

        $this->position = 0;
    }

    public function valid(): bool
    {
        if (!$this->isLoaded) {
            $this->load();
        }

        return isset($this->tasks[$this->position]);
    }

    








    public function addTask(array $data, int $maxAttempts, int $timeoutSeconds, string $tag = '', int $delaySeconds = 0, int $ttlSeconds = 0): Result
    {
        $result = new Result();

        try {
            $createResult = TaskerItem::create($this->lineId, $data, $maxAttempts, $timeoutSeconds, $tag, $delaySeconds, $ttlSeconds);

            if (!$createResult->isSuccess()) {
                $result->addErrors($createResult->getErrors());
                return $result;
            }

            
            $task = $createResult->getData()['task'];

            if ($this->isLoaded) {
                $this->tasks[] = $task;
            }

            $result->setData(['task' => $task]);

        } catch (\Throwable $e) {
            $result->addError(Error::createFromThrowable($e));
        }

        return $result;
    }
}

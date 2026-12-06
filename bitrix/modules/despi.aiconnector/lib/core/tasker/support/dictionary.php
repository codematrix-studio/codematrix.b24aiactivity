<?php


namespace Despi\Aiconnector\Core\Tasker\Support;





class Dictionary
	implements \ArrayAccess, \Iterator, \Countable, \JsonSerializable
{
	
	protected array $values = [];

	
	public function __construct(?array $values = null)
	{
		if($values !== null)
		{
			$this->values = $values;
		}
	}

	



	public function get(string $name): mixed
	{
		if (isset($this->values[$name]) || \array_key_exists($name, $this->values))
		{
			return $this->values[$name];
		}

		return null;
	}

	


	public function set(string|array $name, mixed $value = null): void
	{
		if (\is_array($name))
		{
			$this->values = $name;
		}
		else
		{
			$this[$name] = $value;
		}
	}

	
	public function getValues(): array
	{
		return $this->values;
	}

	
	public function setValues(array $values): void
	{
		$this->values = $values;
	}

	public function clear(): void
	{
		$this->values = [];
	}

	public function current(): mixed
	{
		return current($this->values);
	}

	public function next(): void
	{
		next($this->values);
	}

	public function key(): int|string|null
	{
		return key($this->values);
	}

	public function valid(): bool
	{
		return ($this->key() !== null);
	}

	public function rewind(): void
	{
		reset($this->values);
	}

	public function offsetExists(mixed $offset): bool
	{
		return isset($this->values[$offset]) || \array_key_exists($offset, $this->values);
	}

	public function offsetGet(mixed $offset): mixed
	{
		if (isset($this->values[$offset]) || \array_key_exists($offset, $this->values))
		{
			return $this->values[$offset];
		}

		return null;
	}

	public function offsetSet(mixed $offset, mixed $value): void
	{
		if($offset === null)
		{
			$this->values[] = $value;
		}
		else
		{
			$this->values[$offset] = $value;
		}
	}

	public function offsetUnset(mixed $offset): void
	{
		unset($this->values[$offset]);
	}

	public function count(): int
	{
		return \count($this->values);
	}

	
	public function toArray(): array
	{
		return $this->values;
	}

	public function isEmpty(): bool
	{
		return empty($this->values);
	}

	
	public function jsonSerialize(): array
	{
		return $this->values;
	}
}

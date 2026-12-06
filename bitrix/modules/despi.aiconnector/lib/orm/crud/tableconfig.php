<?php




namespace Despi\Aiconnector\Orm\Crud;

final class TableConfig
{
	
	private static array $cache = [];

	










	private function __construct(
		public readonly string $base,
		public readonly string $tableFqn,
		public readonly bool $profileScoped,
		private readonly array $actions,
		public readonly array $journalEvents,
		public readonly array $fields,
		public readonly array $fieldTypes,
		public readonly array $filterFields,
		public readonly array $orderFields,
		public readonly array $listFields,
		public readonly ?string $hooksFqn,
		public readonly string $labelLangId,
		public readonly string $labelLangLayer,
	) {}

	public static function of(string $base): self
	{
		if (isset(self::$cache[$base])) {
			return self::$cache[$base];
		}
		$class = Registry::getConfigClass($base);

		
		$tableFqn = self::string($class, 'TABLE_FQN');
		
		$actions = (array)constant($class . '::ACTIONS');
		
		$journalEvents = (array)constant($class . '::JOURNAL_EVENTS');
		
		$fields = (array)constant($class . '::FIELDS');
		$fieldTypes = [];
		foreach ($fields as $field) {
			$fieldTypes[$field['id']] = $field['type'];
		}
		
		$filterFields = (array)constant($class . '::FILTER');
		
		$orderFields = (array)constant($class . '::ORDER');
		
		$listFields = (array)constant($class . '::LIST_FIELDS');
		
		$hooksFqn = constant($class . '::HOOKS_FQN');

		return self::$cache[$base] = new self(
			$base,
			$tableFqn,
			(bool)constant($class . '::PROFILE_SCOPED'),
			$actions,
			$journalEvents,
			$fields,
			$fieldTypes,
			$filterFields,
			$orderFields,
			$listFields,
			$hooksFqn,
			self::string($class, 'LABEL_LANG_ID'),
			self::string($class, 'LABEL_LANG_LAYER'),
		);
	}

	public function allows(string $action): bool
	{
		return !empty($this->actions[$action]);
	}

	






	public function writableFields(): array
	{
		$ids = [];
		foreach ($this->fields as $field) {
			if (!$field['autoFilled']) {
				$ids[] = $field['id'];
			}
		}
		return $ids;
	}

	private static function string(string $class, string $name): string
	{
		$value = constant($class . '::' . $name);
		if (!is_string($value)) {
			throw new \RuntimeException('Constant ' . $class . '::' . $name . ' is not a string');
		}
		return $value;
	}
}

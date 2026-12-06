<?php

namespace Synapsea\BpAgent;

/**
 * Структурная проверка шаблона.
 *
 * Коды совпадают с validate_bpt.py, чтобы проверка до отправки и проверка
 * на портале давали одинаковый ответ.
 *
 * Чего здесь сознательно нет: проверки свойств активити. Она живёт в методе
 * ValidateProperties каждого класса активити, то есть воспроизвести её
 * снаружи нельзя. За неё отвечает сам загрузчик при записи.
 *
 * Зато есть то, чего портал не проверяет: выключенные ветки. validateTemplate()
 * пропускает поддеревья с Activated: "N" целиком, и ошибки там копятся
 * годами, пока кто-то не включит ветку. Мы их считаем, но уровнем ниже.
 */
class Validator
{
	/**
	 * Встроенные области выражений.
	 *
	 * Всё, что не в этом списке, считается ссылкой на активити по имени —
	 * так устроен сам язык выражений. Поэтому пропущенная область даёт
	 * не тихую ошибку, а шумную: валидатор начинает искать активити с
	 * именем «User» и не находит.
	 */
	private const KNOWN_SCOPES = [
		'Document',
		'Variable',
		'Constant',
		'Template',
		'Workflow',
		'System',
		'User',
		'GlobalConst',
		'GlobalVar',
	];

	private array $errors = [];
	private array $warnings = [];

	/** @var array<string,string> имя активити -> путь */
	private array $names = [];

	/** @var array<string,array{path:string,active:bool}> */
	private array $refs = [];

	private array $varsDeclared = [];
	private array $constsDeclared = [];
	private array $paramsDeclared = [];
	private array $varsRead = [];
	private array $varsReadExplicit = [];
	private array $varsWritten = [];
	private array $states = [];
	private array $stateRefs = [];

	public function __construct(
		private readonly array $tree,
		private readonly array $variables = [],
		private readonly array $constants = [],
		private readonly array $parameters = []
	)
	{}

	public function run(): array
	{
		$this->varsDeclared = array_keys($this->variables);
		$this->constsDeclared = array_keys($this->constants);
		$this->paramsDeclared = array_keys($this->parameters);

		$root = $this->tree[0] ?? null;
		if (!is_array($root) || !isset($root['Type']))
		{
			$this->err('BAD_ROOT', null, 'корень шаблона отсутствует или не имеет типа');

			return $this->result();
		}

		if (!in_array($root['Type'], Codec::KNOWN_ROOTS, true))
		{
			$this->err(
				'UNSUPPORTED_ROOT',
				'/0',
				"неизвестный тип корня {$root['Type']}: разбор как последовательного процесса дал бы "
				. 'правдоподобный, но неверный результат'
			);

			return $this->result();
		}

		$this->walk($root, '/0', true);
		$this->checkRefs();
		$this->checkVariables();
		$this->checkStates();

		return $this->result();
	}

	private function walk(array $node, string $path, bool $activeChain): void
	{
		$active = $activeChain && (($node['Activated'] ?? 'Y') !== 'N');

		$name = (string)($node['Name'] ?? '');
		if ($name !== '')
		{
			if (isset($this->names[$name]))
			{
				// Загрузчик бросит DuplicateActivityName при разборе.
				// Ловим раньше, чтобы отдать путь, а не голое исключение.
				$this->err(
					'DUPLICATE_NAME',
					$path,
					"имя активити {$name} уже занято узлом {$this->names[$name]}"
				);
			}
			else
			{
				$this->names[$name] = $path;
			}
		}

		$this->collectExpressions($node, $path, $active);
		if (($node['Type'] ?? '') === 'StateActivity' && $name !== '')
		{
			$this->states[$name] = true;
		}
		if (($node['Type'] ?? '') === 'SetStateActivity')
		{
			$properties = $node['Properties'] ?? [];
			if (is_array($properties) && array_key_exists('TargetStateName', $properties) && $properties['TargetStateName'] !== '')
			{
				$this->stateRefs[] = ['target' => $properties['TargetStateName'], 'path' => $path, 'active' => $active];
			}
		}

		foreach ($this->childrenOf($node) as $index => $child)
		{
			if (is_array($child))
			{
				$this->walk($child, $path . '/' . $index, $active);
			}
		}
	}

	private function childrenOf(array $node): array
	{
		$children = $node['Children'] ?? null;

		return is_array($children) ? $children : [];
	}

	/**
	 * Собрать ссылки из всех выражений узла.
	 */
	private function collectExpressions(array $node, string $path, bool $active): void
	{
		$blob = json_encode($node['Properties'] ?? [], JSON_UNESCAPED_UNICODE);
		if (!is_string($blob))
		{
			return;
		}

		if (preg_match_all('/\{=\s*(\w+)\s*:\s*([^\s>}]+)/u', $blob, $matches, PREG_SET_ORDER))
		{
			foreach ($matches as $m)
			{
				$scope = $m[1];
				$field = rtrim($m[2], '}');

				if ($scope === 'Variable')
				{
					$name = in_array($field, $this->varsDeclared, true)
						|| in_array($field, $this->paramsDeclared, true) ? $field : self::stripModifier($field);
					$this->varsRead[$name] = true;
					$this->varsReadExplicit[$name][] = ['field' => $field, 'path' => $path, 'active' => $active];
				}
				elseif ($scope === 'Constant')
				{
					if (!in_array(self::stripModifier($field), $this->constsDeclared, true)
						&& !in_array($field, $this->constsDeclared, true))
					{
						$this->add(
							$active,
							'UNDECLARED_CONSTANT',
							$path,
							"ссылка на константу {$field}, которой нет в CONSTANTS"
						);
					}
				}
				elseif ($scope === 'Template')
				{
					// Встроенные псевдопараметры вроде TargetUser не
					// объявляются нигде: из 2584 шаблонов портала непустой
					// PARAMETERS всего у двух, и TargetUser не объявлен ни
					// в одном. Область Template не проверяем.
					continue;
				}
				elseif (!in_array($scope, self::KNOWN_SCOPES, true))
				{
					// Остаётся ссылка на активити по имени.
					$this->refs[$scope][] = ['path' => $path, 'active' => $active];
				}
			}
		}

		// Переменные, читаемые без обёртки {=...}: условия хранят имя поля
		// прямой строкой. Без этого больше половины объявленных переменных
		// выглядят неиспользуемыми.
		$this->collectBareReads($node['Properties'] ?? []);
		$this->collectWrites($node);
	}

	/**
	 * Переменные, читаемые без обёртки {=...}: условия хранят имя поля
	 * прямой строкой. Без этого больше половины объявленных переменных
	 * выглядят неиспользуемыми.
	 *
	 * Две ловушки, обе дают шквал ложных срабатываний.
	 *
	 * Первая: у mixedcondition есть ключ object, и он не всегда указывает
	 * на переменную. Когда там "Document", поле относится к документу, а
	 * поля документа приходят от сущности и в VARIABLES их нет и быть не
	 * может. Считать их необъявленными переменными — значит ругаться на
	 * TITLE, CREATED_BY и RESPONSIBLE_ID в каждом втором шаблоне.
	 *
	 * Вторая: суффиксная запись модификатора. username_printable — это
	 * переменная username с модификатором, а не отдельная переменная.
	 * Суффикс надо отрезать до проверки объявления.
	 */
	private function collectBareReads($properties): void
	{
		if (!is_array($properties))
		{
			return;
		}

		foreach ($properties as $key => $value)
		{
			if ($key === 'propertyvariablecondition' && is_array($value))
			{
				foreach ($value as $group)
				{
					if (is_array($group) && isset($group[0]) && is_string($group[0]))
					{
						$this->noteRead($group[0]);
					}
				}
			}

			if ($key === 'mixedcondition' && is_array($value))
			{
				foreach ($value as $group)
				{
					if (!is_array($group) || !isset($group['field']) || !is_string($group['field']))
					{
						continue;
					}

					$object = (string)($group['object'] ?? '');
					if (strcasecmp($object, 'Document') === 0)
					{
						continue;   // поле документа, не переменная
					}

					$this->noteRead($group['field']);
				}
			}

			if (is_array($value))
			{
				$this->collectBareReads($value);
			}
		}
	}

	/**
	 * Записать чтение переменной, сняв модификатор.
	 *
	 * Имя с точкой — это навигация по полю документа (ASSIGNED_BY.LAST_NAME),
	 * переменные так не адресуются.
	 */
	private function noteRead(string $name): void
	{
		if ($name === '' || str_contains($name, '.'))
		{
			return;
		}

		$this->varsRead[self::stripModifier($name)] = true;
	}

	/**
	 * Отрезать суффиксную запись модификатора.
	 *
	 * Разборщик Битрикса делает то же самое: видит окончание _printable,
	 * отрезает его и кладёт printable первым в список модификаторов.
	 * Регистр в боевых шаблонах гуляет — встречается и _PRINTABLE.
	 */
	private static function stripModifier(string $name): string
	{
		foreach (['printable', 'friendly'] as $modifier)
		{
			$suffix = '_' . $modifier;
			$length = strlen($suffix);

			if (strlen($name) > $length && strcasecmp(substr($name, -$length), $suffix) === 0)
			{
				return substr($name, 0, -$length);
			}
		}

		return $name;
	}

	/**
	 * Переменные, в которые пишет SetVariableActivity.
	 *
	 * Имя типа в единственном числе, а значения лежат под ключом
	 * VariableValue. Ошибиться здесь легко и незаметно: при неверном имени
	 * проверка просто ничего не находит, и все записываемые переменные
	 * выглядят неиспользуемыми.
	 */
	private function collectWrites(array $node): void
	{
		if (($node['Type'] ?? '') !== 'SetVariableActivity')
		{
			return;
		}

		$values = $node['Properties']['VariableValue'] ?? null;
		if (is_array($values))
		{
			foreach (array_keys($values) as $name)
			{
				$this->varsWritten[(string)$name] = true;
			}
		}
	}

	private function checkRefs(): void
	{
		foreach ($this->refs as $name => $uses)
		{
			if (isset($this->names[$name]))
			{
				continue;
			}

			foreach ($uses as $use)
			{
				$this->add(
					$use['active'],
					'DEAD_ACTIVITY_REF',
					$use['path'],
					"ссылка на активити {$name}, которой нет в шаблоне"
				);
			}
		}
	}

	private function checkVariables(): void
	{
		foreach ($this->varsDeclared as $name)
		{
			if (isset($this->varsRead[$name]))
			{
				continue;
			}

			if (isset($this->varsWritten[$name]))
			{
				$this->warn('WRITE_ONLY_VAR', null, "переменная {$name} записывается, но нигде не читается");
			}
			else
			{
				$this->warn('UNUSED_VAR', null, "переменная {$name} объявлена, но нигде не используется");
			}
		}

		// Проверяем объявление только там, где область указана явно:
		// {=Variable:X} не оставляет сомнений, что это переменная, и её
		// отсутствие в VARIABLES — настоящая ошибка.
		//
		// Голые чтения из условий в эту проверку не попадают. Там имя поля
		// лежит строкой, и отличить переменную от поля документа по одному
		// шаблону нельзя: поля приходят от сущности и в VARIABLES их нет
		// и быть не должно.
		foreach ($this->varsReadExplicit as $name => $uses)
		{
			if (!in_array($name, $this->varsDeclared, true)
				&& !in_array($name, $this->paramsDeclared, true))
			{
				foreach ($uses as $use)
				{
					$this->add(
						$use['active'], 'UNDECLARED_VAR', $use['path'],
						"чтение переменной {$use['field']}, которой нет в VARIABLES"
					);
				}
			}
		}
	}

	private function checkStates(): void
	{
		$root = $this->tree[0] ?? [];
		if (($root['Type'] ?? '') !== 'StateMachineWorkflowActivity')
		{
			return;
		}
		$properties = is_array($root['Properties'] ?? null) ? $root['Properties'] : [];
		$initial = $properties['InitialStateName'] ?? '';
		if (array_key_exists('InitialStateName', $properties) && !is_string($properties['InitialStateName']))
		{
			$this->add(($root['Activated'] ?? 'Y') !== 'N', 'BAD_INITIAL_STATE', '/0', 'имя начального состояния должно быть строкой');
		}
		elseif ($initial !== '' && !isset($this->states[$initial]))
		{
			$this->add(($root['Activated'] ?? 'Y') !== 'N', 'BAD_INITIAL_STATE', '/0', "начального состояния {$initial} нет в шаблоне");
		}
		foreach ($this->stateRefs as $ref)
		{
			if (!is_string($ref['target']))
			{
				$this->add($ref['active'], 'BAD_STATE_TARGET', $ref['path'], 'имя целевого состояния должно быть строкой');
			}
			elseif (!isset($this->states[$ref['target']]))
			{
				$this->add($ref['active'], 'BAD_STATE_TARGET', $ref['path'], "целевого состояния {$ref['target']} нет в шаблоне");
			}
		}
	}

	/**
	 * Находка в живой ветке — ошибка, в выключенной — предупреждение.
	 * Портал о второй категории вообще не сообщает, но именно она
	 * взрывается в тот день, когда ветку включают.
	 */
	private function add(bool $active, string $code, ?string $path, string $message): void
	{
		if ($active)
		{
			$this->err($code, $path, $message);
		}
		else
		{
			$this->warn($code, $path, $message . ' (ветка выключена)');
		}
	}

	private function err(string $code, ?string $path, string $message): void
	{
		$this->errors[] = ['code' => $code, 'path' => $path, 'message' => $message];
	}

	private function warn(string $code, ?string $path, string $message): void
	{
		$this->warnings[] = ['code' => $code, 'path' => $path, 'message' => $message];
	}

	private function result(): array
	{
		return [
			'ok' => $this->errors === [],
			'errors' => $this->errors,
			'warnings' => $this->warnings,
		];
	}
}

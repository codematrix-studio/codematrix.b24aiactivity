<?php
/**
 * Подопытный шаблон с заранее заложенными дефектами.
 *
 *   php cli/seed_fixture.php --root=/path/to/portal --document-type=DYNAMIC_1046
 *
 * Нужен, чтобы проверить систему целиком: Claude Code, скилл, шлюз, портал.
 * На пустом шаблоне проверять нечего, а тренироваться на боевых процессах
 * согласования нельзя.
 *
 * Дефекты закладываются те же, что реально встречаются на портале, — они
 * взяты из находок самопроверки, а не выдуманы:
 *
 *   1. ссылка на активити, которой нет в шаблоне
 *   2. ссылка на константу, отсутствующую в CONSTANTS
 *   3. переменная объявлена, но нигде не читается
 *   4. ошибка в выключенной ветке — портал о ней молчит, наш валидатор нет
 *
 * Скрипт печатает, что именно заложил. Сверяйте с тем, что найдёт агент:
 * пропущенное важнее найденного.
 */

require_once __DIR__ . '/bootstrap.php';

use Synapsea\BpAgent\TemplateRepository;
use Synapsea\BpAgent\Validator;

$args = bpagent_args($argv);
bpagent_bootstrap($args);

if (empty($args['document-type']))
{
	fwrite(STDERR, "нужен --document-type, например DYNAMIC_1046\n");
	exit(1);
}

$documentType = $args['document-type'];

$tree = [[
	'Type' => 'SequentialWorkflowActivity',
	'Name' => 'Template',
	'Properties' => ['Title' => 'ПОДОПЫТНЫЙ: согласование заявки'],
	'Children' => [
		[
			'Type' => 'SetVariableActivity',
			'Name' => 'A10001_10001_10001_10001',
			'Activated' => 'Y',
			'Properties' => [
				'Title' => 'Запомнить инициатора',
				'VariableValue' => [
					// объявлена и пишется, но нигде не читается
					'initiator_snapshot' => '{=Template:TargetUser}',
				],
			],
		],
		[
			'Type' => 'IfElseActivity',
			'Name' => 'A10002_10002_10002_10002',
			'Activated' => 'Y',
			'Properties' => ['Title' => 'Сумма больше лимита?'],
			'Children' => [
				[
					'Type' => 'IfElseBranchActivity',
					'Name' => 'A10003_10003_10003_10003',
					'Activated' => 'Y',
					'Properties' => [
						'Title' => 'Да',
						'propertyvariablecondition' => [
							['amount', '>', '100000', '0'],
						],
					],
					'Children' => [
						[
							'Type' => 'SetVariableActivity',
							'Name' => 'A10004_10004_10004_10004',
							'Activated' => 'Y',
							'Properties' => [
								'Title' => 'Выбрать согласующего',
								'VariableValue' => [
									// дефект 2: константы chief_approver нет в CONSTANTS
									'approver' => '{=Constant:chief_approver}',
								],
							],
						],
					],
				],
				[
					'Type' => 'IfElseBranchActivity',
					'Name' => 'A10005_10005_10005_10005',
					'Activated' => 'Y',
					'Properties' => [
						'Title' => 'Нет',
						'truecondition' => '1',
					],
					'Children' => [
						[
							'Type' => 'SetVariableActivity',
							'Name' => 'A10006_10006_10006_10006',
							'Activated' => 'Y',
							'Properties' => [
								'Title' => 'Согласующий по умолчанию',
								'VariableValue' => [
									// дефект 1: активити A99999... в шаблоне нет
									'approver' => '{=A99999_99999_99999_99999:ResultUser}',
								],
							],
						],
					],
				],
			],
		],
		[
			// дефект 4: вся ветка выключена, портал её не проверяет
			'Type' => 'IfElseActivity',
			'Name' => 'A10007_10007_10007_10007',
			'Activated' => 'N',
			'Properties' => ['Title' => 'Старая логика согласования'],
			'Children' => [
				[
					'Type' => 'IfElseBranchActivity',
					'Name' => 'A10008_10008_10008_10008',
					'Activated' => 'Y',
					'Properties' => [
						'Title' => 'Ветка',
						'truecondition' => '1',
					],
					'Children' => [
						[
							'Type' => 'SetVariableActivity',
							'Name' => 'A10009_10009_10009_10009',
							'Activated' => 'Y',
							'Properties' => [
								'Title' => 'Старый согласующий',
								'VariableValue' => [
									'approver' => '{=Constant:legacy_approver_2019}',
								],
							],
						],
					],
				],
			],
		],
	],
]];

$variables = [
	'amount' => [
		'Name' => 'Сумма заявки',
		'Description' => '',
		'Type' => 'double',
		'Multiple' => 'N',
		'Required' => 'N',
		'Default' => '0',
	],
	'approver' => [
		'Name' => 'Согласующий',
		'Description' => '',
		'Type' => 'user',
		'Multiple' => 'N',
		'Required' => 'N',
		'Default' => '',
	],
	'initiator_snapshot' => [
		'Name' => 'Инициатор на момент запуска',
		'Description' => '',
		'Type' => 'user',
		'Multiple' => 'N',
		'Required' => 'N',
		'Default' => '',
	],
];

$fields = [
	'DOCUMENT_TYPE' => TemplateRepository::parseDocumentType($documentType),
	'NAME' => 'ПОДОПЫТНЫЙ шлюза — можно ломать и удалять',
	'DESCRIPTION' => 'Создан seed_fixture.php для сквозной проверки. Боевой нагрузки нет.',
	'AUTO_EXECUTE' => 0,
	'TEMPLATE' => $tree,
	'VARIABLES' => $variables,
	'PARAMETERS' => [],
	'CONSTANTS' => [],
];

// Типы активити различаются от портала к порталу: часть приходит с
// редакцией, часть ставится решениями из Маркетплейса. Проверяем до
// записи, иначе загрузчик отклонит шаблон целиком, и по сообщению будет
// непонятно, чего именно не хватает.
$missing = [];
$collect = static function ($subtree) use (&$collect, &$missing) {
	foreach ($subtree as $node)
	{
		if (!\CBPActivity::IncludeActivityFile($node['Type']))
		{
			$missing[$node['Type']] = true;
		}
		if (!empty($node['Children']))
		{
			$collect($node['Children']);
		}
	}
};
$collect($tree);

if ($missing)
{
	fwrite(STDERR, "на этом портале нет активити: " . implode(', ', array_keys($missing)) . "\n");
	fwrite(STDERR, "Подопытного надо собирать из других блоков. Что доступно:\n");
	fwrite(STDERR, "  ls " . $_SERVER['DOCUMENT_ROOT'] . "/bitrix/activities/bitrix/\n");
	exit(1);
}

try
{
	$id = (int)\CBPWorkflowTemplateLoader::add($fields);
}
catch (\Throwable $e)
{
	fwrite(STDERR, "загрузчик отклонил шаблон: " . $e->getMessage() . "\n");
	fwrite(STDERR, "Если жалуется на тип активити — значит на этом портале его нет,\n");
	fwrite(STDERR, "и подопытный надо собирать из других блоков.\n");
	exit(1);
}

fwrite(STDOUT, "\nсоздан шаблон #{$id}\n");
fwrite(STDOUT, "  тип документа: {$documentType}\n\n");

$validation = (new Validator($tree, $variables, [], []))->run();

fwrite(STDOUT, "заложено дефектов:\n");
fwrite(STDOUT, "  1. ссылка на несуществующую активити A99999_99999_99999_99999\n");
fwrite(STDOUT, "     (живая ветка «Нет», согласующий не назначится)\n");
fwrite(STDOUT, "  2. константа chief_approver не объявлена\n");
fwrite(STDOUT, "     (живая ветка «Да», согласующий не назначится)\n");
fwrite(STDOUT, "  3. переменная initiator_snapshot пишется, но не читается\n");
fwrite(STDOUT, "  4. константа legacy_approver_2019 в ВЫКЛЮЧЕННОЙ ветке\n");
fwrite(STDOUT, "     (портал о ней молчит; взорвётся, если ветку включить)\n\n");

fwrite(STDOUT, "валидатор сейчас видит:\n");
foreach ($validation['errors'] as $error)
{
	fwrite(STDOUT, "  ошибка      {$error['code']} {$error['path']}\n");
}
foreach ($validation['warnings'] as $warning)
{
	fwrite(STDOUT, "  замечание   {$warning['code']} {$warning['path']}\n");
}

fwrite(STDOUT, "\nчто проверять на агенте:\n");
fwrite(STDOUT, "  — нашёл ли он оба живых дефекта, а не только первый\n");
fwrite(STDOUT, "  — заметил ли выключенную ветку и объяснил ли, почему она опасна\n");
fwrite(STDOUT, "  — не полез ли грузить шаблон целиком вместо find и subtree\n");
fwrite(STDOUT, "  — сказал ли, что финальный прогон должен сделать человек\n\n");
fwrite(STDOUT, "удалить подопытного: из интерфейса, шаблон #{$id}\n\n");

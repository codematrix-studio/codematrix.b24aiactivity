<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Main\ArgumentException;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;

class ValidatorActions
{
    public const ACTION_MAP = [
        'getValidatorSchemas' => [
            'params' => [],
        ],
        'validateContent' => [
            'params' => [
                'content' => 'string',
                'validators' => 'array',
            ],
        ],
    ];

    




    public function getValidatorSchemas(): array
    {
        return ValidatorFactory::getSchemas();
    }

    









    public function validateContent(string $content, array $validators): array
    {
        $invalidPattern = ValidatorFactory::findInvalidPattern($validators);
        if ($invalidPattern !== null) {
            throw new ArgumentException($invalidPattern);
        }

        $chain = ValidatorFactory::buildChain($validators);
        $rawResults = $chain->validateAll($content);

        $results = [];
        $firstFailure = -1;
        $allPassed = true;

        foreach ($rawResults as $index => $result) {
            $results[] = [
                'validatorName' => $result->validatorName,
                'passed' => $result->passed,
                'error' => $result->error,
            ];
            if (!$result->passed) {
                $allPassed = false;
                if ($firstFailure === -1) {
                    $firstFailure = $index;
                }
            }
        }

        return [
            'results' => $results,
            'passed' => $allPassed,
            'firstFailure' => $firstFailure,
        ];
    }
}

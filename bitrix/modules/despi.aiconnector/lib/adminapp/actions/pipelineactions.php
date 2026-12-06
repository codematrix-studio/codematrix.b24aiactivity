<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Pipeline\PipelineStepTester;

class PipelineActions
{
    public const ACTION_MAP = [
        'getPipelineConfig' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'previewStepPrompt' => [
            'params' => [
                'profileId' => 'int',
                'stepIndex' => 'int',
                'entityId' => 'int',
                'previousResults' => 'array',
            ],
        ],
        'runStep' => [
            'params' => [
                'profileId' => 'int',
                'stepIndex' => 'int',
                'entityId' => 'int',
                'previousResults' => 'array',
            ],
        ],
        'pollStepTest' => [
            'params' => [
                'profileId' => 'int',
                'token' => 'string',
            ],
        ],
    ];

    







    public function getPipelineConfig(): array
    {
        try {
            return array_merge(['success' => true], (new PipelineStepTester())->getPipelineConfig());
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    









    public function previewStepPrompt(int $stepIndex, int $entityId, array $previousResults = []): array
    {
        try {
            $previous = $this->normalizePreviousResults($previousResults);
            $result = (new PipelineStepTester())->previewStepPrompt($stepIndex, $entityId, $previous);
            return array_merge(['success' => true], $result);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    






    public function runStep(int $stepIndex, int $entityId, array $previousResults = []): array
    {
        try {
            $previous = $this->normalizePreviousResults($previousResults);
            $result = (new PipelineStepTester())->runStep($stepIndex, $entityId, $previous);
            return array_merge(['success' => true], $result);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    






    public function pollStepTest(string $token): array
    {
        try {
            $result = (new PipelineStepTester())->pollStepTest($token);
            return array_merge(['success' => true], $result);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    



    private function normalizePreviousResults(array $previousResults): array
    {
        $result = [];
        foreach ($previousResults as $key => $value) {
            $result[(string)$key] = is_scalar($value) ? (string)$value : '';
        }
        return $result;
    }
}

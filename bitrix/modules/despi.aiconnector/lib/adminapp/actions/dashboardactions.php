<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Dto\ApplyOutcome;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineWriteStatus;
use Despi\Aiconnector\Main\Pipeline\PipelineResultApplier;
use Despi\Aiconnector\Main\Queue\QueueTickStats;
use Despi\Aiconnector\Main\App\ElementStatusCounter;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultCostTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;




class DashboardActions
{
    public const JOURNAL_ENTITY_TYPE = 'pipeline_write';
    public const JOURNAL_ENTITY_TYPE_LANG_ID = 'JOURNAL_ENTITY_TYPE_PIPELINE_WRITE_LABEL';
    public const JOURNAL_ACTION_ROLLBACK = 'rollback_pipeline_write';
    public const JOURNAL_ACTION_ROLLBACK_BATCH = 'rollback_pipeline_writes_batch';

    public const ACTION_MAP = [
        'rollbackPipelineWrite' => [
            'params' => [
                'profileId' => 'int',
                'id' => 'int',
                'rolledBackBy' => 'string',
            ],
        ],
        'getRunCostSummary' => [
            'params' => [
                'profileId' => 'int',
                'pipelineRunId' => 'string',
            ],
        ],
        'getEntityEditUrlTemplate' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'getDemoWriteUsage' => [
            'params' => [],
        ],
        'getDashboardSummary' => [
            'params' => [
                'profileId' => 'int',
                'days' => 'int',
                'withUsage' => 'boolean',
            ],
        ],
    ];

    public const SUMMARY_DAYS_MIN = 1;
    public const SUMMARY_DAYS_MAX = 365;

    





    public function rollbackPipelineWrite(int $id, string $rolledBackBy = 'operator'): array
    {
        try {
            $applier = new PipelineResultApplier();
            $by = $rolledBackBy !== '' ? $rolledBackBy : 'operator';

            $outcome = $applier->rollback($id, $by);

            JournalManager::getInstance()->log(
                profileId: ProfileManager::getInstance()->getProfileId(),
                entityType: self::resolveEntityTypeLabel(),
                entityId: $id,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_ROLLBACK,
                    'pipeline_write_id' => $id,
                    'success' => $outcome->success,
                    'error' => $outcome->error,
                ],
            );

            return [
                'success' => $outcome->success,
                'outcome' => $this->serializeOutcome($outcome),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'outcome' => [
                    'success' => false,
                    'pipelineWriteId' => $id,
                    'appliedValue' => '',
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_FATAL_ERROR', [
                        '#MESSAGE#' => $e->getMessage(),
                    ]),
                ],
            ];
        }
    }


    




















    public function getRunCostSummary(string $pipelineRunId = ''): array
    {
        try {
            if ($pipelineRunId === '') {
                return [
                    'success' => false,
                    'pipelineRunId' => '',
                    'totalCost' => '0',
                    'currency' => '',
                    'mixedCurrencies' => false,
                    'totalInputTokens' => 0,
                    'totalOutputTokens' => 0,
                    'totalTokens' => 0,
                    'totalGenTimeSeconds' => 0.0,
                    'stepsCount' => 0,
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_INVALID_RUN_ID'),
                ];
            }

            $profileId = ProfileManager::getInstance()->getProfileId();

            $resultIds = $this->fetchResultIdsByRun($profileId, $pipelineRunId);
            if ($resultIds === []) {
                return [
                    'success' => true,
                    'pipelineRunId' => $pipelineRunId,
                    'totalCost' => '0',
                    'currency' => '',
                    'mixedCurrencies' => false,
                    'totalInputTokens' => 0,
                    'totalOutputTokens' => 0,
                    'totalTokens' => 0,
                    'totalGenTimeSeconds' => 0.0,
                    'stepsCount' => 0,
                ];
            }

            $costRows = $this->fetchCostsByResultIds($profileId, $resultIds);

            $totalCost = '0';
            $currency = '';
            $mixedCurrencies = false;
            $totalInputTokens = 0;
            $totalOutputTokens = 0;
            $totalTokens = 0;
            $totalGenTimeSeconds = 0.0;

            foreach ($costRows as $row) {
                $costRaw = isset($row['COST']) && is_string($row['COST']) ? $row['COST'] : '';
                if ($costRaw !== '') {
                    $totalCost = $this->addDecimalStrings($totalCost, $costRaw);
                }

                $rowCurrency = isset($row['CURRENCY']) && is_string($row['CURRENCY']) ? $row['CURRENCY'] : '';
                if ($rowCurrency !== '') {
                    if ($currency === '') {
                        $currency = $rowCurrency;
                    } elseif ($currency !== $rowCurrency) {
                        $mixedCurrencies = true;
                    }
                }

                $totalInputTokens += $this->readInt($row, 'INPUT_TOKENS');
                $totalOutputTokens += $this->readInt($row, 'OUTPUT_TOKENS');
                $totalTokens += $this->readInt($row, 'TOTAL_TOKENS');
                $totalGenTimeSeconds += $this->readFloat($row, 'GEN_TIME_SECONDS');
            }

            return [
                'success' => true,
                'pipelineRunId' => $pipelineRunId,
                'totalCost' => $totalCost,
                'currency' => $mixedCurrencies ? '' : $currency,
                'mixedCurrencies' => $mixedCurrencies,
                'totalInputTokens' => $totalInputTokens,
                'totalOutputTokens' => $totalOutputTokens,
                'totalTokens' => $totalTokens,
                'totalGenTimeSeconds' => $totalGenTimeSeconds,
                'stepsCount' => count($resultIds),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'pipelineRunId' => $pipelineRunId,
                'totalCost' => '0',
                'currency' => '',
                'mixedCurrencies' => false,
                'totalInputTokens' => 0,
                'totalOutputTokens' => 0,
                'totalTokens' => 0,
                'totalGenTimeSeconds' => 0.0,
                'stepsCount' => 0,
                'error' => LangMsg::get('DASHBOARD_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    







    public function getEntityEditUrlTemplate(): array
    {
        try {
            $entityTypeRaw = GeneralSettings::getEntityType();
            if ($entityTypeRaw === '') {
                return [
                    'success' => false,
                    'urlTemplate' => '',
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_ENTITY_TYPE_NOT_CONFIGURED'),
                ];
            }

            $entityType = EntityType::tryFrom($entityTypeRaw)
                ?? EntityType::fromSettingsValue($entityTypeRaw);

            if (
                $entityType !== EntityType::IblockElement
                && $entityType !== EntityType::IblockSection
            ) {
                return [
                    'success' => false,
                    'urlTemplate' => '',
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_ENTITY_TYPE_UNSUPPORTED', [
                        '#ENTITY_TYPE#' => $entityType->value,
                    ]),
                ];
            }

            $iblockId = GeneralSettings::getSourceEntityId();
            if ($iblockId <= 0) {
                return [
                    'success' => false,
                    'urlTemplate' => '',
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_IBLOCK_NOT_CONFIGURED'),
                ];
            }

            Loader::includeModule('iblock');
            $iblockRow = IblockTable::getRowById($iblockId);
            $iblockType = is_array($iblockRow) && isset($iblockRow['IBLOCK_TYPE_ID']) && is_string($iblockRow['IBLOCK_TYPE_ID'])
                ? $iblockRow['IBLOCK_TYPE_ID']
                : '';
            if ($iblockType === '') {
                return [
                    'success' => false,
                    'urlTemplate' => '',
                    'error' => LangMsg::get('DASHBOARD_ACTIONS_IBLOCK_NOT_FOUND', [
                        '#IBLOCK_ID#' => (string)$iblockId,
                    ]),
                ];
            }

            $lang = $this->resolveLanguageId();
            
            
            $urlTemplate = match ($entityType) {
                EntityType::IblockElement => sprintf(
                    '/bitrix/admin/iblock_element_edit.php?IBLOCK_ID=%d&type=%s&ID={ID}&lang=%s',
                    $iblockId,
                    rawurlencode($iblockType),
                    rawurlencode($lang),
                ),
                EntityType::IblockSection => sprintf(
                    '/bitrix/admin/iblock_section_edit.php?IBLOCK_ID=%d&type=%s&ID={ID}&lang=%s',
                    $iblockId,
                    rawurlencode($iblockType),
                    rawurlencode($lang),
                ),
            };

            return [
                'success' => true,
                'urlTemplate' => $urlTemplate,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'urlTemplate' => '',
                'error' => LangMsg::get('DASHBOARD_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    






    public function getDemoWriteUsage(): array
    {
        return \CDespiAiconnector::getDemoWriteUsage();
    }

    















































    public function getDashboardSummary(int $days = 30, bool $withUsage = true): array
    {
        $days = max(self::SUMMARY_DAYS_MIN, min(self::SUMMARY_DAYS_MAX, $days));

        try {
            $profileId = ProfileManager::getInstance()->getProfileId();

            return [
                'success' => true,
                'elements' => (new ElementStatusCounter())->countForActiveProfile(),
                'writes' => $this->countWritesByStatus($profileId),
                'usage' => $withUsage
                    ? $this->aggregateUsage($profileId, $days)
                    : $this->emptyUsage($days),
                'tick' => QueueTickStats::load($profileId),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'elements' => ElementStatusCounter::emptyCounts(),
                'writes' => $this->emptyWriteCounts(),
                'usage' => $this->emptyUsage($days),
                'tick' => null,
                'error' => LangMsg::get('DASHBOARD_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    private function resolveLanguageId(): string
    {
        $lang = \Bitrix\Main\Context::getCurrent()->getLanguage();
        return is_string($lang) && $lang !== '' ? $lang : 'ru';
    }

    


    private function fetchResultIdsByRun(int $profileId, string $pipelineRunId): array
    {
        $rows = PipelineResultTable::getList([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=PIPELINE_RUN_ID' => $pipelineRunId,
            ],
            'select' => ['ID'],
        ])->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $idRaw = $row['ID'] ?? null;
            if (is_numeric($idRaw) && (int)$idRaw > 0) {
                $out[] = (int)$idRaw;
            }
        }
        return array_values(array_unique($out));
    }

    



    private function fetchCostsByResultIds(int $profileId, array $resultIds): array
    {
        if ($resultIds === []) {
            return [];
        }
        $rows = PipelineResultCostTable::getList([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=PIPELINE_RESULT_ID' => $resultIds,
            ],
            'select' => ['INPUT_TOKENS', 'OUTPUT_TOKENS', 'TOTAL_TOKENS', 'COST', 'CURRENCY', 'GEN_TIME_SECONDS'],
        ])->fetchAll();

        return array_values($rows);
    }

    




    private function countWritesByStatus(int $profileId): array
    {
        $counts = $this->emptyWriteCounts();

        $rows = PipelineWriteTable::getList([
            'select' => ['STATUS', 'CNT'],
            'filter' => ['=PROFILE_ID' => $profileId],
            'group' => ['STATUS'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
            ],
        ])->fetchAll();

        foreach ($rows as $row) {
            $statusRaw = $row['STATUS'] ?? null;
            $status = is_string($statusRaw) ? PipelineWriteStatus::tryFrom($statusRaw) : null;
            if ($status === null) {
                continue;
            }
            $key = match ($status) {
                PipelineWriteStatus::PendingReview => 'pending_review',
                PipelineWriteStatus::Applied => 'applied',
                PipelineWriteStatus::Rejected => 'rejected',
                PipelineWriteStatus::RolledBack => 'rolled_back',
            };
            $counts[$key] += $this->readInt($row, 'CNT');
        }

        return $counts;
    }

    





    private function aggregateUsage(int $profileId, int $days): array
    {
        $usage = $this->emptyUsage($days);

        $since = DateTime::createFromPhp((new \DateTime('today'))->modify('-' . ($days - 1) . ' days'));
        $filter = [
            '=PROFILE_ID' => $profileId,
            '>=CREATED_AT' => $since,
        ];

        $rows = PipelineResultCostTable::getList([
            'select' => ['CURRENCY', 'TOKENS_SUM', 'COST_SUM', 'GEN_TIME_SUM'],
            'filter' => $filter,
            'group' => ['CURRENCY'],
            'runtime' => [
                new ExpressionField('TOKENS_SUM', 'SUM(%s)', ['TOTAL_TOKENS']),
                
                new ExpressionField(
                    'COST_SUM',
                    "SUM(CASE WHEN %s = '' THEN 0 ELSE CAST(%s AS DECIMAL(30, 10)) END)",
                    ['COST', 'COST'],
                ),
                new ExpressionField('GEN_TIME_SUM', 'SUM(%s)', ['GEN_TIME_SECONDS']),
            ],
        ])->fetchAll();

        $currency = '';
        foreach ($rows as $row) {
            $usage['tokens'] += $this->readInt($row, 'TOKENS_SUM');
            $usage['genTimeSeconds'] += $this->readFloat($row, 'GEN_TIME_SUM');

            $costSum = $row['COST_SUM'] ?? null;
            if (is_numeric($costSum)) {
                $usage['cost'] = $this->addDecimalStrings($usage['cost'], (string)$costSum);
            }

            $rowCurrency = isset($row['CURRENCY']) && is_string($row['CURRENCY']) ? $row['CURRENCY'] : '';
            if ($rowCurrency === '') {
                continue;
            }
            if ($currency === '') {
                $currency = $rowCurrency;
            } elseif ($currency !== $rowCurrency) {
                $usage['mixedCurrencies'] = true;
            }
        }
        $usage['currency'] = $usage['mixedCurrencies'] ? '' : $currency;
        $usage['genTimeSeconds'] = round($usage['genTimeSeconds'], 3);

        $runsRow = PipelineResultCostTable::getList([
            'select' => ['RUNS'],
            'filter' => $filter + ['!=RESULT.PIPELINE_RUN_ID' => ''],
            'runtime' => [
                (new Reference(
                    'RESULT',
                    PipelineResultTable::class,
                    Join::on('this.PIPELINE_RESULT_ID', 'ref.ID'),
                ))->configureJoinType('inner'),
                new ExpressionField('RUNS', 'COUNT(DISTINCT %s)', ['RESULT.PIPELINE_RUN_ID']),
            ],
        ])->fetch();
        $usage['runs'] = is_array($runsRow) ? $this->readInt($runsRow, 'RUNS') : 0;

        return $usage;
    }

    


    private function emptyWriteCounts(): array
    {
        return [
            'pending_review' => 0,
            'applied' => 0,
            'rejected' => 0,
            'rolled_back' => 0,
        ];
    }

    


    private function emptyUsage(int $days): array
    {
        return [
            'days' => $days,
            'runs' => 0,
            'tokens' => 0,
            'cost' => '0',
            'currency' => '',
            'mixedCurrencies' => false,
            'genTimeSeconds' => 0.0,
        ];
    }

    



    private function addDecimalStrings(string $a, string $b): string
    {
        $left = $a !== '' ? $a : '0';
        $right = $b !== '' ? $b : '0';

        if (function_exists('bcadd') && is_numeric($left) && is_numeric($right)) {
            return bcadd($left, $right, 6);
        }

        $sum = (float)$left + (float)$right;
        return number_format($sum, 6, '.', '');
    }

    


    private function readInt(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int)$value;
        }
        return 0;
    }

    


    private function readFloat(array $row, string $key): float
    {
        $value = $row[$key] ?? null;
        if (is_float($value) || is_int($value)) {
            return (float)$value;
        }
        if (is_numeric($value)) {
            return (float)$value;
        }
        return 0.0;
    }

    


    private function serializeOutcome(ApplyOutcome $outcome): array
    {
        return [
            'success' => $outcome->success,
            'pipelineWriteId' => $outcome->pipelineWriteId,
            'appliedValue' => $outcome->appliedValue,
            'error' => $outcome->error,
        ];
    }

    private static function resolveEntityTypeLabel(): string
    {
        $label = LangMsg::get(self::JOURNAL_ENTITY_TYPE_LANG_ID);
        return $label !== '' ? $label : self::JOURNAL_ENTITY_TYPE;
    }
}

<?php



namespace Despi\Aiconnector\Main\App;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\EntityRunState;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Pipeline\Graph\StepDependencyGraph;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\EntityRunStateReader;





















final class EntityRunProgress
{
    public const DATE_FORMAT = 'Y-m-d H:i:s';

    






    public function build(?array $run, array $stepEntries): ?array
    {
        if ($run === null) {
            return null;
        }

        $names = [];
        foreach ($stepEntries as $entry) {
            $names[$entry['config']->order] = $entry['config']->name;
        }
        $graph = StepDependencyGraph::fromParsed($stepEntries);

        $rows = $run['steps'];
        ksort($rows);

        $statuses = [];
        $done = [];
        foreach ($rows as $order => $row) {
            $status = StepRunStatus::tryFrom($row['STATUS']);
            if ($status === null) {
                continue;
            }
            $statuses[] = $status;
            if ($status->satisfiesDependency()) {
                $done[] = (int)$order;
            }
        }

        $steps = [];
        foreach ($rows as $order => $row) {
            $order = (int)$order;
            $step = [
                'order' => $order,
                'name' => $names[$order]
                    ?? LangMsg::get('PIPELINE_STEPS_PARSER_DEFAULT_NAME', ['#ORDER#' => (string)$order]),
                'status' => $row['STATUS'],
                'attempt' => $row['ATTEMPT'],
            ];
            if ($row['SENT_AT'] !== null) {
                $step['sentAt'] = $row['SENT_AT']->format(self::DATE_FORMAT);
            }
            if ($row['NEXT_POLL_AT'] !== null) {
                $step['nextPollAt'] = $row['NEXT_POLL_AT']->format(self::DATE_FORMAT);
            }
            if ($row['DEADLINE_AT'] !== null) {
                $step['deadlineAt'] = $row['DEADLINE_AT']->format(self::DATE_FORMAT);
            }
            if ($row['ERROR'] !== '') {
                $step['error'] = $row['ERROR'];
            }
            if ($row['STATUS'] === StepRunStatus::Pending->value) {
                $waitsFor = $graph->waitsFor($order, $done);
                if ($waitsFor !== []) {
                    $step['waitsFor'] = $waitsFor;
                }
            }
            $steps[] = $step;
        }

        $state = EntityRunState::fromActiveStatuses($statuses) ?? EntityRunState::Finished;

        return [
            'runId' => $run['runId'],
            'taskId' => $run['taskId'],
            'state' => $state->value,
            'steps' => $steps,
        ];
    }
}

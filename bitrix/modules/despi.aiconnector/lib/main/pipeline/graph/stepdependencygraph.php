<?php


namespace Despi\Aiconnector\Main\Pipeline\Graph;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Settings\PipelineStepRows;

final class StepDependencyGraph
{
    
    private array $steps;

    
    private array $dependsOn = [];

    
    private array $dependsOnTransitive = [];

    
    private array $dependents = [];

    
    private array $dependentsTransitive = [];

    
    private array $ignoredRefs = [];

    


    public function __construct(array $refsByOrder)
    {
        $steps = array_keys($refsByOrder);
        sort($steps);
        $this->steps = $steps;

        foreach ($steps as $order) {
            $this->dependsOn[$order] = [];
            $this->dependents[$order] = [];
            $this->ignoredRefs[$order] = [];
        }

        foreach ($steps as $order) {
            $refs = self::normalize($refsByOrder[$order]);
            foreach ($refs as $dep) {
                if ($dep < $order && isset($refsByOrder[$dep])) {
                    $this->dependsOn[$order][] = $dep;
                    $this->dependents[$dep][] = $order;
                } else {
                    $this->ignoredRefs[$order][] = $dep;
                }
            }
        }

        
        foreach ($steps as $order) {
            $closure = [];
            foreach ($this->dependsOn[$order] as $dep) {
                $closure[] = $dep;
                foreach ($this->dependsOnTransitive[$dep] as $transitive) {
                    $closure[] = $transitive;
                }
            }
            $this->dependsOnTransitive[$order] = self::normalize($closure);
        }

        foreach (array_reverse($steps) as $order) {
            $closure = [];
            foreach ($this->dependents[$order] as $dependent) {
                $closure[] = $dependent;
                foreach ($this->dependentsTransitive[$dependent] as $transitive) {
                    $closure[] = $transitive;
                }
            }
            $this->dependentsTransitive[$order] = self::normalize($closure);
        }

        foreach ($steps as $order) {
            $this->dependents[$order] = self::normalize($this->dependents[$order]);
        }
    }

    




    public static function fromRaw(array $raw): self
    {
        $refsByOrder = [];
        foreach (PipelineStepRows::describeAllRows($raw) as $described) {
            if (!$described['active']) {
                continue;
            }
            $refsByOrder[$described['order']] = StepRefExtractor::fromRow($described['row']);
        }

        return new self($refsByOrder);
    }

    





    public static function fromParsed(array $entries): self
    {
        $refsByOrder = [];
        foreach ($entries as $entry) {
            $refsByOrder[$entry['config']->order] = StepRefExtractor::fromRow($entry['raw']);
        }

        return new self($refsByOrder);
    }

    




    public function steps(): array
    {
        return $this->steps;
    }

    public function has(int $order): bool
    {
        return isset($this->dependsOn[$order]);
    }

    




    public function dependsOn(int $order): array
    {
        return $this->dependsOn[$order] ?? [];
    }

    




    public function dependsOnTransitive(int $order): array
    {
        return $this->dependsOnTransitive[$order] ?? [];
    }

    




    public function dependents(int $order): array
    {
        return $this->dependents[$order] ?? [];
    }

    




    public function dependentsTransitive(int $order): array
    {
        return $this->dependentsTransitive[$order] ?? [];
    }

    




    public function ignoredRefs(int $order): array
    {
        return $this->ignoredRefs[$order] ?? [];
    }

    







    public function readySteps(array $done, array $started = []): array
    {
        $doneSet = array_flip($done);
        $startedSet = array_flip($started);

        $ready = [];
        foreach ($this->steps as $order) {
            if (isset($doneSet[$order]) || isset($startedSet[$order])) {
                continue;
            }
            if (self::allIn($this->dependsOnTransitive[$order], $doneSet)) {
                $ready[] = $order;
            }
        }

        return $ready;
    }

    





    public function waitsFor(int $order, array $done): array
    {
        $doneSet = array_flip($done);

        $waits = [];
        foreach ($this->dependsOnTransitive($order) as $dep) {
            if (!isset($doneSet[$dep])) {
                $waits[] = $dep;
            }
        }

        return $waits;
    }

    



    private static function allIn(array $orders, array $set): bool
    {
        foreach ($orders as $order) {
            if (!isset($set[$order])) {
                return false;
            }
        }

        return true;
    }

    





    private static function normalize(array $orders): array
    {
        $unique = array_values(array_unique($orders));
        sort($unique);

        return $unique;
    }
}

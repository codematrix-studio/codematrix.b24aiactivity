<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Storage\PipelineStepConfigStorage;

class StepConfigHash
{
    






    public static function chain(string $previousChainHash, array $rawRow, string $provider, string $model): string
    {
        return hash(
            'sha256',
            $previousChainHash . '|' . PipelineStepConfigStorage::computeHash($rawRow, $provider, $model)
        );
    }

    






    public static function matches(?string $storedHash, string $currentChainHash): bool
    {
        if ($storedHash === null || $storedHash === '') {
            return true;
        }

        return hash_equals($storedHash, $currentChainHash);
    }
}

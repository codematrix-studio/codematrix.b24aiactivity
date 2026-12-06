<?php


namespace Despi\Aiconnector\Main\Provider\Deferred;

interface DeferredGenerationAwareInterface
{
    








    public function isDeferredCall(string $modelOverride = '', bool $forImageStep = false): bool;

    





    public function submitChat(string $prompt, string $systemPrompt = '', string $modelOverride = ''): DeferredSubmitResult;

    



    public function pollOperation(DeferredOperation $operation): DeferredPollResult;

    


    public function supportsCancel(): bool;

    



    public function cancelOperation(DeferredOperation $operation): bool;
}

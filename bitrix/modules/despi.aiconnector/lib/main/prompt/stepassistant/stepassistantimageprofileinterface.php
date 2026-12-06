<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;




interface StepAssistantImageProfileInterface
{
    


    public function imageCatalog(): StepAssistantImageCatalog;

    




    public function acceptsImageInput(string $model): ?bool;

    





    public function stepIssues(array $rows): array;
}

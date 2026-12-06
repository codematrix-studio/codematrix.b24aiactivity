<?php


namespace Despi\Aiconnector\Main\Provider\ResponseLimit;

interface ResponseLimitAwareInterface
{
    




    public function setResponseMaxTokens(?int $maxTokens): void;

    


    public function getResponseMaxTokens(): ?int;
}

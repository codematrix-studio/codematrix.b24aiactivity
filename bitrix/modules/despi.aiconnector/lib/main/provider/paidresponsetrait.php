<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Dto\ProviderResponse;

trait PaidResponseTrait
{
    



    public ?ProviderResponse $paidResponse = null;

    


    public function withPaidResponse(ProviderResponse $response): static
    {
        if ($this->paidResponse === null) {
            $this->paidResponse = $response;
        }

        return $this;
    }
}

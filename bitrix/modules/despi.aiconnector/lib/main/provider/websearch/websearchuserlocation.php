<?php


namespace Despi\Aiconnector\Main\Provider\WebSearch;

class WebSearchUserLocation
{
    public function __construct(
        public readonly ?string $city = null,
        public readonly ?string $country = null,
        public readonly ?string $region = null,
        public readonly ?string $timezone = null,
    ) {}

    


    public function toRequestArray(): array
    {
        $result = ['type' => 'approximate'];

        if ($this->city !== null && $this->city !== '') {
            $result['city'] = $this->city;
        }
        if ($this->country !== null && $this->country !== '') {
            $result['country'] = $this->country;
        }
        if ($this->region !== null && $this->region !== '') {
            $result['region'] = $this->region;
        }
        if ($this->timezone !== null && $this->timezone !== '') {
            $result['timezone'] = $this->timezone;
        }

        return $result;
    }
}

<?php


namespace Despi\Aiconnector\Main\Provider\Deferred;

use Despi\Aiconnector\Main\Enum\ProviderType;

final class DeferredOperation
{
    
    public readonly array $payload;

    




    public function __construct(
        public readonly ProviderType $provider,
        public readonly string $model,
        public readonly string $externalId,
        public readonly int $submittedAt,
        array $payload = [],
    ) {
        $this->payload = $payload;
    }

    


    public function toArray(): array
    {
        return [
            'provider' => $this->provider->value,
            'model' => $this->model,
            'external_id' => $this->externalId,
            'submitted_at' => $this->submittedAt,
            'payload' => $this->payload,
        ];
    }

    







    public static function fromArray(array $data): ?self
    {
        $providerValue = $data['provider'] ?? null;
        if (!is_string($providerValue)) {
            return null;
        }
        $provider = ProviderType::tryFrom($providerValue);
        if ($provider === null) {
            return null;
        }

        $model = $data['model'] ?? null;
        if (!is_string($model)) {
            return null;
        }

        $externalId = $data['external_id'] ?? null;
        if (!is_string($externalId) || $externalId === '') {
            return null;
        }

        $submittedAtRaw = $data['submitted_at'] ?? null;
        if (is_int($submittedAtRaw)) {
            $submittedAt = $submittedAtRaw;
        } elseif (is_string($submittedAtRaw) && preg_match('/^-?\d+$/', $submittedAtRaw) === 1) {
            $submittedAt = (int) $submittedAtRaw;
        } else {
            return null;
        }

        $payload = [];
        if (array_key_exists('payload', $data)) {
            if (!is_array($data['payload'])) {
                return null;
            }
            
            $payload = $data['payload'];
        }

        return new self($provider, $model, $externalId, $submittedAt, $payload);
    }
}

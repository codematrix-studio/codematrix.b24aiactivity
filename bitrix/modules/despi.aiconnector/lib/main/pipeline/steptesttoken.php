<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Bitrix\Main\Security\Sign\Signer;
use Despi\Aiconnector\Main\Services\Module\LangMsg;




final class StepTestToken
{
    
    public const SALT = 'despi.aiconnector.step_test';

    
    public const VERSION = 1;

    
    private const MAX_LENGTH = 1048576;

    
    private const INT_KEYS = ['profile_id', 'step_index', 'step_order', 'entity_id', 'submitted_at'];

    


    public static function sign(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $encoded = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        return (new Signer())->sign($encoded, self::SALT);
    }

    





    public static function read(string $token): array
    {
        $data = self::unsignedData($token);
        if (!self::hasValidShape($data)) {
            throw self::invalid();
        }

        
        return [
            'profile_id' => $data['profile_id'],
            'step_index' => $data['step_index'],
            'step_order' => $data['step_order'],
            'step_type' => $data['step_type'],
            'entity_id' => $data['entity_id'],
            'operation' => $data['operation'],
            'input_template' => self::stringMap($data['input_template']),
            'sent_prompt' => $data['sent_prompt'],
            'submitted_at' => $data['submitted_at'],
            'previous_results' => self::stringMap($data['previous_results'] ?? null),
        ];
    }

    





    private static function unsignedData(string $token): array
    {
        if ($token === '' || strlen($token) > self::MAX_LENGTH) {
            throw self::invalid();
        }

        try {
            $encoded = (new Signer())->unsign($token, self::SALT);
        } catch (\Throwable) {
            throw self::invalid();
        }

        $json = base64_decode(strtr((string)$encoded, '-_', '+/'), true);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || ($data['v'] ?? null) !== self::VERSION) {
            throw self::invalid();
        }

        return $data;
    }

    


    private static function hasValidShape(array $data): bool
    {
        foreach (self::INT_KEYS as $key) {
            if (!is_int($data[$key] ?? null)) {
                return false;
            }
        }

        return is_string($data['step_type'] ?? null) && is_string($data['sent_prompt'] ?? null)
            && is_array($data['operation'] ?? null) && is_array($data['input_template'] ?? null);
    }

    




    private static function stringMap(mixed $value): array
    {
        $map = [];
        foreach (is_array($value) ? $value : [] as $key => $item) {
            $map[(string)$key] = is_scalar($item) ? (string)$item : '';
        }

        return $map;
    }

    private static function invalid(): \RuntimeException
    {
        return new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_TOKEN_INVALID'));
    }
}

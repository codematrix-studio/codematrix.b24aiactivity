<?php


namespace Despi\Aiconnector\Core\Tasker\Worker;

use Bitrix\Main\ArgumentException;







final class RetryBackoff
{
    













    public static function exponential(
        int $attempt,
        int $baseDelaySeconds,
        float $multiplier = 2.0,
        int $maxDelaySeconds = 0,
        float $jitter = 0.1
    ): int {
        if ($baseDelaySeconds < 1) {
            throw new ArgumentException('baseDelaySeconds must be greater than 0', 'baseDelaySeconds');
        }
        if ($multiplier < 1.0) {
            throw new ArgumentException('multiplier must be >= 1.0', 'multiplier');
        }
        if ($maxDelaySeconds < 0) {
            throw new ArgumentException('maxDelaySeconds must be >= 0 (0 means no cap)', 'maxDelaySeconds');
        }
        if ($jitter < 0.0 || $jitter >= 1.0) {
            throw new ArgumentException('jitter must be in [0, 1)', 'jitter');
        }

        
        
        $exponent = max(0, $attempt - 1);
        $delay = (float)$baseDelaySeconds * ($multiplier ** $exponent);

        if ($jitter > 0.0) {
            
            $randomness = (int)min((float)PHP_INT_MAX, $delay * $jitter);
            if ($randomness > 0) {
                $delay += random_int(-$randomness, $randomness);
            }
        }

        
        if ($maxDelaySeconds > 0 && $delay > $maxDelaySeconds) {
            return $maxDelaySeconds;
        }

        $result = (int)min((float)PHP_INT_MAX, ceil($delay));

        return max(1, $result);
    }
}

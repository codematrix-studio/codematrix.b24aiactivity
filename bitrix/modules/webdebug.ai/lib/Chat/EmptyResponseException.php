<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use RuntimeException;

/**
 * Provider returned an empty response after the retry.
 */
final class EmptyResponseException extends RuntimeException
{
}

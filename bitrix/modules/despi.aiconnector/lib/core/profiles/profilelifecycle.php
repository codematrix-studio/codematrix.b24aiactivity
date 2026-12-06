<?php



namespace Despi\Aiconnector\Core\Profiles;

final class ProfileLifecycle
{
    private const HANDLER_SUFFIX = '\\Main\\Profiles\\ProfileEvents';
    private const CORE_SEGMENT = '\\Core\\';

    private static bool $resolved = false;

    private static ?ProfileLifecycleHandler $handler = null;

    public static function dispatchBeforeDelete(int $profileId): void
    {
        self::handler()?->beforeDelete($profileId);
    }

    public static function dispatchAfterActivate(int $profileId): void
    {
        self::handler()?->afterActivate($profileId);
    }

    


    public static function setHandler(?ProfileLifecycleHandler $handler): void
    {
        self::$handler = $handler;
        self::$resolved = true;
    }

    


    public static function reset(): void
    {
        self::$handler = null;
        self::$resolved = false;
    }

    private static function handler(): ?ProfileLifecycleHandler
    {
        if (!self::$resolved) {
            self::$handler = self::resolve();
            self::$resolved = true;
        }
        return self::$handler;
    }

    private static function resolve(): ?ProfileLifecycleHandler
    {
        $namespace = __NAMESPACE__;
        $pos = strpos($namespace, self::CORE_SEGMENT);
        if ($pos === false || $pos === 0) {
            return null;
        }

        $class = substr($namespace, 0, $pos) . self::HANDLER_SUFFIX;
        if (!class_exists($class) || !is_subclass_of($class, ProfileLifecycleHandler::class)) {
            return null;
        }

        return new $class();
    }
}

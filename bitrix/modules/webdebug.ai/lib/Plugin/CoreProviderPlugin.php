<?php

declare(strict_types=1);

namespace WD\AI\Plugin;

use WD\AI\Plugin\Api\PluginApi;
use WD\AI\Plugin\Api\PluginContext;
use WD\AI\Plugin\Api\PluginInterface;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Support\File;
use WD\AI\Support\Reflection;

/**
 * Registers provider adapters shipped with the module.
 */
final class CoreProviderPlugin implements PluginInterface
{
	public function getId(): string
	{
		return 'core.providers';
	}

	public function getTitle(): string
	{
		return 'Core providers';
	}

	public function getVersion(): string
	{
		return '1.0.0';
	}

	public function getApiVersion(): string
	{
		return PluginApi::VERSION;
	}

	public function register(PluginContext $context): void
	{
		$root = dirname(__DIR__) . '/Provider/Adapter';
		$files = File::findFiles($root, 'php');

		foreach ($files as $file) {
			require_once $file;
		}

		foreach (Reflection::getChildrenClasses(AbstractProvider::class) as $class) {
			$filename = Reflection::getClassFilename($class);

			if ($filename === null || !in_array($filename, $files, true)) {
				continue;
			}

			/** @var class-string<AbstractProvider> $class */
			$context->registerProvider($class);
		}
	}
}

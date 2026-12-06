<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Application as BxApplication;
use Bitrix\Main\Composite\Helper as BxComposite;
use Bitrix\Main\Config\Option as BxOption;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'main:cache.set')]
final class CacheSet extends AbstractCommand
{
	private const COMPOSITE_MODES = ['off', 'standard', 'auto'];

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'component_cache' => [
					'description' => $this->loc('PARAM_COMPONENT_CACHE'),
					'type' => 'boolean',
				],
				'managed_cache' => [
					'description' => $this->loc('PARAM_MANAGED_CACHE'),
					'type' => 'boolean',
				],
				'composite_cache' => [
					'description' => $this->loc('PARAM_COMPOSITE_CACHE'),
					'enum' => self::COMPOSITE_MODES,
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'cache' => [
					'properties' => [
						'AFTER' => $this->stateSchema(),
						'BEFORE' => $this->stateSchema(),
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_WARNING'),
			$this->loc('HINT_TYPES'),
			$this->loc('HINT_COMPOSITE'),
			$this->loc('HINT_RESTORE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['component_cache' => false, 'composite_cache' => 'off'];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canManageCache()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$componentCache = $params['component_cache'] ?? null;
		$managedCache = $params['managed_cache'] ?? null;
		$compositeCache = trim((string)($params['composite_cache'] ?? ''));

		if (
			!is_bool($componentCache)
			&& !is_bool($managedCache)
			&& $compositeCache === ''
		) {
			throw new CommandException($this->loc('ERROR_EMPTY'));
		}

		if (
			$compositeCache !== ''
			&& !in_array($compositeCache, self::COMPOSITE_MODES, true)
		) {
			throw new CommandException($this->loc('ERROR_COMPOSITE'));
		}

		$before = $this->state();

		if (is_bool($componentCache)) {
			BxOption::set('main', 'component_cache_on', $componentCache ? 'Y' : 'N');
		}

		if (is_bool($managedCache)) {
			BxOption::set('main', 'component_managed_cache_on', $managedCache ? 'Y' : 'N');

			if (!$managedCache && $before['MANAGED_CACHE']) {
				BxApplication::getInstance()->getTaggedCache()->clearByTag(true);
			}
		}

		if ($compositeCache !== '') {
			$this->setComposite($compositeCache);
			BxApplication::resetAccelerator();
		}

		return [
			'cache' => [
				'AFTER' => $this->state(),
				'BEFORE' => $before,
			],
		];
	}

	/**
	 * @param string $mode
	 * @return void
	 */
	private function setComposite(string $mode): void
	{
		$options = BxComposite::getOptions();

		if ($mode === 'off') {
			BxComposite::setEnabled(false);
			$options['AUTO_COMPOSITE'] = 'N';
			$options['FRAME_MODE'] = 'N';
			$options['AUTO_UPDATE_TTL'] = '0';
		} elseif ($mode === 'standard') {
			BxComposite::setEnabled(true);
			$options['AUTO_COMPOSITE'] = 'N';
		} else {
			BxComposite::setEnabled(true);
			$options['AUTO_COMPOSITE'] = 'Y';
			$options['AUTO_UPDATE'] = 'Y';
			$options['FRAME_MODE'] = 'Y';
			$options['FRAME_TYPE'] = 'DYNAMIC_WITH_STUB';

			if ((int)($options['AUTO_UPDATE_TTL'] ?? 0) <= 0) {
				$options['AUTO_UPDATE_TTL'] = '120';
			}
		}

		BxComposite::setOptions($options);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function state(): array
	{
		$options = BxComposite::getOptions();
		$composite = BxComposite::isOn();
		$auto = $composite && ($options['AUTO_COMPOSITE'] ?? 'N') === 'Y';

		return [
			'AUTO_COMPOSITE' => $auto,
			'COMPONENT_CACHE' => BxOption::get('main', 'component_cache_on', 'Y') === 'Y',
			'COMPOSITE' => $composite,
			'COMPOSITE_MODE' => $composite ? ($auto ? 'auto' : 'standard') : 'off',
			'MANAGED_CACHE' => BxOption::get('main', 'component_managed_cache_on', 'Y') === 'Y',
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function stateSchema(): array
	{
		return [
			'properties' => [
				'AUTO_COMPOSITE' => ['type' => 'boolean'],
				'COMPONENT_CACHE' => ['type' => 'boolean'],
				'COMPOSITE' => ['type' => 'boolean'],
				'COMPOSITE_MODE' => ['enum' => self::COMPOSITE_MODES, 'type' => 'string'],
				'MANAGED_CACHE' => ['type' => 'boolean'],
			],
			'type' => 'object',
		];
	}
}

<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\OpenAi;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;

/**
 * OpenAI chat completions API and compatible services.
 */
class OpenAi extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRtAGAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSHsGAAABoL9t2/FGXtSd1B7bM8e2sxrbXNu2bXt3'
		. 'PLMa27a5tjG2ikzNtA2uH943X79pREyAXE4ZOvrbTH84kP/PnDuaq/an3bOzkMj+f99pV9uG7ApQw4OPJdSm'
		. 'uBdysVeV+0MWquc2rT0JY6oBgnunP3r5wGF3jf6+DHNr27iGLVs2Sjx/0R8EAX69v4nsKSNX+wH+2LX3+In9'
		. '3858KCPq/NxTDlSMbyKnsQ/n4zR8dt7AqPOQfhgoeTpKjttPLHEEFE5p45r3S6D6VY+c1nv2EPag3x+0wF9D'
		. '3eqUDSxNkMO4674NYeZseOOmoUNvem1dlsHZG1z6AMjqIofdF5djZo/vFCtrzMWjsgCyRrrQ9oGFPmCaJ1Kr'
		. 'T7Ixy5f0kOOeuwD2ptckY9yxMID/ctlTH/kfM/Td9XGqYeMlAAvjHCU8eQz74eaW6Mt2BjAPPVtfNW+4Gai4'
		. 'zknjOQEi7oo3Ws0sxsyd1EGuXnwM2JoYqel6zLxMYJlXkncGpn9NP4/sCTdOe6m5A70QhpJBEVKXAviX9JoI'
		. 'LPBISvnF+OW2BNk9fVZWwF/3JUdqsR8YZfO8GwYyH4zTqEipv8DxVxspYrvx5zCrNw+Jsukz4KtEy4Bc4NTl'
		. 'Ug0Khyti3acOAEHMwikdbTcH4GRrI34NUHSzauTLsMVe/XUIyubfubEa8/irjYzO+VDU3RhaCoz11ORXfB0t'
		. 'XReWQejra2KVfO9fBuGfb02Q2p6GiqHGFOBAa7nU8sNMCO99sq7MZu+ewfSv7qsWJ8E/XFLz/4EP5E7Kg/8C'
		. 'VH+SpIid5pZg5o67KgdK+0oaWQJFvd3IuWTotgBUVkLVjpHRNsVcsSuI6QtAVrqkF0PwT303SrYUQvinW2/9'
		. 'MQzFsy6xSWmP7TXM3+tI+hzYEOOGeezlhlLDl44Cp95qapNaj8q2zZCkBcB8uVMwOUPW9C8LgD/uSrJJPZZV'
		. 'GquTz0toy2CvInoHbQlB1YZBXpviH8kCgm9K+hzYFONG7qVyfEkuQP4X6TbpytPAuf7SCyH4t4EbvgxnGT6K'
		. 's4CjLzaw6dZiYHW8RpRAcT8ni2T8hq+js44+fu03qxjCP94Ub/GMA0qHqtl/wCe2J4HTj6a59UtS1GU7A+Cf'
		. '38hQm4PAZGkycKidpdG8CgjsvDw6yZ1UKfXR08CTFn0I/N9cQ0qAiV5D8Tf+EIaS2f1/d0taAoyy9SmCkpGK'
		. 'XwWU3G6RGrxwBMguxpfhLCOCZ7GT+v9A6AWpnw84e7VNuuDzfIDcS51dmutG9Abgc0mvB4GcxxNs8g5cVwmh'
		. 'LYO9kbyDtoTc0DxggaTkVQBVK3vZpMQ7fwcKJmfY0r8sAFfmRtAMA3xj2tikJm+cBI693FBq+NIxTBei1wOf'
		. 'S6rzuw32PVHHJl08owjCP916609hKNxS4ka9vyH0oqT0bAjkGAT3XBljU/SIbVVQWQmB7cMuyXGjdxGUjJTU'
		. 'txRyrhx7DrN0XmeblPRxNcC/D6Uqw+fG+8D/zSUN98OJFuqz0o959r3mlrpP7g1D5kctJXV0o/V+YIokDfXD'
		. 'qTZS/C0/hTH/vj9ZsVd/HYSyhV1luuEZA5QONXoUQX4nSWr48jGD6k13zi+D0NfXxMqanlOzm4uANfFG65MQ'
		. 'uNGQMiYXYAaBA0/VVcRhhTW6/BSQO0Bm4tfAJJu8gzdWYZ4b304RG716HEefKO7BTCD8rseiUcC+5jYp6Z4/'
		. 'oWJlH4/sCbf9AvBLSqQJvZb4AZamyj6oBMLPR5KavTj1xgTZPf1W+zFneCV5VwKZeZjrmipi4lbg6MUOHHeY'
		. 'mItZMquVJCXsIWL17EZyeF05sKmhC/WeOYQZ2Hl5tMwWRyMcfSJBTuMWAixpXJPY674NYf7/SJrsV1YaoaNj'
		. '01XD9L0Au3o66764DDP7k9aK6JkJ+Obf30Y1H5kFkDX6khhbbKdx2ZjlS3rIYfcc4EO5e8NZzOx1r980dOhN'
		. 'b2zIwQx9e32cHCauALI7uaQhfxpA0O8PYj/0bD059b4RAL70uqU2kwssDksmtpfj6OdKgcPpcj9q4LyzYUf5'
		. 'D8c6ajqpAii/R+c1Kv3Bmd/sO358764/APyrR6REaPrg7wDBD6LPj5nYqGXLhnFtt2KWfT/6rmEDr3hsxr4g'
		. 'QPXYBNXapnOrsYb85VXYc1+MUy1OePSgxWFg1xDV8nbv/ON3ULjznjTV/uZ3zP47PxD2Z347emiKXAYAVlA4'
		. 'IC4AAACQAwCdASpAAEAAPpFIoEwlpCMiIggAsBIJaQAAEDdTUAV4hbkAAP74zvV4AAAA';

	public static function getId(): string
	{
		return 'openai';
	}

	public static function getTitle(): string
	{
		return 'OpenAI';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://platform.openai.com/signup';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://api.openai.com/v1',
			'max_tokens' => 16384,
			'model' => 'gpt-4o-mini',
			'retries' => 5,
			'temperature' => 0.7,
			'timeout' => 30,
		];
	}

	public static function getCapabilities(): array
	{
		return [
			self::CAPABILITY_TOOLS,
			self::CAPABILITY_STREAMING,
			self::CAPABILITY_STRUCTURED_OUTPUT,
		];
	}

	public static function getModels(): array
	{
		return [
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 128000,
				'default' => true,
				'id' => 'gpt-4o-mini',
				'max_output_tokens' => 16384,
				'title' => 'GPT-4o mini',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 128000,
				'id' => 'gpt-4o',
				'max_output_tokens' => 16384,
				'title' => 'GPT-4o',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 1047576,
				'id' => 'gpt-4.1',
				'max_output_tokens' => 32768,
				'title' => 'GPT-4.1',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 1047576,
				'id' => 'gpt-4.1-mini',
				'max_output_tokens' => 32768,
				'title' => 'GPT-4.1 mini',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
				],
				'context_window' => 200000,
				'id' => 'o3',
				'max_output_tokens' => 100000,
				'title' => 'o3',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
				],
				'context_window' => 200000,
				'id' => 'o4-mini',
				'max_output_tokens' => 100000,
				'title' => 'o4 mini',
			],
		];
	}

	public static function getConfigSchema(): array
	{
		return [
			'properties' => [
				'base_url' => [
					'description' => (string)Loc::getMessage('BASE_URL', class: static::class),
					'format' => 'uri',
					'type' => 'string',
				],
				'max_tokens' => [
					'maximum' => 100000,
					'minimum' => 1,
					'type' => 'integer',
				],
				'model' => [
					'description' => (string)Loc::getMessage('MODEL', class: static::class),
					'type' => 'string',
				],
				'retries' => [
					'maximum' => 5,
					'minimum' => 0,
					'type' => 'integer',
				],
				'temperature' => [
					'maximum' => 2,
					'minimum' => 0,
					'type' => 'number',
				],
				'timeout' => [
					'maximum' => 600,
					'minimum' => 1,
					'type' => 'integer',
				],
				'title' => [
					'description' => (string)Loc::getMessage('TITLE', class: static::class),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}
}

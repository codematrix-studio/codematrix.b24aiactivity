<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\LmStudio;

use WD\AI\Localization\Loc;
use WD\AI\Provider\Adapter\OpenAi\OpenAi;

/**
 * LM Studio OpenAI-compatible local server.
 */
final class LmStudio extends OpenAi
{
	protected const ICON_WEBP = 'UklGRrALAABXRUJQVlA4TKQLAAAvP8APEAlFbRtJSjvzCn/Ee2CI6P8ElOuo6EY8fwRtVLBJi5qBowu2'
		. 'jSQpqrunNTf/EJ8tfvODYNpGkuSw7y8dGnxo0TGJJElyOOGhi6Pzxii5/qc1+KUXHMBQAJznXj43tQDr'
		. 't+6FqATH7DULlUoJ4JpWw5shx7/AASFD7StCh03PB4B0dOv3hoG0bRr/svd7iIgJ6FcMXQ2hIlR5TlvO'
		. 'timS5UTDMDNuYDSXvP89MDOa7SZNdYbU9WdW+6zgNdvxp+S7VJ0eqczQ96bPbMdvugqpzMxsD60AliTZ'
		. 'pq3qdW3rfdqa/0Bs29jnnHv3gmPb2rHnvLFt27aHkDbdX4ejyizS2bbL3zZzIdu2nbY5Vlh2ym0YR2Uc'
		. 'MzO3H8r9C8YRM6MdlBhIkhoFapSQU3OIX6DratsiyWmaZWYzM7MzjJjZvgffAF2FL8AhM2XMzMwMg8vU'
		. 'VVJXde8tvGa7/tdMX7V+mRlC+iJLA9IvZ+syRKvu0DD6g46MksO2bSRJ9N7Xf8EXiW0kOZLE6D3pv636'
		. '/juDgdtGiip54XDpFQkMBvUPnBlNoI83mD9siIrbtjbjV/WGMhdVa0ObypUZiQxkRHKQkossCLILJYRE'
		. 'E6GiUICapqkDRAbdecreD57nd719Xj62v3+bPfOz0LpWTaG79/aGrh2MzV1Yqe3ZKhSGNpXtzxiRkaEm'
		. 'mkI9f3aQm5ZCvlKroaiRhc78qy6m87Np7Gn/37P3zte39csaveHhd5TAewsjTderee3SRsvwVi7fUjR1'
		. 'CJoG8kJNLtNScKqoTaGaJcaGYjZN/F/a6Fm7frja/NUBSeC6lIrUBSps3VKOxammVZRQVEVTD+Oolhwh'
		. 'FGrj2BSa6obyzO1CWet5pdp0AndPEpQT/2yRbW4IxlBTH7Xj0KolS1RDW3WCnMsxO2T8zUiC4jvkuz1U'
		. '+h84Y4xNQeeiTlqtVocxbe8Fx02CApBA3aOHsx0iJwLmY3Uz3hqDNDFAjWxgH6s2YvXmanUwDZ688Hx8'
		. 'mkBBAnHn7t7wZc32IcwLUUNROQZCYb8KRaUpSqBQIGrEefWmwZtXLaOvQILKG4aTs9u5AutUTZLEcCHO'
		. 'apRmU4WwAQBQQ23D8uXFveGZpOwquHVlI3lRraFLZpRx/VqEarTDrTmoJJFGAWZs55Sru66bX0/B1b2h'
		. '7HahOBTzGqEhsLeDjf2wVhvnVg158BCtx9rBxOdQKOZmHm0zX9hwUas3y7cuqtaFNpXj/9L8Udnvl91j'
		. 'wh71sEFEEpzIpRIoiGSgp/8P97fQYp+Z1521W9EHMgnzZpJyfOeUq8KvfGvTcmXCCPOmBBt73ep5H165'
		. 'AGLLYCtn+ClWxQQw366+r8t9vC1QLtwe8fdof/0qnFhRqEYWIlmO/BYZGR3iCKJv1NpsbyM7nwHg1QHQ'
		. 'HAytdfc2rkf7/nnlYImJHm2Z2yUlK2E2VHYJwK4UKdJGP4AQCgtsICmquFiBlvfa7O/VRC3UBFQP4y6e'
		. '7Xc2UR0EcldWAIiNAG/mCoB45kG840u8SjLwYZmZmasQZZwNmb1hVktAVEV1NNBINtS08gpWkh8ARD8I'
		. 'Q7Ib3v4p7jmCd33BT0O59vjctFOOUM6eMmctU1FARHU1yuPqqRQqpCyBtPqpQlnHoQM6wrXU0WQuFOuQ'
		. 'WyagqYQmCZVxVE6b1RnK25CEvhciQL4GaeZyV7WHQWg2g3d+w14CvZUtoM0JOqn2+HLb/mtqEQAKKS1P'
		. 'BpQw7XUqD2lDQiJ2/g2PXsNOEBYHadUI1WzLBjUtCwUA+F7LqdmCwSStnrNHWrsurMDlTXj6UZh9Y5Zx'
		. 'TEQNiqsGH6p6sDUoAmSUXHGCcdcqmKpOk0OIWkOwXTOPMSmxhOvrnAAnAxY6tlsnS4CPnOwm8LZvsGdb'
		. 'AAqz7l0Nkt25HdnW5CVRlnp10wBEkQgoMJc78jCsCmYz8fYv2AlgjzgJJDlRq7yd5SwYcXe307dGDS3V'
		. 'pFjXddA5dG74h8pWBh2rYi1LtAYR5hUwpnct1qC0iJSmoFd9pOICrZ3dAPedwkNpRCuzgM72niBwvEeV'
		. 'SSqqFBPYRrbnc0eQAkBhlfKXwdYc3vIGJ51HLGMqmMXDV7CbiARIinUMuKUaqrFTV9CBtuFuuQAArqxF'
		. 'cGUbludieitkOJfUDM+/ip/WPppXU2shRexrjb23LQEAcBF/BWD+IJLy0CEYoIXA1UsKgt3WyuybyfIA'
		. '60Hwao9Xzf2rj14b7khmKoLpsXd8gxhActNQk1qEEt6ZMitepQEF9K/+tFEJEWfl2gvwxB3MAELlAqbb'
		. 'QQaW9cC6B0nq4y2hsI/307mQYowaVKdUNkDDFiRHneKEQoCBc7s2QNWKYbOqO9YIJsSGASypcqbCNJwn'
		. 'H2kP5nFDSlCzmJVwc4O5GKAvBlON1IGXdtHGWxEAyFdxNg1YsFVn11nn+ghBfe8e64jQkDJwCbUAe3l7'
		. 'OW3Y+dABQIG8FpwTwPMbcnQWMxW22eS6tS2chELXF3PqFoAhRQqP/MQHxEVCIX/lcRAa15spDZ1QBtwk'
		. 'F+6AIsjuszuzhuU7zBfR+H9ThsFzIgMW5pbMGR9alm/8qjMLDBH+dMDtU39RBls2fTvK/40ZP2DuNNHY'
		. 'MsNPKXIEBYgyD+TmzIeG+vgP/9FQa1/2gnsAyGJq+hhnrgalKe7tMUrLDmqKnRIn5QGEygDnwy02kFoL'
		. 'ewSlQEitxk8bLpKtMWtZW5gQ6P0+aBJKaUB8eZMexSa07r2OqYqZ3DEV65dMUFMx6N7eYA5aYy8AwJKS'
		. 'nf4UVOipe4hj6zE14MDpGkpV06EBMFJDoQiXbKqxnXJieS0oQPSFxq/MRdXrYII1kmn/E3ZiydUcd0GK'
		. 'YCOyiPBtVP10keDL2IhiamIx8CMoDrKf3ZjfLrT2NjEZCDj/qgoMSHqvbsfDWIPpDKuqoVScaSogw9IJ'
		. 'qbjxHGGrtzYcDeG/jxehgIMQs7lNXUVLh/c6F6r6cwqANxMPRn4Ud2c7HSollQG34e+hi6SwDJWCrIJu'
		. 'oWX+M5+X/wxmjvvnIbS05wTDEidZb+4qQKXQxgWdw3W9XLazaVseZwg/6BM0vrp/Lp9VM7BqGxhYhWmU'
		. 'mAMOZfmnpYkHCwBCAFirlq2ROnjbpHLHWMA/83wDANwld076edk4WveIff4Id8ANUcDKBmDfa8Q+ueZ2'
		. 'yPa2WgDP2zIAAL8ao9I5xlpgjP57BOXH0OXQNtxkWB0i+uuKHG51C6DGCfp/7rZgCAvXeFI4GhPSJNCH'
		. 'nnA6/atxDImf/pTCyYAjYlnQ3m3HDAsAlLVAf8YyPRd0ZhDhfB7t/ssRCansKedTCdSe2186Urk59jyR'
		. 'pN4lxulriycHFrT42kOgj+oBgjJIjM7JnDOH7Jn8bOp9TlD+1Dunr1cve/hlqVgGACcDq4oYWr1OwaIz'
		. 'tgWlgUnhDUzyJoxHON0s+noQ/i4/xXPpwc1utB40jertlJOeDXF0+bEKy2KRJjVQROoeBsY9y9yH7/k8'
		. 'vIYEX2+dXu/MPPo/ZkSWGFm01ajCClpHW0tiqvw4x4S99/+6k+ADOL9cFb+iN7a0kSs0O8T7OkChpsD+'
		. '8si0ZPygVQl5WUAAvmH58gIbW9zONSQBErivHS+2nluubupkWK0M1RVVMUiTvAYTC/HCx7dV3XixFtsS'
		. 'eABIEDi/Wp9MlivHN98LovogExZgQ7nyb2us/qpDxmFMOh+oEeWUhbn243YsyuiZtJ2FYW2ABKXdP/vt'
		. 'XvCcX9jq7d3MF0sTiS+w1YztOA2HUiwkDGOOMXvm7otZtN1+mCFNkHvL48XpTSuWkUuHc5PnVZvbtoql'
		. '9clyfAkj6tLEQz3DTaI4E0Fx08aUBZ5cKnsq383Cby9n9qO936fdndnFcQKHYU1QSOBLUHfF3Fr6wvZA'
		. '5txKfej3f1AgL5JLNALhRUwAphhBEjrHpDPL3M8Hye/l7vfVZYK3nxznzz+BSOD+FmdGE6gE5b99CqwA';

	public static function getId(): string
	{
		return 'lmstudio';
	}

	public static function getTitle(): string
	{
		return 'LM Studio';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'http://localhost:1234/v1',
			'capabilities' => [
				self::CAPABILITY_TOOLS,
				self::CAPABILITY_STREAMING,
			],
			'max_tokens' => 8192,
			'model' => '',
			'requires_key' => false,
			'retries' => 5,
			'temperature' => 0.7,
			'timeout' => 60,
		];
	}

	public static function isCapabilitiesConfigurable(): bool
	{
		return true;
	}

	public static function requiresKey(): bool
	{
		return false;
	}

	public static function getCapabilities(): array
	{
		return [
			self::CAPABILITY_TOOLS,
			self::CAPABILITY_STREAMING,
		];
	}

	public static function getModels(): array
	{
		return [];
	}
}

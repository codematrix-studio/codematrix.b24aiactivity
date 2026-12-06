<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Error;
use Bitrix\Main\AccessDeniedException;
use Despi\Aiconnector\Main\Services\Module\LangMsg as LangMsg;

class Api extends Controller
{
	private const MODULE_ID = 'despi.aiconnector';
	private const INTERNAL_ERROR_CODE = 'orm_crud_internal_error';

	


	protected function getDefaultPreFilters()
	{
		return [
			new Authentication(),
			new HttpMethod([HttpMethod::METHOD_POST]),
			new Csrf(),
		];
	}

	






	public function listAction(
		string $table,
		int $profileId = 0,
		array $filter = [],
		array $select = [],
		array $order = [],
		int $limit = 50,
		int $offset = 0,
	): ?string {
		return $this->handle(static fn (Crud $svc): array => $svc->list($table, $profileId, $filter, $select, $order, $limit, $offset));
	}

	


	public function getAction(string $table, int $id, int $profileId = 0): ?string
	{
		return $this->handle(static fn (Crud $svc): ?array => $svc->get($table, $profileId, $id));
	}

	




	public function addAction(string $table, array $fields, int $profileId = 0): ?string
	{
		return $this->handle(static fn (Crud $svc): array => $svc->add($table, $profileId, $fields));
	}

	




	public function updateAction(string $table, int $id, array $fields, int $profileId = 0): ?string
	{
		return $this->handle(static fn (Crud $svc): array => $svc->update($table, $profileId, $id, $fields));
	}

	


	public function deleteAction(string $table, int $id, int $profileId = 0): ?string
	{
		return $this->handle(static fn (Crud $svc): bool => $svc->delete($table, $profileId, $id));
	}

	






	public function manifestAction(): ?string
	{
		$this->assertAdminAccess();
		return $this->returnJson([
			'version' => Registry::MANIFEST_VERSION,
			'tables' => Registry::listBases(),
		]);
	}

	

	private function assertAdminAccess(): void
	{
		global $USER;
		if (!($USER instanceof \CUser) || !$USER->IsAdmin()) {
			throw new AccessDeniedException('Access denied');
		}
	}

	


	private function handle(callable $op): ?string
	{
		$this->assertAdminAccess();
		try {
			$svc = new Crud();
			$result = $op($svc);
			return $this->returnJson($result);
		} catch (HookException $e) {
			$this->addError(new Error($e->getMessage()));
			return $this->returnJson(['success' => false]);
		} catch (\Throwable $e) {
			$this->addInternalError($e);
			return $this->returnJson(['success' => false]);
		}
	}

	




	private function addInternalError(\Throwable $e): void
	{
		try {
			\CEventLog::Add([
				'SEVERITY' => 'ERROR',
				'AUDIT_TYPE_ID' => 'ORM_CRUD_ERROR',
				'MODULE_ID' => self::MODULE_ID,
				'ITEM_ID' => $this->getCurrentAction()->getName(),
				'DESCRIPTION' => get_class($e) . ': ' . $e->getMessage()
					. ' [' . $e->getFile() . ':' . $e->getLine() . "]\n" . $e->getTraceAsString(),
			]);
		} catch (\Throwable) {
			
		}
		$this->addError(new Error(
			LangMsg::get('ORM_CRUD_INTERNAL_ERROR', [], 'Internal error while processing the request'),
			self::INTERNAL_ERROR_CODE,
		));
	}

	private function returnJson(mixed $result): ?string
	{
		try {
			$encoded = Json::encode($result);
			return is_string($encoded) ? $encoded : null;
		} catch (\Throwable $e) {
			$this->addError(new Error($e->getMessage()));
		}
		return null;
	}
}

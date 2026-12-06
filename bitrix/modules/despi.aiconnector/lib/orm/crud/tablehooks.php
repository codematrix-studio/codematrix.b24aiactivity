<?php




namespace Despi\Aiconnector\Orm\Crud;

abstract class TableHooks
{
	





	public function beforeAdd(array &$fields, int $profileId): void {}

	





	public function beforeUpdate(int $id, array &$fields, int $profileId): void {}

	



	public function beforeDelete(int $id, int $profileId): void {}

	













	public function journalAdd(int $newId, array $fields, int $profileId): ?JournalEntry { return null; }

	





	public function journalUpdate(int $id, array $fields, int $profileId): ?JournalEntry { return null; }

	




	public function journalDelete(int $id, int $profileId): ?JournalEntry { return null; }
}

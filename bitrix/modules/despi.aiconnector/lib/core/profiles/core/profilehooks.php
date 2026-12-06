<?php



namespace Despi\Aiconnector\Core\Profiles\Core;

use Despi\Aiconnector\Core\Debug\FileController;
use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Profiles\ProfileLifecycle;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Services\Module\LangMsg;
use Despi\Aiconnector\Core\Settings\Core\SettingsService;
use Despi\Aiconnector\Orm\Crud\HookException;
use Despi\Aiconnector\Orm\Crud\JournalEntry;
use Despi\Aiconnector\Orm\Crud\ProfileCascadeCleaner;
use Despi\Aiconnector\Orm\Crud\TableHooks;

class ProfileHooks extends TableHooks
{
    
    private const TRACKED_FIELDS = ['NAME', 'ACTIVE'];

    
    private ?array $snapshotBeforeUpdate = null;

    
    private ?array $snapshotBeforeDelete = null;

    
    private ?array $cascadeReport = null;

    
    private bool $activationPending = false;

    


    public function beforeAdd(array &$fields, int $profileId): void
    {
        
        
        
        
        $fields['ACTIVE'] = 'N';
    }

    


    public function beforeUpdate(int $id, array &$fields, int $profileId): void
    {
        $this->normalizeActive($fields);
        
        
        $this->snapshotBeforeUpdate = $this->loadSnapshot($id);
        $this->activationPending = $this->isActivation($this->snapshotBeforeUpdate, $fields);
    }

    public function beforeDelete(int $id, int $profileId): void
    {
        if (ProfileManager::getInstance()->isDefaultProfile($id)) {
            throw new HookException('Cannot delete the default profile');
        }
        
        $this->snapshotBeforeDelete = $this->loadSnapshot($id);

        
        
        
        
        
        $this->cascadeReport = ProfileCascadeCleaner::clean($id);
        
        
        SettingsService::resetCache($id);
        
        
        FileController::forgetProfile($id);

        
        ProfileLifecycle::dispatchBeforeDelete($id);
    }

    


    public function journalAdd(int $newId, array $fields, int $profileId): ?JournalEntry
    {
        $name = $this->fieldString($fields, 'NAME');
        return JournalEntry::for([
            'message' => LangMsg::get('PROFILE_SERVICE_JOURNAL_CREATE_MESSAGE', ['#NAME#' => $name]),
            'name' => $name,
            'active' => ($fields['ACTIVE'] ?? 'Y') === 'Y',
        ]);
    }

    


    public function journalUpdate(int $id, array $fields, int $profileId): ?JournalEntry
    {
        
        
        if ($this->activationPending) {
            $this->activationPending = false;
            ProfileLifecycle::dispatchAfterActivate($id);
        }

        $old = $this->snapshotBeforeUpdate;
        if ($old === null) {
            
            
            
            return null;
        }

        $changes = [];
        foreach (self::TRACKED_FIELDS as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $oldValue = $this->fieldString($old, $key);
            $newValue = is_scalar($fields[$key]) ? (string)$fields[$key] : '';
            if ($oldValue !== $newValue) {
                $changes[$key] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        if ($changes === []) {
            return JournalEntry::skip();
        }

        $name = $this->fieldString($old, 'NAME');
        return JournalEntry::for([
            'message' => LangMsg::get('PROFILE_SERVICE_JOURNAL_UPDATE_MESSAGE', ['#NAME#' => $name]),
            'changes' => $changes,
        ]);
    }

    public function journalDelete(int $id, int $profileId): ?JournalEntry
    {
        $name = $this->fieldString($this->snapshotBeforeDelete ?? [], 'NAME');
        $report = $this->cascadeReport ?? [];
        $summary = ProfileCascadeCleaner::summary($report);

        $payload = [
            'message' => LangMsg::get('PROFILE_SERVICE_JOURNAL_DELETE_MESSAGE_WITH_CASCADE', [
                '#NAME#' => $name,
                '#TABLES#' => (string)$summary['tables'],
                '#ROWS#' => (string)$summary['rows'],
            ]),
            'name' => $name,
            'cascade' => [
                'tables' => $summary['tables'],
                'rows' => $summary['rows'],
                'details' => $report,
            ],
        ];

        
        
        
        return JournalEntry::for($payload)
            ->withProfileId(ProfileManager::getInstance()->getDefaultProfileId());
    }

    


    private function normalizeActive(array &$fields): void
    {
        if (!array_key_exists('ACTIVE', $fields)) {
            return;
        }
        $value = $fields['ACTIVE'];
        if (is_string($value)) {
            $fields['ACTIVE'] = $value === 'true' || $value === 'Y' ? 'Y' : 'N';
            return;
        }
        if (is_bool($value)) {
            $fields['ACTIVE'] = $value ? 'Y' : 'N';
        }
    }

    






    private function isActivation(?array $old, array $fields): bool
    {
        if ($old === null || !array_key_exists('ACTIVE', $fields) || $fields['ACTIVE'] !== 'Y') {
            return false;
        }
        return $this->fieldString($old, 'ACTIVE') !== 'Y';
    }

    


    private function loadSnapshot(int $id): ?array
    {
        $row = ProfileTable::getList([
            'filter' => ['=ID' => $id],
            'select' => array_merge(['ID'], self::TRACKED_FIELDS),
            'limit' => 1,
        ])->fetch();
        return is_array($row) ? $row : null;
    }

    


    private function fieldString(array $row, string $key): string
    {
        $v = $row[$key] ?? null;
        return is_scalar($v) ? (string)$v : '';
    }
}

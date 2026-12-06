<?php



namespace Despi\Aiconnector\Main\PromptCollection;

use Despi\Aiconnector\Orm\Crud\JournalEntry;
use Despi\Aiconnector\Orm\Crud\TableHooks;

class PromptCollectionHooks extends TableHooks
{
    
    private const TRACKED_FIELDS = ['NAME', 'PURPOSE', 'PROMPT', 'TAGS'];

    
    private ?array $snapshotBeforeUpdate = null;

    
    private ?array $snapshotBeforeDelete = null;

    


    public function beforeAdd(array &$fields, int $profileId): void
    {
        if (array_key_exists('TAGS', $fields)) {
            $fields['TAGS'] = $this->normalizeTags($fields['TAGS']);
        }
    }

    


    public function beforeUpdate(int $id, array &$fields, int $profileId): void
    {
        if (array_key_exists('TAGS', $fields)) {
            $fields['TAGS'] = $this->normalizeTags($fields['TAGS']);
        }
        
        
        $this->snapshotBeforeUpdate = $this->loadSnapshot($id);
    }

    public function beforeDelete(int $id, int $profileId): void
    {
        
        $this->snapshotBeforeDelete = $this->loadSnapshot($id);
    }

    







    public function journalAdd(int $newId, array $fields, int $profileId): ?JournalEntry
    {
        return JournalEntry::for([
            'snapshot' => $this->buildSnapshot($fields),
        ]);
    }

    







    public function journalUpdate(int $id, array $fields, int $profileId): ?JournalEntry
    {
        $old = $this->snapshotBeforeUpdate;
        if ($old === null) {
            
            
            return null;
        }

        $changes = [];
        foreach (self::TRACKED_FIELDS as $key) {
            if (!array_key_exists($key, $fields)) {
                
                
                continue;
            }
            $oldValue = $this->coerceTracked($key, $old[$key] ?? null);
            $newValue = $this->coerceTracked($key, $fields[$key]);
            if ($oldValue !== $newValue) {
                $changes[$key] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        if ($changes === []) {
            return JournalEntry::skip();
        }

        return JournalEntry::for(['changes' => $changes]);
    }

    public function journalDelete(int $id, int $profileId): ?JournalEntry
    {
        return JournalEntry::for([
            'name' => $this->fieldString($this->snapshotBeforeDelete ?? [], 'NAME'),
        ]);
    }

    


    private function loadSnapshot(int $id): ?array
    {
        $row = PromptCollectionTable::getList([
            'filter' => ['=ID' => $id],
            'select' => array_merge(['ID'], self::TRACKED_FIELDS),
            'limit' => 1,
        ])->fetch();
        return is_array($row) ? $row : null;
    }

    








    private function buildSnapshot(array $row): array
    {
        $out = [];
        foreach (self::TRACKED_FIELDS as $key) {
            $out[$key] = $this->coerceTracked($key, $row[$key] ?? null);
        }
        return $out;
    }

    







    private function coerceTracked(string $key, mixed $value): mixed
    {
        if ($key === 'TAGS') {
            if (!is_array($value)) {
                return [];
            }
            return array_values(array_map(
                static fn(mixed $v): string => is_scalar($v) ? (string)$v : '',
                $value,
            ));
        }
        return is_scalar($value) ? (string)$value : '';
    }

    


    private function fieldString(array $row, string $key): string
    {
        $v = $row[$key] ?? null;
        return is_scalar($v) ? (string)$v : '';
    }

    


    private function normalizeTags(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach ($raw as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $tag = trim((string)$item);
            if ($tag === '') {
                continue;
            }
            $clean[$tag] = true;
        }
        return array_keys($clean);
    }
}

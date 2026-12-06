<?php



namespace Despi\Aiconnector\Core\Profiles;

interface ProfileLifecycleHandler
{
    



    public function beforeDelete(int $profileId): void;

    





    public function afterActivate(int $profileId): void;
}

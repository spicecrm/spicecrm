<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACLProfiles;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the initial acl profile of a fresh installation
 *
 * object based acl is on by default, so without any acl profile even the administrator sees empty lists after the core package is loaded.
 * the first core package load therefore creates the profile "SpiceCRM All" with the object "SpiceCRM All" (all records of the
 * Application module, released) and assigns it to the administrator created by the installer (user id 1). the ids are fixed, so every
 * installation gets the same records
 */
class SpiceACLInitialProfile
{
    const OBJECT_ID = '6375b9f8-da6d-549a-3d49-cc700e9eb89d';
    const PROFILE_ID = '98bbbd24-d2eb-0ca5-9436-9aefed936704';
    const PROFILE_OBJECT_ID = 'dd5e8f66-4bf1-476a-7db2-6a8e7e53be23';
    const PROFILE_USER_ID = '9a54b946-04ca-6c95-e196-6ada380504e3';

    /**
     * the Application module, part of the core package
     */
    const APPLICATION_MODULE_ID = 'f4d39a33-c242-4a24-8a1f-251d55a213ca';

    /**
     * the administrator the installer creates
     */
    const ADMIN_USER_ID = '1';

    const NAME = 'SpiceCRM All';

    /**
     * creates the initial profile when the system has no acl profile at all, i.e. on a fresh installation; any existing profile,
     * deleted ones included, means the acl setup is maintained by someone and nothing is touched
     * @return bool true when the profile was created
     * @throws \Exception
     */
    public static function createIfNoneExists(): bool
    {
        $db = DBManagerFactory::getInstance();

        foreach (['spiceaclobjects', 'spiceaclprofiles', 'spiceaclprofiles_spiceaclobjects', 'spiceaclprofiles_users', 'sysmodules', 'users'] as $table) {
            if (!$db->tableExists($table)) return false;
        }

        if ($db->fetchOne("SELECT id FROM spiceaclprofiles")) return false;

        # the object points to the Application module and the profile to the administrator, both have to be there
        if (!$db->fetchOne("SELECT id FROM sysmodules WHERE id = '" . self::APPLICATION_MODULE_ID . "'")) return false;
        if (!$db->fetchOne("SELECT id FROM users WHERE id = '" . self::ADMIN_USER_ID . "' AND deleted = 0")) return false;

        self::createObject();
        self::createProfile();

        $now = TimeDate::getInstance()->nowDb();

        if (!$db->fetchOne("SELECT id FROM spiceaclprofiles_spiceaclobjects WHERE spiceaclprofile_id = '" . self::PROFILE_ID . "' AND spiceaclobject_id = '" . self::OBJECT_ID . "' AND deleted = 0")) {
            $db->insertQuery('spiceaclprofiles_spiceaclobjects', [
                'id' => self::PROFILE_OBJECT_ID,
                'spiceaclprofile_id' => self::PROFILE_ID,
                'spiceaclobject_id' => self::OBJECT_ID,
                'date_modified' => $now,
                'deleted' => 0
            ]);
        }

        if (!$db->fetchOne("SELECT id FROM spiceaclprofiles_users WHERE spiceaclprofile_id = '" . self::PROFILE_ID . "' AND user_id = '" . self::ADMIN_USER_ID . "' AND deleted = 0")) {
            $db->insertQuery('spiceaclprofiles_users', [
                'id' => self::PROFILE_USER_ID,
                'spiceaclprofile_id' => self::PROFILE_ID,
                'user_id' => self::ADMIN_USER_ID,
                'date_modified' => $now,
                'deleted' => 0
            ]);
        }

        return true;
    }

    /**
     * the object "SpiceCRM All": all records of the Application module, released, no owner, creator, reportee or orgunit restriction
     * @return void
     * @throws \Exception
     */
    private static function createObject(): void
    {
        if (DBManagerFactory::getInstance()->fetchOne("SELECT id FROM spiceaclobjects WHERE id = '" . self::OBJECT_ID . "'")) return;

        $object = BeanFactory::getBean('SpiceACLObjects');
        $object->id = self::OBJECT_ID;
        $object->new_with_id = true;
        $object->name = self::NAME;
        $object->sysmodule_id = self::APPLICATION_MODULE_ID;
        $object->spiceaclobjecttype = '0';
        $object->status = 'r';
        $object->spiceaclowner = 0;
        $object->spiceaclcreator = 0;
        $object->spiceaclreportees = 0;
        $object->spiceaclorgunit = 0;
        $object->allorgobjects = 1;
        # the save writes these lists into their own tables, the object has none of them
        $object->fieldvalues = '[]';
        $object->fieldcontrols = '[]';
        $object->objectactions = '[]';
        $object->objectlinkedaccesstypes = '[]';
        $object->objectreferences = '[]';
        $object->territoryelementvalues = '[]';
        $object->save();
    }

    /**
     * the profile "SpiceCRM All", released, not global: it is assigned to the administrator only
     * @return void
     * @throws \Exception
     */
    private static function createProfile(): void
    {
        if (DBManagerFactory::getInstance()->fetchOne("SELECT id FROM spiceaclprofiles WHERE id = '" . self::PROFILE_ID . "'")) return;

        $profile = BeanFactory::getBean('SpiceACLProfiles');
        $profile->id = self::PROFILE_ID;
        $profile->new_with_id = true;
        $profile->name = self::NAME;
        $profile->status = 'r';
        $profile->spiceaclprofilescope = 'a';
        $profile->is_global = 0;
        $profile->for_portal_users = 0;
        $profile->save();
    }
}

<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceBeans\traits;

/**
 * for beans maintained in the administration only: the record has no detail view, so no user may navigate to it
 * from a link, while list, edit and delete stay as the ACL grants them
 */
trait NoRecordNavigationTrait
{
    /**
     * the actions no user is granted on the module or its records, whatever the roles say
     * @return string[]
     */
    public static function getRestrictedACLActions(): array
    {
        # the administration edits the record in a modal from its own list, edit stays as granted
        return ['detail', 'view'];
    }

    /**
     * the record actions of the current user without the restricted ones, the frontend only opens a record view for a record granting detail or view
     * @return array<string, bool>
     */
    public function getACLActions(): array
    {
        $actions = parent::getACLActions();

        foreach (static::getRestrictedACLActions() as $action) {
            $actions[$action] = false;
        }

        return $actions;
    }
}

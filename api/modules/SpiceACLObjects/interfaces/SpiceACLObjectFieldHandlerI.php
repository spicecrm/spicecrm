<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACLObjects\interfaces;

/**
 * a system handler an acl object field value can use with the operator SYSHANDLER: it decides which values of the field the current user may access
 */
interface SpiceACLObjectFieldHandlerI
{
    /**
     * returns the database condition that limits the field to the values the current user may access
     * @param string $tableName
     * @param string $fieldName
     * @return string
     */
    public function getDBCondition(string $tableName, string $fieldName): string;

    /**
     * returns the full text search condition that limits the field to the values the current user may access
     * @param string $fieldName
     * @return object|null
     */
    public function getFTSCondition(string $fieldName): ?object;

    /**
     * true if the current user may access a record with this value in the field
     * @param mixed $fieldValue
     * @return bool
     */
    public function checkFieldAccess(mixed $fieldValue): bool;
}

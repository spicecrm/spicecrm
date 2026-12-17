<?php
namespace SpiceCRM\modules\ProspectLists\importtasks;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
class ImportTargetsFromEmailAddress {
    /**
     * will check if a target can be found by email address (Contact, Consumer...)
     * If found the target will be added to the the targetlist
     * @param array $data
     * @param array $fileHeader
     * @param object $objectImport
     * @param $list
     * @return void
     */
    public function relateTargetFromEmailAddress(array $data, array $fileHeader, object $objectImport, &$list) {

        // load the target list
        $targetList = BeanFactory::getBean($objectImport->parentModule, $objectImport->parentId);
        if($targetList) {
            /**@target \SpiceCRM\includes\SugarObjects\templates\person\Person * */
            $targetSearch = BeanFactory::getBean($objectImport->targetModule);
            $target = $targetSearch->retrieve_by_email_address($data[0]);
            if ($target && $target->id) {
                $linkName = strtolower($objectImport->targetModule);
                if ($targetList->load_relationship($linkName)) {
                    $targetList->$linkName->add($target);
                    $result = ['status' => 'success', 'msg' => 'email address found & target linked', 'data' => $target];
                } else {
                    $result = ['status' => 'error', 'msg' => 'Target with email address '.$data[0].' not linked to the prospect list'];
                }
            } else {
                $result = ['status' => 'error', 'msg' => 'Target with email address '.$data[0].' not found'];
            }
        }
        else{
            $result = ['status' => 'error', 'msg' => 'Target List with id {$objectImport->parentId} not found'];
        }

        $list[] = $result;
        return $result;
    }

}
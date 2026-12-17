<?php

namespace SpiceCRM\modules\OrgUnits;

use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\TimeDate;

class OrgUnit extends \SpiceCRM\includes\SpiceBeans\SpiceBean
{
    /**
     * saves the unit; a new unit without a sequence is placed after its siblings when they are already arranged, and a unit moved to another org chart takes its sub units and linked org charts along
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the saved unit
     * @throws \Exception when the save of the unit or of a related record fails
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if ($this->isNew() && ($this->sequence === null || $this->sequence === '') && !empty($this->parent_id)) {
            $this->sequence = $this->nextSiblingSequence($this->parent_id);
        }
        $response = parent::save($check_notify, $fts_index_bean);

        if($this->orgchart_id != $this->fetched_row['orgchart_id']){
            // update all linked OrgUnits
            $linkedUnits = $this->get_linked_beans('members', 'OrgUnit', [], 0, -99, 0, "orgchart_id != '{$this->orgchart_id}'");
            foreach ($linkedUnits as $linkedUnit){
                $linkedUnit->orgchart_id = $this->orgchart_id;
                $linkedUnit->save();
            }

            // update all linked orgCharts
            $linkedCharts = $this->get_linked_beans('orgcharts', 'OrgChart');
            foreach ($linkedCharts as $linkedChart){
                $linkedChart->orgchart_id = $this->orgchart_id;
                $linkedChart->save();
            }
        }

        return $response;
    }
    /**
     * @param $bean SpiceBean
     * @param $data
     */
    //the function below will add or remove entries from useres_documentrevisions according to changes made in documents or orgunits
    public static function   orgUnitEntryToRevisionList ($bean, $data){

        $current_date = $bean->db->now();
        $guidSQL = $bean->db->getGuidSQL();
        //this triggers when you add a User to an OrgUnit
        if ($data['related_module'] == 'Users') {
            $linkedDocuments = $bean->get_linked_beans('documents', 'Documents');
            foreach ($linkedDocuments as $linkedDocument) {
                $documentRevisions = $linkedDocument->get_linked_beans('documentrevisions','DocumentRevisions');
                foreach ($documentRevisions as $documentRevision) {
                    if ($documentRevision->documentrevisionstatus == "r"){

                        $insert_query = "INSERT INTO users_documentrevisions (id,date_entered, date_modified, deleted, user_id, document_revision_id,acceptance_status)";
                        $insert_query .= " VALUES ($guidSQL, $current_date, $current_date, '0', '{$data['related_id']}', '{$documentRevision->id}', '0')";

                        $bean->db->query($insert_query);
                    }
                }
            }
            if ($bean->parent_id) {
                $parentRelation = BeanFactory::getBean('OrgUnits');
                $parentRelation->recurringParent($bean, $guidSQL, $current_date, $data);
            }

        }
        //this triggers when you add an OrgUnit to a Document, also adds all Users that are assigned to children of the original OrgUnit
        if ($data['related_module'] == 'OrgUnits' && $data['module'] == 'Documents') {
            $documentBean = BeanFactory::getBean('Documents', $data['id']);
            $documentRevisions = $documentBean->get_linked_beans('documentrevisions','DocumentRevisions');
            $orgUnitBean = BeanFactory::getBean('OrgUnits', $data['related_id']);
            foreach ($documentRevisions as $documentRevision) {
                if ($documentRevision->documentrevisionstatus == "r") {
                    $userEntries = BeanFactory::getBean('OrgUnits');
                    $userEntries->recurringMember($orgUnitBean, $documentRevision, $guidSQL, $current_date, null);
                        }
            }

        }
    }

    public function removeDeletedOrgUnitEntry ($bean, $data) {
        //a reminder, the associated hook triggers also when you move a user from one orgunit to another as a user is only supposed to be assigned to one
        //this triggers when you remove a User from an OrgUnit
        if ($data['related_module'] == 'Users') {
            $userBean = BeanFactory::getBean('Users', $data['related_id']);
            $linkedDocuments = $bean->get_linked_beans('documents', 'Documents');
            foreach ($linkedDocuments as $linkedDocument) {
                $documentRevisions = $linkedDocument->get_linked_beans('documentrevisions','DocumentRevisions');
                foreach ($documentRevisions as $documentRevision) {
                $delete_query="delete from users_documentrevisions where user_id='$userBean->id' and acceptance_status=0 and document_revision_id='$documentRevision->id'";

                $bean->db->query($delete_query);
                }
            }
            if ($bean->parent_id) {
                $parentRelation = BeanFactory::getBean('OrgUnits');
                $parentRelation->recurringParentDeletion($bean, $data);
            }
        }
        //this triggers when you remove an OrgUnit from a Document
        if ($data['related_module'] == 'OrgUnits' && $data['module'] == 'Documents') {
            $documentBean = BeanFactory::getBean('Documents', $data['id']);
            $documentRevisions = $documentBean->get_linked_beans('documentrevisions', 'DocumentRevisions');
            $orgUnitBean = BeanFactory::getBean('OrgUnits', $data['related_id']);
            foreach ($documentRevisions as $documentRevision) {
                $userEntries = BeanFactory::getBean('OrgUnits');
                $userEntries->recurringMemberDeletion($orgUnitBean, $documentRevision, null);
            }
        }
    }

    //this checks for Members of Orgunits that are children of the original Orgunit and creates users_documentrevisions for them
    public function recurringMember ($orgUnitBean, $documentRevision, $guidSQL, $current_date, $orgUnitChildren){
        global $holdRelatedUserIds;
        if ($orgUnitChildren == null){
            $memberOrgUnits = $orgUnitBean->get_full_list('', "parent_id='{$orgUnitBean->id}'");
            $relatedUsers = $orgUnitBean->get_linked_beans('users', 'Users');
            foreach ($relatedUsers as $relatedUser) {
                $holdRelatedUserIds[] = $relatedUser->id;
            }
            if ($memberOrgUnits !== 0){
                $this->recurringMember($orgUnitBean, $documentRevision, $guidSQL, $current_date, $memberOrgUnits);
            }
            array_unique($holdRelatedUserIds);
            foreach ($holdRelatedUserIds as $holdRelatedUserId){
                $insert_query = "INSERT INTO users_documentrevisions (id,date_entered, date_modified, deleted, user_id, document_revision_id,acceptance_status)";
                $insert_query .= " VALUES ($guidSQL, $current_date, $current_date, '0', '$holdRelatedUserId', '$documentRevision->id', '0')";

                $orgUnitBean->db->query($insert_query);
            }
        }else{
            foreach ($orgUnitChildren as $orgUnitChild) {
                $orgUnitBean = BeanFactory::getBean('OrgUnits', $orgUnitChild->id);
                $memberOrgUnits = $orgUnitBean->get_full_list('', "parent_id='{$orgUnitBean->id}'");
                $relatedUsers = $orgUnitBean->get_linked_beans('users', 'Users');
                foreach ($relatedUsers as $relatedUser) {
                    $holdRelatedUserIds[] = $relatedUser->id;
                }
                if ($memberOrgUnits !== null) {
                    $this->recurringMember($orgUnitBean, $documentRevision, $guidSQL, $current_date, $memberOrgUnits);
                }
            }
        }
    }

    //as we can't know how many layers of orgunits a customer uses recurrsion ensures that we still delete everything properly
    public function recurringMemberDeletion ($orgUnitBean, $documentRevision, $orgUnitChildren){
        global $holdRelatedUserIds;
        if ($orgUnitChildren == null){
            $memberOrgUnits = $orgUnitBean->get_full_list('', "parent_id='{$orgUnitBean->id}'");
            $relatedUsers = $orgUnitBean->get_linked_beans('users', 'Users');
            foreach ($relatedUsers as $relatedUser) {
                $holdRelatedUserIds[] = $relatedUser->id;
            }
            if (!empty($memberOrgUnits)){
                $this->recurringMemberDeletion($orgUnitBean, $documentRevision, $memberOrgUnits);
            }
            foreach ($holdRelatedUserIds as $holdRelatedUserId){
                $delete_query = "delete from users_documentrevisions where user_id='$holdRelatedUserId' and acceptance_status=0 and document_revision_id='$documentRevision->id'";

                $orgUnitBean->db->query($delete_query);
            }
        }else{
            foreach ($orgUnitChildren as $orgUnitChild) {
                $orgUnitBean = BeanFactory::getBean('OrgUnits', $orgUnitChild->id);
                $memberOrgUnits = $orgUnitBean->get_full_list('', "parent_id='{$orgUnitBean->id}'");
                $relatedUsers = $orgUnitBean->get_linked_beans('users', 'Users');
                foreach ($relatedUsers as $relatedUser) {
                    $holdRelatedUserIds[] = $relatedUser->id;
                }
                if ($memberOrgUnits !== null) {
                    $this->recurringMemberDeletion($orgUnitBean, $documentRevision, $memberOrgUnits);
                }
            }
        }
    }

    public function recurringParent ($bean, $guidSQL, $current_date, $data){
        $parentBean = BeanFactory::getBean('OrgUnits', $bean->parent_id);
        $parentDocuments = $parentBean->get_linked_beans('documents', 'Documents');
        foreach ($parentDocuments as $parentDocument) {
            $documentRevisions = $parentDocument->get_linked_beans('documentrevisions','DocumentRevisions');
            foreach ($documentRevisions as $documentRevision) {
                if ($documentRevision->documentrevisionstatus == "r"){

                    $insert_query = "INSERT INTO users_documentrevisions (id,date_entered, date_modified, deleted, user_id, document_revision_id,acceptance_status)";
                    $insert_query .= " SELECT $guidSQL, $current_date, $current_date, '0', '{$data['related_id']}', '$documentRevision->id', '0'";

                    $bean->db->query($insert_query);
                }
            }
        }
        if (empty($parentBean->parent_id)) {
            $this->recurringParent($parentBean, $guidSQL, $current_date, $data);
        }
    }

    //when a user is removed from an Orgunit, this checks all possible parent orgunits for relating documents and deletes all entries in users_documentrevisions related to those
    public function recurringParentDeletion ($bean, $data){
        $parentBean = BeanFactory::getBean('OrgUnits', $bean->parent_id);
        if (!empty($parentBean) === true){
        $parentDocuments = $parentBean->get_linked_beans('documents', 'Documents');
        foreach ($parentDocuments as $parentDocument) {
            $documentRevisions = $parentDocument->get_linked_beans('documentrevisions','DocumentRevisions');
            foreach ($documentRevisions as $documentRevision) {

                    $delete_query="delete from users_documentrevisions where user_id='$data[related_id]' and acceptance_status=0 and document_revision_id='$documentRevision->id'";

                    $bean->db->query($delete_query);
            }
        }}
        if (empty($parentBean->parent_id)) {
            $this->recurringParentDeletion($parentBean, $data);
        }
    }

    public function getAllEmployees($mapped = true){
        $employees = [];
        $nowDB = TimeDate::getInstance()->nowDbDate();
        // get the ids of all employees
        $employeeArray = $this->db->fetchAll("SELECT hcmjobposition_employees.employee_id employee_id, hcmjobpositions.id hcmjobposition_id, date_start, date_end FROM hcmjobposition_employees, hcmjobpositions WHERE hcmjobpositions.id = hcmjobposition_employees.hcmjobposition_id AND orgunit_id = '{$this->id}' AND hcmjobpositions.deleted = 0 and hcmjobposition_employees.deleted = 0 AND (date_start IS NULL OR date_start < '{$nowDB}') AND (date_end IS NULL OR date_end > '{$nowDB}')");
        foreach ($employeeArray as $employeeArrayItem){
            // get the employee
            $employee = BeanFactory::getBean('Employees', $employeeArrayItem['employee_id']);

            // get the jon position
            $jobPosition = BeanFactory::getBean('HCMJobPositions', $employeeArrayItem['hcmjobposition_id']);

            # an employee or position that is deleted or not visible to the current user loads as false
            if (!$employee || !$jobPosition) continue;

            $employee->hcmjobposition_id = $jobPosition->id;
            $employee->hcmjobposition_name = $jobPosition->name;
            $employee->hcmjobposition_date_start = $employeeArrayItem['date_start'];
            $employee->hcmjobposition_date_end = $employeeArrayItem['date_end'];

            // map the employee for the response
            $employees[] = $mapped ? (new SpiceBeanHandler())->mapBean($employee) : $employee;
        }
        return $employees;
    }


    /**
     * the headcount, the FTE and the heads of the unit from the employees holding its positions today; the heads are the holders of every position marked as head, mapped as full employee records with their assignment fields, an assignment without start or end is open on that side, one without FTE counts as one
     * @return array{hc: int, fte: float, heads: array<array<string, mixed>>, hasHeadPosition: bool}
     * @throws \Exception when the positions or their employees cannot be loaded
     */
    public function getFigures(): array
    {
        $figures = ['hc' => 0, 'fte' => 0.0, 'heads' => [], 'hasHeadPosition' => false];
        $beanHandler = new SpiceBeanHandler();
        $members = [];
        foreach ($this->getCurrentStaffing() as ['position' => $position, 'holders' => $holders]) {
            if (!empty($position->is_head)) $figures['hasHeadPosition'] = true;
            foreach ($holders as $employee) {
                $members[$employee->id] = true;
                $figures['fte'] += $this->assignmentFte($employee->jobposition_fte);
                if (!empty($position->is_head)) $figures['heads'][] = $beanHandler->mapBean($employee);
            }
        }

        $figures['hc'] = count($members);
        $figures['fte'] = round($figures['fte'], 2);
        return $figures;
    }

    /**
     * the employees holding a position of the unit today as full employee records, one per assignment, each with the position it holds (hcmjobposition_id, hcmjobposition_name, is_head); heads first, then in the order of the positions and by name
     * @return array<array<string, mixed>>
     * @throws \Exception when the positions or their employees cannot be loaded
     */
    public function getMembers(): array
    {
        $beanHandler = new SpiceBeanHandler();
        $members = [];
        foreach ($this->getCurrentStaffing() as ['position' => $position, 'holders' => $holders]) {
            foreach ($holders as $employee) {
                $members[] = array_merge($beanHandler->mapBean($employee), [
                    'hcmjobposition_id' => $position->id,
                    'hcmjobposition_name' => $position->name,
                    'is_head' => !empty($position->is_head),
                    'position_sequence' => $position->sequence === null || $position->sequence === '' ? PHP_INT_MAX : (int) $position->sequence
                ]);
            }
        }

        usort($members, fn(array $a, array $b): int => [$b['is_head'], $a['position_sequence'], $a['hcmjobposition_name'], $a['summary_text']] <=> [$a['is_head'], $b['position_sequence'], $b['hcmjobposition_name'], $b['summary_text']]);
        return array_map(function (array $member): array {
            unset($member['position_sequence']);
            return $member;
        }, $members);
    }

    /**
     * the positions of the unit, each with the employees holding it today; empty without the HCM positions module
     * @return array<array{position: SpiceBean, holders: SpiceBean[]}>
     * @throws \Exception when the positions or their employees cannot be loaded
     */
    private function getCurrentStaffing(): array
    {
        if (!SpiceModules::getInstance()->moduleExists('HCMJobPositions')) return [];

        $today = TimeDate::getInstance()->nowDbDate();
        $staffing = [];
        foreach ($this->get_linked_beans('hcmjobpositions', 'HCMJobPosition', [], 0, -99) as $position) {
            $staffing[] = [
                'position' => $position,
                'holders' => array_values(array_filter(
                    $position->get_linked_beans('employees', 'Employee', [], 0, -99),
                    fn(SpiceBean $employee): bool => $this->isCurrentAssignment($employee, $today)
                ))
            ];
        }
        return $staffing;
    }

    /**
     * the sequence after the last sibling under the parent unit, null while the siblings are not arranged and sort by name
     * @param string $parentId
     * @return int|null
     * @throws \Exception when the sibling units cannot be loaded
     */
    private function nextSiblingSequence(string $parentId): ?int
    {
        $parent = BeanFactory::getBean('OrgUnits', $parentId);
        if (!$parent) return null;

        $sequences = [];
        foreach ($parent->get_linked_beans('members', 'OrgUnit', [], 0, -99) as $sibling) {
            if ($sibling->sequence !== null && $sibling->sequence !== '') $sequences[] = (int) $sibling->sequence;
        }
        return empty($sequences) ? null : max($sequences) + 1;
    }

    /**
     * whether the position assignment of the employee covers the day
     * @param SpiceBean $employee an employee loaded through a position, carrying the assignment dates
     * @param string $day
     * @return bool
     */
    private function isCurrentAssignment(SpiceBean $employee, string $day): bool
    {
        $start = !empty($employee->jobposition_date_start) ? substr($employee->jobposition_date_start, 0, 10) : null;
        $end = !empty($employee->jobposition_date_end) ? substr($employee->jobposition_date_end, 0, 10) : null;
        return ($start === null || $start <= $day) && ($end === null || $end >= $day);
    }

    /**
     * the FTE of a position assignment, one when it is empty
     * @param mixed $fte
     * @return float
     */
    private function assignmentFte(mixed $fte): float
    {
        return $fte === null || $fte === '' || !is_numeric($fte) ? 1.0 : (float) $fte;
    }
}

<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the documents of a self-study unit for a participant: read and confirmed in sequence, the confirmation kept in Document Management on the released revision
 */
class LMSSelfStudyHandler
{
    /**
     * the link of a participant to the document revisions it confirms in Document Management
     */
    private const REVISIONS_LINK = 'document_revisions';

    /**
     * the documents of the unit of a progress in sequence, with their released revision, the confirmation of the participant and whether they can be worked on
     * @param string $progressId
     * @return array<int, array{id: string, documentId: string, name: string, revisionId: ?string, revision: ?string, completionMode: string, confirmedAt: ?string, isUnlocked: bool}>
     * @throws NotFoundException when the unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user may not see the unit progress
     */
    public static function getDocuments(string $progressId): array
    {
        $progress = LMSEnrollmentAccess::getProgress($progressId);
        if (!SpiceACL::getInstance()->checkAccess($progress, 'view')) {
            throw new ForbiddenException('no access to the unit progress');
        }

        return self::buildDocuments($progress, self::getParticipant(LMSEnrollmentAccess::getEnrollment($progress->lmsenrollment_id)));
    }

    /**
     * updates the unit of a progress from the confirmations of its participant in Document Management: in progress after the first confirmed document, completed once every document is confirmed
     * @param string $progressId
     * @return array<int, array{id: string, documentId: string, name: string, revisionId: ?string, revision: ?string, completionMode: string, confirmedAt: ?string, isUnlocked: bool}>
     * @throws NotFoundException when the unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user is not the participant, or the participant cannot confirm documents
     * @throws BadRequestException when the unit is locked
     * @throws Exception when the unit progress cannot be saved
     */
    public static function evaluateDocuments(string $progressId): array
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        $participant = self::getParticipant(LMSEnrollmentAccess::getEnrollment($progress->lmsenrollment_id));
        if (!$participant) {
            throw new ForbiddenException('the participant cannot confirm documents');
        }
        if ($progress->status === 'locked') {
            throw new BadRequestException('the unit is locked');
        }

        $documents = self::buildDocuments($progress, $participant);
        self::updateProgress($progress, $documents);

        return $documents;
    }

    /**
     * the documents of the unit of a progress for the participant of its enrollment, without an access check
     * @param SpiceBean $progress
     * @param SpiceBean $enrollment
     * @return array<int, array{id: string, documentId: string, name: string, revisionId: ?string, revision: ?string, completionMode: string, confirmedAt: ?string, isUnlocked: bool}>
     */
    public static function getParticipantDocuments(SpiceBean $progress, SpiceBean $enrollment): array
    {
        return self::buildDocuments($progress, self::getParticipant($enrollment));
    }

    /**
     * the documents of the unit of a progress with the released revision and the confirmation of the participant; a document is unlocked once those before it are confirmed, unless the unit does not enforce the sequence
     * @param SpiceBean $progress
     * @param SpiceBean|null $participant null when the participant cannot confirm documents
     * @return array<int, array{id: string, documentId: string, name: string, revisionId: ?string, revision: ?string, completionMode: string, confirmedAt: ?string, isUnlocked: bool}>
     */
    private static function buildDocuments(SpiceBean $progress, ?SpiceBean $participant): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT u.id, u.document_id, u.completion_mode, d.name FROM lmscourseunitdocuments u INNER JOIN documents d ON d.id = u.document_id AND d.deleted = 0
            WHERE u.lmscourseunit_id = '{$db->quote($progress->lmscourseunit_id)}' AND u.completion_mode <> '" . LMSUnitMaterialsHandler::MATERIAL . "' AND u.deleted = 0 ORDER BY u.documentsequence, d.name");
        $unit = BeanFactory::getBean('LMSCourseUnits', $progress->lmscourseunit_id);
        $isSequenceEnforced = !$unit || !empty($unit->enforcedocumentsequence);
        $documents = [];
        $previousConfirmed = true;
        while ($row = $db->fetchByAssoc($result)) {
            $revision = self::getReleasedRevision($row['document_id']);
            $confirmedAt = $revision && $participant ? self::getConfirmation($revision['id'], $participant) : null;
            $documents[] = [
                'id' => $row['id'], 'documentId' => $row['document_id'], 'name' => $row['name'], 'revisionId' => $revision['id'] ?? null,
                'revision' => $revision['revision'] ?? null, 'completionMode' => $row['completion_mode'], 'confirmedAt' => $confirmedAt, 'isUnlocked' => $previousConfirmed || !$isSequenceEnforced,
            ];
            $previousConfirmed = $previousConfirmed && !empty($confirmedAt);
        }

        return $documents;
    }

    /**
     * the latest released revision of a document
     * @param string $documentId
     * @return array{id: string, revision: string}|null
     */
    private static function getReleasedRevision(string $documentId): ?array
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->limitQuery("SELECT id, revision FROM document_revisions WHERE document_id = '{$db->quote($documentId)}' AND documentrevisionstatus = 'r' AND deleted = 0 ORDER BY date_entered DESC", 0, 1));
        return $row ?: null;
    }

    /**
     * the time the participant confirmed a revision, null when not yet
     * @param string $revisionId
     * @param SpiceBean $participant
     * @return string|null
     */
    private static function getConfirmation(string $revisionId, SpiceBean $participant): ?string
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT acceptance_date FROM employees_documentrevisions WHERE documentrevision_id = '{$db->quote($revisionId)}' AND employee_id = '{$db->quote($participant->id)}'
            AND deleted = 0 AND documentrevison_accepted = 1"));
        return $row ? (string)$row['acceptance_date'] : null;
    }

    /**
     * sets the unit in progress after the first confirmation and completed once every document is confirmed
     * @param SpiceBean $progress
     * @param array<int, array{confirmedAt: ?string}> $documents
     * @return void
     * @throws Exception when the unit progress cannot be saved
     */
    private static function updateProgress(SpiceBean $progress, array $documents): void
    {
        $confirmed = count(array_filter($documents, fn(array $document): bool => !empty($document['confirmedAt'])));
        $status = $confirmed === count($documents) ? 'completed' : ($confirmed > 0 ? 'in_progress' : $progress->status);
        if ($status === $progress->status) return;

        $timeDate = TimeDate::getInstance();
        $progress->status = $status;
        if (empty($progress->date_started)) $progress->date_started = $timeDate->nowDb();
        if ($status === 'completed') $progress->date_completed = $timeDate->nowDbDate();
        $progress->save();
    }

    /**
     * the participant of an enrollment, as long as it can confirm documents in Document Management, else null
     * @param SpiceBean $enrollment
     * @return SpiceBean|null
     */
    private static function getParticipant(SpiceBean $enrollment): ?SpiceBean
    {
        $participant = !empty($enrollment->parent_id) ? BeanFactory::getBean($enrollment->parent_type, $enrollment->parent_id, ['encode' => false]) : false;
        return $participant && $participant->load_relationship(self::REVISIONS_LINK) ? $participant : null;
    }
}

<?php

namespace SpiceCRM\includes\SpiceAttachments;

use Exception;
use SpiceCRM\extensions\modules\Mailboxes\Handlers\GSuiteAttachment;
use SpiceCRM\extensions\modules\Mailboxes\Handlers\OutlookAttachment;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSAttachmentsHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\UploadFile;
use SpiceCRM\includes\utils\SpiceFileUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;

class SpiceAttachments
{
    /**
     * get attachments for a bean
     * @param string $beanName
     * @param string $beanId
     * @param int $lastN
     * @param bool $json_encode
     * @param string|null $categoryId
     * @return array|false|string
     * @throws Exception when the query fails
     */
    public static function getAttachmentsForBean($beanName, $beanId, $lastN = 25, $json_encode = true, $categoryId = null)
    {
        $db = DBManagerFactory::getInstance();

        $attachments = [];
        $categoryWhere = $categoryId ? ' AND ' . self::buildContainsCondition('qn.category_ids', $categoryId) : '';

        $attachmentsRes = $db->limitQuery("SELECT qn.*,u.user_name FROM spiceattachments qn
            LEFT JOIN users u ON u.id=qn.user_id WHERE qn.bean_id = {$db->quoted($beanId)} AND qn.bean_type = {$db->quoted($beanName)}
            AND qn.deleted = 0 $categoryWhere ORDER BY COALESCE(qn.date_entered, qn.trdate) DESC", 0, $lastN);

        while ($thisAttachment = $db->fetchByAssoc($attachmentsRes)) {
            $attachments[] = [
                'id' => $thisAttachment['id'],
                'user_id' => $thisAttachment['user_id'],
                'user_name' => $thisAttachment['user_name'],
                'date' => self::getAttachmentDate($thisAttachment),
                'date_indexed' => $thisAttachment['date_indexed'],
                'text' => nl2br($thisAttachment['text']),
                'filename' => $thisAttachment['filename'],
                'filesize' => $thisAttachment['filesize'],
                'filemd5' => $thisAttachment['filemd5'],
                'file_mime_type' => $thisAttachment['file_mime_type'],
                'thumbnail' => $thisAttachment['thumbnail'],
                'display_name' => $thisAttachment['display_name'],
                'category_ids' => $thisAttachment['category_ids'],
                'external_id' => $thisAttachment['external_id'],
                'folder_id' => $thisAttachment['folder_id'],
                'fileextension' => pathinfo($thisAttachment['filename'])['extension']
            ];
        }

        if ($json_encode)
            return json_encode($attachments);
        else
            return $attachments;
    }

    /**
     * a LIKE condition matching the column when it contains the value literally, with the LIKE wildcards in the value escaped
     * @param string $column
     * @param string $value
     * @return string
     */
    private static function buildContainsCondition(string $column, string $value): string
    {
        $escapedValue = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
        return "$column LIKE " . DBManagerFactory::getInstance()->quoted("%$escapedValue%") . " ESCAPE '!'";
    }

    /**
     * returns the date an attachment record was created, taken from date_entered and falling back to the
     * deprecated trdate of records written before the switch to date_entered
     * @param array{date_entered: string, trdate: string} $attachment
     */
    private static function getAttachmentDate(array $attachment): string
    {
        return !empty($attachment['date_entered']) ? $attachment['date_entered'] : ($attachment['trdate'] ?? '');
    }

    /**
     * true if the dictionary of the attachments table holds the given field, which the bean api needs it to for a
     * write to reach the column
     * @param string $field
     */
    private static function hasField(string $field): bool
    {
        $tableDefs = SpiceDictionary::getInstance()->getDefsByTableName('spiceattachments');

        return !empty($tableDefs['fields'][$field]);
    }

    /**
     * returns the field the creation date of a record is written to, the deprecated trdate while the dictionary of
     * the attachments table does not hold date_entered yet
     */
    private static function getDateField(): string
    {
        return self::hasField('date_entered') ? 'date_entered' : 'trdate';
    }

    /**
     * stamps an attachment record as indexed, skipped when the dictionary of the table does not hold the field, as
     * an update of nothing writes a broken statement
     * @param string $attachmentId
     */
    private static function setDateIndexed(string $attachmentId): void
    {
        if (!self::hasField('date_indexed')) {
            LoggerManager::getLogger()->warn(__CLASS__ . '::' . __FUNCTION__ . '() spiceattachments has no date_indexed field, the indexed date is not kept');
            return;
        }

        DBManagerFactory::getInstance()->updateQuery('spiceattachments', ['id' => $attachmentId], ['date_indexed' => TimeDate::getInstance()->nowDb()]);
    }

    /**
     * clones the attachments form one bean to another one
     *
     * @param $beanName
     * @param $beanId
     * @param $fromBeanName
     * @param $fromBeanId
     * @param bool $save
     * @param null $categoryId
     * @param array $selectedFiles
     * @param array $excludedFileIDs
     * @return array
     * @throws Exception when an insert fails
     */
    static function cloneAttachmentsForBean($beanName, $beanId, $fromBeanName, $fromBeanId, bool $save = true, $categoryId = null, $selectedFiles = [], $excludedFileIDs = []): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        if (!is_array($selectedFiles)) $selectedFiles = [];
        if (count($selectedFiles) > 0) {
            // get selected attachments
            $attachments = $selectedFiles;
        } else {
            $attachments = self::getAttachmentsForBean($fromBeanName, $fromBeanId, 100, false, $categoryId);
        }

        $clonedAttachments = [];

        foreach ($attachments as $attachment) {

            // do not clone excluded filenames
            if(!is_array($excludedFileIDs)) $excludedFileIDs = [];
            if ($attachment['external_id'] && array_search($attachment['external_id'], $excludedFileIDs) !== false) continue;

            $attachment['id'] = SpiceUtils::createGuid();
            $attachment['bean_type'] = $beanName;
            $attachment['bean_id'] = $beanId;
            $attachment['user_id'] = $current_user->id;
            $clonedAttachments[] = $attachment;

            if (!$save) continue;

            $db->insertQuery('spiceattachments', [
                'id' => $attachment['id'],
                'bean_type' => $attachment['bean_type'],
                'bean_id' => $attachment['bean_id'],
                'user_id' => $attachment['user_id'],
                self::getDateField() => TimeDate::getInstance()->nowDb(),
                'filename' => $attachment['filename'],
                'filesize' => $attachment['filesize'],
                'filemd5' => $attachment['filemd5'],
                'text' => $_POST['text'] ?? null,
                'thumbnail' => $attachment['thumbnail'],
                'deleted' => 0,
                'file_mime_type' => $attachment['file_mime_type'],
                'category_ids' => $attachment['category_ids'],
                'external_id' => $attachment['external_id'],
                'display_name' => $attachment['display_name'],
            ]);
        }
        return $clonedAttachments;
    }

    /**
     * Returns the number of attachments linked to a bean.
     *
     * @param string $beanName
     * @param string $beanId
     * @param string|null $categoryId
     * @param bool $filesOnly
     * @return int
     * @throws Exception when the query fails
     */
    public static function getAttachmentsCount(string $beanName, string $beanId, $categoryId = null, $filesOnly = true): int
    {
        $categoryWhere = $categoryId ? ' AND ' . self::buildContainsCondition('category_ids', $categoryId) : '';
        $filesOnlyWhere = $filesOnly ? " AND file_mime_type <> 'folder' " : '';
        $db = DBManagerFactory::getInstance();
        $res = $db->fetchByAssoc($db->query("SELECT count(id) attachmentcount FROM spiceattachments WHERE bean_id = {$db->quoted($beanId)} $categoryWhere AND bean_type = {$db->quoted($beanName)} AND deleted = 0 $filesOnlyWhere"));
        return (int)$res['attachmentcount'];
    }

    /**
     * Returns the number of attachments linked to a bean.
     *
     * @param string $beanName
     * @param string $beanId
     * @param null $categoryId
     * @throws Exception
     */
    public static function getAttachmentsCountPerBean(string $beanName, array $beanIds, $returnFiles = false)
    {
        $attachments = [];
        foreach ($beanIds as $beanId) {
            $attachments[$beanId] = self::getAttachmentsForBean($beanName, $beanId, 25, false);
        }
        $res = $attachments;
        return $res;
    }

    /**
     * saves the attachments
     *
     * @param $beanName
     * @param $beanId
     * @param $post
     * @return mixed
     * @throws Exception
     */
    public static function saveAttachmentHashFiles($beanName, $beanId, $file): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $guid = SpiceUtils::createGuid();

        $upload_file = new UploadFile('file');

        $decodedFile = base64_decode($file['file']);
        $upload_file->set_for_soap($file['filename'], $decodedFile);

        $ext_pos = strrpos($upload_file->stored_file_name, ".");
        $upload_file->file_ext = substr($upload_file->stored_file_name, $ext_pos + 1);
        if (in_array($upload_file->file_ext, isset(SpiceConfig::getInstance()->config['upload_badext']) ? SpiceConfig::getInstance()->config['upload_badext'] : [])) {
            $upload_file->stored_file_name .= ".txt";
            $upload_file->file_ext = "txt";
        }

        $filename = $upload_file->get_stored_file_name();
        $file_mime_type = $file['filemimetype'] ?: SpiceFileUtils::getMimeSoap($filename);
        $filesize = strlen($decodedFile);
        $filemd5 = md5($decodedFile);

        if(!$upload_file->final_move($filemd5)){
            throw new \SpiceCRM\includes\ErrorHandlers\Exception('Error moving file');
        }

        self::registerSessionUpload($filemd5);

        # also for a file stored without a record, so a field showing it has a picture right away
        $thumbnail = self::createThumbnail($filemd5, $file_mime_type);

        if ($beanName && $beanId) {

            self::insertAttachment($beanName, $beanId, [
                'id' => $guid,
                'filename' => $filename,
                'filesize' => $filesize,
                'filemd5' => $filemd5,
                'text' => $file['text'],
                'thumbnail' => $thumbnail,
                'file_mime_type' => $file_mime_type,
                'category_ids' => $file['category_ids'],
                'external_id' => $file['external_id'],
                'folder_id' => $file['folder_id'],
                'display_name' => $file['display_name']
            ]);
        }

        $attachments[] = [
            'id' => $guid,
            'user_id' => $current_user->id,
            'user_name' => $current_user->user_name,
            'date' => TimeDate::getInstance()->nowDb(),
            'text' => nl2br($file['text']),
            'filename' => $filename,
            'filesize' => $filesize,
            'file_mime_type' => $file_mime_type,
            'thumbnail' => $thumbnail,
            'filemd5' => $filemd5,
            'external_id' => $file['external_id'],
            'category_ids' => $file['category_ids'],
            'folder_id' => $file['folder_id'],
            'display_name' => $file['display_name'],
            'fileextension' => pathinfo($file['filename'])['extension']
        ];
        return $attachments;
    }


    /**
     * writes the attachment entry of a stored file to a record and indexes the file content for the full text search when the module has the attachment indexing enabled
     * @param string $beanName
     * @param string $beanId
     * @param array{id: string, filename: string, filesize: int, filemd5: string, file_mime_type: string, thumbnail?: string, text?: string, category_ids?: string, external_id?: string, folder_id?: string, display_name?: string} $attachment
     * @return void
     */
    private static function insertAttachment(string $beanName, string $beanId, array $attachment): void
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        DBManagerFactory::getInstance()->insertQuery('spiceattachments', [
            'id' => $attachment['id'],
            'bean_type' => $beanName,
            'bean_id' => $beanId,
            'user_id' => $currentUser->id,
            self::getDateField() => TimeDate::getInstance()->nowDb(),
            'filename' => $attachment['filename'],
            'filesize' => $attachment['filesize'],
            'filemd5' => $attachment['filemd5'],
            'text' => $attachment['text'] ?? null,
            'thumbnail' => $attachment['thumbnail'] ?? null,
            'deleted' => '0',
            'file_mime_type' => $attachment['file_mime_type'],
            'category_ids' => $attachment['category_ids'] ?? null,
            'external_id' => $attachment['external_id'] ?? null,
            'folder_id' => $attachment['folder_id'] ?? null,
            'display_name' => $attachment['display_name'] ?? null
        ]);

        if (!SpiceFTSAttachmentsHandler::getInstance()->isEnabled($beanName)) return;

        $indexResponse = SpiceFTSAttachmentsHandler::getInstance()->indexAttachment([
            'id' => $attachment['id'],
            'bean_type' => $beanName,
            'bean_id' => $beanId,
            'filename' => $attachment['filename'],
            'filemd5' => $attachment['filemd5'],
            'filesize' => $attachment['filesize'],
            'file_mime_type' => $attachment['file_mime_type'],
            'text' => $attachment['text'] ?? null,
            'display_name' => $attachment['display_name'] ?? null,
            'category_ids' => $attachment['category_ids'] ?? null,
            'external_id' => $attachment['external_id'] ?? null,
            'folder_id' => $attachment['folder_id'] ?? null,
            'user_id' => $currentUser->id
        ]);

        # an unstamped record is what a later run picks up to index again
        if (SpiceFTSAttachmentsHandler::getInstance()->indexingSucceeded($indexResponse)) {
            self::setDateIndexed($attachment['id']);
        }
    }

    /**
     * attaches the pdf of the latest released revision of a document to a record; the stored file is shared by its md5, not copied
     * @param string $beanName
     * @param string $beanId
     * @param SpiceBean $document
     * @param string|null $categoryIds
     * @return array the new attachment entry in a list, as an upload returns it
     * @throws NotFoundException when the released file is missing in the upload store
     */
    public static function saveReleasedDocumentFile(string $beanName, string $beanId, SpiceBean $document, ?string $categoryIds = null): array
    {
        $fileMd5 = $document->file_released_md5;
        $filePath = StreamFactory::getPathPrefix('upload') . $fileMd5;
        if (!file_exists($filePath)) {
            throw (new NotFoundException('the released file of the document is missing'))->setErrorCode('noReleasedFile');
        }

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $mimeType = $document->file_released_mime_type ?: 'application/pdf';
        $attachment = [
            'id' => SpiceUtils::createGuid(),
            'filename' => $document->file_released_name,
            'filesize' => filesize($filePath),
            'filemd5' => $fileMd5,
            'file_mime_type' => $mimeType,
            'thumbnail' => self::createThumbnail($fileMd5, $mimeType),
            'category_ids' => $categoryIds
        ];
        self::insertAttachment($beanName, $beanId, $attachment);

        return [array_merge($attachment, [
            'user_id' => $currentUser->id,
            'user_name' => $currentUser->user_name,
            'date' => TimeDate::getInstance()->nowDb(),
            'text' => '',
            'fileextension' => pathinfo((string) $attachment['filename'], PATHINFO_EXTENSION)
        ])];
    }

    /**
     * Will process multiple files
     * @param $beanName
     * @param $beanId
     * @param $files
     * @return array
     * @throws Exception
     */
    public static function saveMultipleAttachmentHashFiles($beanName, $beanId, $files): array
    {
        $attachments = [];
        foreach($files['files'] as $file){
            $attachments[] = self::saveAttachmentHashFiles($beanName, $beanId, $file);
        }
        return $attachments;
    }


    /**
     * saves a Folder
     *
     * @param $beanName
     * @param $beanId
     * @param $post
     * @return mixed
     * @throws Exception
     */
    public static function saveFolder($beanName, $beanId, $postBody): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $guid = SpiceUtils::createGuid();

        // add the attachment
        $db->insertQuery('spiceattachments', [
            'id' => $guid,
            'bean_type' => $beanName,
            'bean_id' => $beanId,
            'user_id' => $current_user->id,
            self::getDateField() => TimeDate::getInstance()->nowDb(),
            'filename' => $postBody['folder_name'],
            'deleted' => '0',
            'file_mime_type' => 'folder',
            'folder_id' => $postBody['folder_id'],
        ]);

        $folder = [
            'id' => $guid,
            'user_id' => $current_user->id,
            'user_name' => $current_user->user_name,
            'date' => TimeDate::getInstance()->nowDb(),
            'filename' => $postBody['folder_name'],
            'file_mime_type' => 'folder',
            'folder_id' => $postBody['folder_id'],
        ];
        return $folder;
    }

    /**
     * saveAttachmentLocalFile
     *
     * Adds an attachment that is already a local file to a bean.
     *
     * @param $module_name {string} the name of the module
     * @param $bean_id {string} the id of the bean
     * @param array $file = [name, path, mime_type, file_size, file_md5]
     * @return array
     * @throws Exception
     */
    public static function saveAttachmentLocalFile($module_name, $bean_id, array $file): array
    {

        $fileArray = [
            'filename' => ($file['filename'] ?: $file['name']),
            'file' => base64_encode(file_get_contents($file['path'] . $file['name'])),
            'filemimetype' => $file['mime_type'] ?: mime_content_type($file['path'] . $file['name']),
            'external_id' => $file['external_id']
        ];

        return self::saveAttachmentHashFiles($module_name, $bean_id, $fileArray);

    }

    /**
     * save an email attachment
     * @param $beanName
     * @param $beanId
     * @param $payload
     * @return bool
     * @throws Exception
     */
    public static function saveEmailAttachment($beanName, $beanId, $payload): bool
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $guid = SpiceUtils::createGuid();

        // if we have an image create a thumbnail
        $thumbnail = self::createThumbnail($payload->filemd5, $payload->mime_type);

        $db->insertQuery('spiceattachments', [
            'id' => $guid,
            'bean_type' => $beanName,
            'bean_id' => $beanId,
            'user_id' => $current_user->id,
            self::getDateField() => TimeDate::getInstance()->nowDb(),
            'filename' => $payload->filename,
            'filesize' => $payload->filesize,
            'filemd5' => $payload->filemd5,
            'text' => $_POST['text'] ?? null,
            'thumbnail' => $thumbnail,
            'deleted' => '0',
            'file_mime_type' => $payload->mime_type,
            'external_id' => $payload->external_id,
        ]);

        return true;
    }


    /**
     * save an email attachment for Outlook
     * @param OutlookAttachment $attachment
     * @return null
     */
    public static function saveEmailAttachmentFromOutlook(OutlookAttachment $attachment) {
        $filepath = StreamFactory::getPathPrefix('upload') . $attachment->fileMd5;
        touch($filepath);

        file_put_contents($filepath, $attachment->content);

        // if we have an image create a thumbnail
        $attachment->thumbnail = self::createThumbnail($attachment->fileMd5, $attachment->fileMimeType);


        return $attachment->save();
    }


    /**
     * save an email attachment for GSuite
     * @param Email $email
     * @param GSuiteAttachment $attachment
     */
    public static function saveEmailAttachmentFromGSuite(Email $email, GSuiteAttachment $attachment)
    {
        $filepath = StreamFactory::getPathPrefix('upload') . $attachment->fileMd5;
        touch($filepath);

        file_put_contents($filepath, $attachment->content);
        $attachment->fileMimeType = mime_content_type($filepath);
        // if we have an image create a thumbnail
        $attachment->thumbnail = self::createThumbnail($attachment->fileMd5, $attachment->fileMimeType);


        return $attachment->save();
    }

    public static function saveMailgunAttachment(Email $email, $payload): bool
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $guid = SpiceUtils::createGuid();

        // if we have an image create a thumbnail
        $thumbnail = self::createThumbnail($payload['md5'], $payload['content-type']);

        $db->insertQuery('spiceattachments', [
            'id' => $guid,
            'bean_type' => 'Emails',
            'bean_id' => $email->id,
            'user_id' => $current_user->id,
            self::getDateField() => TimeDate::getInstance()->nowDb(),
            'filename' => $payload['name'],
            'filesize' => $payload['size'],
            'filemd5' => $payload['md5'],
            'text' => '',
            'thumbnail' => $thumbnail,
            'deleted' => '0',
            'file_mime_type' => $payload['content-type'],
        ]);

        return true;
    }

    /**
     * will decode a mime encoded attachment name
     * @param $encodedName
     * @return false|mixed|string
     */
    public static function decodeEmailAttachmentName($encodedName){
        $filename = $encodedName;
        if (function_exists('mb_decode_mimeheader')) {
            $filename = mb_decode_mimeheader($encodedName);
        } elseif (function_exists('iconv_mime_decode')) {
            $filename =  iconv_mime_decode($encodedName, 0, "UTF-8");
        }
        return $filename;
    }

    public static function saveBase64File(string $fileContent): string {
        $md5 = md5($fileContent);
        $filepath = StreamFactory::getPathPrefix('upload') . $md5;
        touch($filepath);

        file_put_contents($filepath, $fileContent);

        return $md5;
    }

    public static function saveDocumentAttachment($beanName, $beanId, $doc): void {
        $db          = DBManagerFactory::getInstance();
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $guid        = SpiceUtils::createGuid();
        $dateEntered = gmdate('Y-m-d H:i:s');
        $fileSize    = (int)$doc->file_size;

        $sql = "INSERT INTO spiceattachments (id, bean_type, bean_id, user_id, date_entered, filename, filesize, filemd5,
                file_mime_type, deleted) VALUES ('{$guid}', '{$beanName}', '{$beanId}', '{$currentUser->id}',
                '{$dateEntered}', '{$doc->file_name}', {$fileSize}, '{$doc->file_md5}', '{$doc->file_mime_type}',
                '0')";
        $db->query($sql);
    }

    /**
     * Deletes an attachment
     *
     * @param $attachmentId
     * @return bool[]
     * @throws ForbiddenException
     * @throws NotFoundException
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     * @throws Exception
     */
    public static function deleteAttachment($attachmentId): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $quotedAttachmentId = $db->quoted($attachmentId);
        $attachment = $db->fetchOne("SELECT * FROM spiceattachments WHERE id = $quotedAttachmentId");

        if(!$attachment) throw new NotFoundException('Attachment not found.');

        if ($attachment['file_mime_type'] == 'folder') {
            $deletedAttachments = self::getFilesInFolders([$attachment]) ?: [];
            $filesIds = array_column($deletedAttachments, 'id');
            $db->arrayQuote($filesIds);
            $result = $db->query("UPDATE spiceattachments SET deleted = '1' WHERE id IN ('" . implode("','", $filesIds) . "')");
        } else {
            $deletedAttachments = [$attachment];
            $result = $db->query("UPDATE spiceattachments SET deleted = '1' WHERE id = $quotedAttachmentId");
        }
        // disable user id check, now done in frontend
//        $result = $db->query("UPDATE spiceattachments SET deleted = 1 WHERE id='{$attachmentId}'" . (!$current_user->is_admin ? " AND user_id='" . $current_user->id . "'" : ""));

        if ($db->getAffectedRowCount($result)) {
            self::removeAttachmentsFromIndex($deletedAttachments);
            return ['success' => true];
        }
        else {
            $attachment = $db->fetchOne($sql = sprintf('SELECT * FROM spiceattachments WHERE deleted = 0 AND id = "%s"', $db->quote($attachmentId)));
            if ($attachment === false) {
                throw (new NotFoundException('Attachment not found.'))->setLookedFor(['id' => $attachmentId])->setErrorCode('notFound');
            } elseif (($current_user->id !== $attachment['user_id']) and !$current_user->is_admin) {
                throw (new ForbiddenException('Forbidden to delete the attachment. Belongs to user with ID ' . $attachment['user_id'] . '.'))->setErrorCode('noDelete');
            } else {
                throw new \SpiceCRM\includes\ErrorHandlers\Exception('Unknown error deleting the attachment.');
            }
        }

        // todo: delete also file if MD5 is no longer used anywhere
    }

    /**
     * removes each of the given spicebean-to-attachment connections from the separate attachments index, dropping
     * the whole indexed file once its last remaining bean connection is removed, called once the connections have
     * been marked deleted
     * @param array $deletedAttachments rows of spiceattachments that were just marked deleted
     */
    private static function removeAttachmentsFromIndex(array $deletedAttachments): void
    {
        foreach ($deletedAttachments as $deletedAttachment) {
            if (!SpiceFTSAttachmentsHandler::getInstance()->isEnabled($deletedAttachment['bean_type'])) continue;

            SpiceFTSAttachmentsHandler::getInstance()->removeAttachment($deletedAttachment);
        }
    }

    /**
     * update attachment display name, text and category
     * @param $attachmentId
     * @param $data
     * @return array
     * @throws Exception
     */
    public static function updateAttachmentData($attachmentId, $data): array
    {
        $db = DBManagerFactory::getInstance();

        $updates = [];

        if(isset($data['text'])) $updates['text'] = $db->quote($data['text']);
        if(isset($data['display_name'])) $updates['display_name'] =  $db->quote($data['display_name']);
        if(isset($data['category_ids'])) $updates['category_ids'] = $db->quote($data['category_ids']);
        if(isset($data['folder_id'])) $updates['folder_id'] = $db->quote($data['folder_id']);
        if(isset($data['filename'])) $updates['filename'] = $db->quote($data['filename']);

        $res = $db->updateQuery('spiceattachments', ['id' => $attachmentId], $updates);

        return ['success' => $res];
    }

    /**
     * save attachment file content
     * @param $file
     * @return array
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    public static function saveAttachmentFile($file): array
    {
        $upload_file = new UploadFile('file');
        $decodedFile = base64_decode($file['file']);

        $upload_file->set_for_soap(null, $decodedFile);

        if(!$upload_file->final_move($file['filemd5'])){
            throw new \SpiceCRM\includes\ErrorHandlers\Exception('Error moving file');
        }

        $prefix = StreamFactory::getPathPrefix('upload');

        $modifiedTimestamp = filemtime($prefix . $file['filemd5']);
        $dateModified = !$modifiedTimestamp ? '' : TimeDate::getInstance()->fromTimestamp($modifiedTimestamp)->format(TimeDate::DB_DATETIME_FORMAT);

        return [
            'filesize' => filesize($prefix . $file['filemd5']),
            'date_modified' => $dateModified
        ];
    }

    /**
     * replaces the file content of an attachment of the given record, updating its md5 hash and file size and moving it
     * to the new content in the attachments index
     * @param string $beanName module of the record the attachment belongs to
     * @param string $beanId id of the record the attachment belongs to
     * @param string $attachmentId id of the attachment
     * @param string $fileContent base64 encoded new file content
     * @return array{filesize: int, date_modified: string}
     * @throws NotFoundException
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    public static function updateAttachmentContent(string $beanName, string $beanId, string $attachmentId, string $fileContent): array
    {
        $db = DBManagerFactory::getInstance();

        $attachment = $db->fetchOne(sprintf(
            "SELECT * FROM spiceattachments WHERE deleted = 0 AND id = '%s' AND bean_type = '%s' AND bean_id = '%s'",
            $db->quote($attachmentId), $db->quote($beanName), $db->quote($beanId)
        ));

        if (!$attachment) {
            throw (new NotFoundException('Attachment not found.'))->setLookedFor(['id' => $attachmentId])->setErrorCode('notFound');
        }

        $fileMd5 = md5(base64_decode($fileContent));
        $savedFile = self::saveAttachmentFile(['filemd5' => $fileMd5, 'file' => $fileContent]);

        $db->updateQuery('spiceattachments', ['id' => $attachmentId], ['filemd5' => $fileMd5, 'filesize' => $savedFile['filesize']]);

        self::reindexAttachmentContent($attachment, $fileMd5, $savedFile['filesize']);

        return $savedFile;
    }

    /**
     * moves an attachment in the attachments index from its old file content to the new one, skipped when the module
     * does not index its attachments
     * @param array $attachment the spiceattachments row as it was before the content changed
     * @param string $fileMd5 md5 hash of the new file content
     * @param int $fileSize size of the new file content
     * @return void
     */
    private static function reindexAttachmentContent(array $attachment, string $fileMd5, int $fileSize): void
    {
        if (!SpiceFTSAttachmentsHandler::getInstance()->isEnabled($attachment['bean_type'])) return;

        SpiceFTSAttachmentsHandler::getInstance()->removeAttachment($attachment);

        $attachment['filemd5'] = $fileMd5;
        $attachment['filesize'] = $fileSize;
        $indexResponse = SpiceFTSAttachmentsHandler::getInstance()->indexAttachment($attachment);

        if (SpiceFTSAttachmentsHandler::getInstance()->indexingSucceeded($indexResponse)) {
            self::setDateIndexed($attachment['id']);
        }
    }

    /**
     * get attachment categories from the database
     * @param $module
     * @param bool $systemOnly
     * @return array
     * @throws Exception
     */
    public static function getAttachmentCategories($module, $systemOnly = false): array
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->quote($module);

        $systemWhere = $systemOnly ? "is_system = 1" : 'is_system <> 1';

        $res = $db->query("SELECT * FROM spiceattachments_categories WHERE (module = '$module' OR module = '*') AND $systemWhere ORDER BY name");
        $categories = [];
        while ($row = $db->fetchByAssoc($res)) $categories[] = $row;
        return $categories;
    }

    /**
     * Returns a json encoded array with attachment data for a given attachment ID.
     *
     * @param $attachmentId
     * @param bool $json_encode
     * @return false|string
     * @throws NotFoundException
     */
    public static function getAttachment($attachmentId, bool $json_encode = true)
    {
        $db = DBManagerFactory::getInstance();

        $thisAttachment = $db->fetchByAssoc($db->query("SELECT * FROM spiceattachments WHERE id = '$attachmentId'"));

        // check if we found the attachment oand the file is here
        if (!$thisAttachment || !file_exists(StreamFactory::getPathPrefix('upload') . ($thisAttachment['filemd5'] ?: $thisAttachment['id']))) {
            throw new NotFoundException('attachment not found');
        }

        $file = base64_encode(file_get_contents(StreamFactory::getPathPrefix('upload') . ($thisAttachment['filemd5'] ?: $thisAttachment['id'])));
        $attachment = [
            'id' => $thisAttachment['id'],
            'user_id' => $thisAttachment['user_id'],
            'user_name' => $thisAttachment['user_name'],
            'date' => self::getAttachmentDate($thisAttachment),
            'date_indexed' => $thisAttachment['date_indexed'],
            'text' => nl2br($thisAttachment['text']),
            'filename' => $thisAttachment['filename'],
            'display_name' => $thisAttachment['display_name'],
            'filesize' => $thisAttachment['filesize'],
            'file_mime_type' => $thisAttachment['file_mime_type'],
            'file' => $file,
            'filemd5' => $thisAttachment['filemd5'],
            'thumbnail' => $thisAttachment['thumbnail'],
            'external_id' => $thisAttachment['external_id'],
            'folder_id' => $thisAttachment['folder_id'],
            'fileextension' => pathinfo($thisAttachment['filename'])['extension']
        ];

        return $json_encode ? json_encode($attachment) : $attachment;
    }

    /**
     * the stored file of an attachment the current user may see, i.e. view the record it is attached to; the content is not read
     * @param string $attachmentId
     * @return array{bean_type: string, bean_id: string, filename: string, file_mime_type: string, filemd5: string}
     * @throws NotFoundException when the attachment has no file, does not exist or the user may not view its record
     */
    public static function getVisibleAttachment(string $attachmentId): array
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT bean_type, bean_id, filename, file_mime_type, filemd5 FROM spiceattachments "
            . "WHERE id = '{$db->quote($attachmentId)}' AND deleted = 0"));

        $parent = $row ? BeanFactory::getBean($row['bean_type'], $row['bean_id']) : null;
        if (!$parent || !$parent->ACLAccess('view') || empty($row['filemd5'])) {
            throw new NotFoundException('The file was not found.');
        }

        return $row;
    }

    /**
     * remembers a stored file as uploaded in the current session, so its uploader can read it before it is saved on a record
     * @param string $fileMd5
     * @return void
     */
    public static function registerSessionUpload(string $fileMd5): void
    {
        $_SESSION['spiceattachments_uploads'][$fileMd5] = true;
    }

    /**
     * true when the file was uploaded in the current session
     * @param string $fileMd5
     * @return bool
     */
    public static function isSessionUpload(string $fileMd5): bool
    {
        return !empty($_SESSION['spiceattachments_uploads'][$fileMd5]);
    }

    /**
     * the files listed in a multifile field of a bean, empty for a field that holds none or no valid list
     * @param SpiceBean $bean
     * @param string $fieldName
     * @return array<int, array{filename: string, filemd5: string, file_mime_type: string, filesize: int}>
     */
    public static function getFieldFiles(SpiceBean $bean, string $fieldName): array
    {
        $files = json_decode(html_entity_decode((string) ($bean->{$fieldName} ?? ''), ENT_QUOTES), true);

        return is_array($files) ? array_values(array_filter($files, fn($file) => is_array($file) && !empty($file['filemd5']))) : [];
    }

    /**
     * the metadata of a file stored in a field of a bean - the single file of a file field or one of the files of a multifile field - null when the field does not hold it
     * @param SpiceBean $bean
     * @param string $fieldName
     * @param string $fileMd5
     * @return array{filename: string|null, filemd5: string, file_mime_type: string|null, filesize: int|null}|null
     */
    public static function findFieldFile(SpiceBean $bean, string $fieldName, string $fileMd5): ?array
    {
        if (($bean->{$fieldName . '_md5'} ?? null) === $fileMd5) {
            return [
                'filename' => $bean->{$fieldName . '_name'},
                'filemd5' => $fileMd5,
                'file_mime_type' => $bean->{$fieldName . '_mime_type'},
                'filesize' => null,
            ];
        }

        foreach (self::getFieldFiles($bean, $fieldName) as $file) {
            if ($file['filemd5'] === $fileMd5) return $file;
        }

        return null;
    }

    /**
     * create an attachment thumbnail
     * @param $filename
     * @param $mime_type
     * @param int $thumbSize
     * @return string
     */
    public static function createThumbnail($filename, $mime_type, int $thumbSize = 300): string
    {
        $supportedimagetypes = ['jpeg', 'png', 'gif'];
        $filetypearray = explode('/', $mime_type);

        // fix for jpg files
        if ($filetypearray[1] == 'jpg') $filetypearray[1] = 'jpeg';

        if (count($filetypearray) == 2
            && strtolower($filetypearray[0]) == 'image'
            && array_search(strtolower($filetypearray[1]), $supportedimagetypes) !== false) {
            if (list($width, $height) = getimagesize(StreamFactory::getPathPrefix('upload') . $filename)) {

                $limitingDim = $height > $width ? $width : $height;

                $thumb = imagecreatetruecolor($thumbSize, $thumbSize);

                // create
                $createfunction = 'imagecreatefrom' . strtolower($filetypearray[1]);
                $source = $createfunction(StreamFactory::getPathPrefix('upload') . $filename);

                if ($source) {
                    imagecopyresized($thumb, $source, 0, 0, ($width - $limitingDim) / 2, ($height - $limitingDim) / 2, $thumbSize, $thumbSize, $limitingDim, $limitingDim);
                    ob_start();
                    imagejpeg($thumb);
                    $thumbnail = base64_encode(ob_get_contents());
                    ob_end_clean();

                    return $thumbnail;
                } else {
                    LoggerManager::getLogger()->fatal('Cannot create attachment image for: ' . $filename);
                }
            }
        }

        return '';
    }

    /**
     * returns analysis for the attachments finding erroneous that have been stored but do not have a bean
     *
     * @return array
     * @throws Exception
     */
    public static function getAnalysis(): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $analysis = [];
        if ($current_user->is_admin) {
            $modules = $db->query("SELECT DISTINCT bean_type module FROM spiceattachments WHERE deleted = 0");
            while ($module = $db->fetchByAssoc($modules)) {
                if (!empty($module['module'])) {
                    $seed = BeanFactory::getBean($module['module']);
                    if ($seed) {
                        $count = $db->fetchByAssoc($db->query("SELECT count(a.id) attachmentcount FROM spiceattachments a WHERE a.bean_type='{$module['module']}' AND a.deleted = 0 AND NOT EXISTS (SELECT id FROM {$seed->_tablename} s where s.deleted = 0 and a.bean_id = s.id)"));
                        $analysis[$module['module']] = $count['attachmentcount'] ?: 0;
                    } else {
                        $count = $db->fetchByAssoc($db->query("SELECT count(a.id) attachmentcount FROM spiceattachments a WHERE a.bean_type='{$module['module']}' AND a.deleted = 0"));
                        $analysis[$module['module']] = $count['attachmentcount'] ?: 0;
                    }
                } else {
                    $count = $db->fetchByAssoc($db->query("SELECT count(a.id) attachmentcount FROM spiceattachments a WHERE a.bean_type='' AND a.deleted = 0"));
                    $analysis[$module['module']] = $count['attachmentcount'] ?: 0;
                }
            }
        }
        return $analysis;
    }

    public static function getMissingFiles(): array
    {
        $db = DBManagerFactory::getInstance();
        $missingAttachmentsFiles = [];
        $missingNoteFiles = [];
        $missingEmailFiles = [];

        $attachmentsInDb = $db->query('SELECT id, filemd5, bean_type, bean_id, date_entered, trdate, filename FROM spiceattachments WHERE deleted = 0');
        while ( $attachment = $db->fetchByAssoc( $attachmentsInDb )) {
            if ( !file_exists(StreamFactory::getPathPrefix('upload') . ( isset( $attachment['filemd5'] ) ? $attachment['filemd5'] : $attachment['id'] ))) {
                $missingAttachmentsFiles[] = $attachment;
            }
        }

        $notesInDb = $db->query('SELECT id, file_md5, date_entered, file_name FROM notes WHERE file_name IS NOT NULL AND file_name <> "" AND deleted = 0');
        while ( $note = $db->fetchByAssoc( $notesInDb )) {
            if ( !file_exists(StreamFactory::getPathPrefix('upload') . ( isset( $note['file_md5'][0] ) ? $note['file_md5'] : $note['id'] ))) {
                $missingNoteFiles[] = $note;
            }
        }

        $emailsInDb = $db->query('SELECT id, file_md5, date_entered, file_name FROM emails WHERE file_name IS NOT NULL AND file_name <> "" AND deleted = 0');
        while ( $email = $db->fetchByAssoc( $emailsInDb )) {
            if ( !file_exists(StreamFactory::getPathPrefix('upload') . ( isset( $email['file_md5'][0] ) ? $email['file_md5'] : $email['id'] ))) {
                $missingEmailFiles[] = $email;
            }
        }

        return [
            'attachments' => ['list' => $missingAttachmentsFiles, 'count' => count( $missingAttachmentsFiles )],
            'notes' => ['list' => $missingNoteFiles, 'count' => count( $missingNoteFiles )],
            'emails' => ['list' => $missingEmailFiles, 'count' => count( $missingEmailFiles )]
        ];

    }

    /**
     * cleans erroneous records
     *
     * @return bool
     * @throws Exception
     */
    public static function cleanErroneous(): bool
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        if ($current_user->is_admin) {
            $modules = $db->query("SELECT DISTINCT bean_type module FROM spiceattachments WHERE deleted = 0");
            while ($module = $db->fetchByAssoc($modules)) {
                if (!empty($module['module'])) {
                    $seed = BeanFactory::getBean($module['module']);
                    if ($seed) {
                        $idsObject  = $db->query("SELECT id FROM spiceattachments a WHERE a.bean_type='{$module['module']}' AND a.deleted = 0 AND NOT EXISTS (SELECT id FROM {$seed->_tablename} s where s.deleted = 0 and a.bean_id = s.id)");
                        $ids = [];
                        while($id = $db->fetchByAssoc($idsObject)){
                            $ids[] = $id['id'];
                        }
                        // check that we have ids
                        if(count($ids) == 0) continue;

                        // build the ids
                        $ids = implode("','", $ids);

                        // set to deleted
                        $db->query("UPDATE spiceattachments SET deleted = 1 WHERE bean_type = '{$module['module']}' AND id IN ('{$ids}')");
                    } else {
                        $db->query("UPDATE spiceattachments SET deleted = 1 WHERE bean_type='{$module['module']}' AND deleted = 0");
                    }
                } else {
                    $db->query("DELETE FROM spiceattachments WHERE bean_type='' AND deleted = 0");
                }
            }
            return true;
        }
        return false;
    }


    /**
     * merges SpiceAttachments with the Master Bean merged
     * @param string $mergeBeanType (_module)
     * @param string $mergeBeanId (id of the Master Bean - bean to be kept)
     * @param string $delBeanId (id of the deleted Bean)
     * @return void
     * @throws Exception
     */
    public static function mergeSpiceAttachments(string $mergeBeanType, string $masterBeanId, string $delBeanId): void {
        // get SpiceAttachment to be merged
        $db = DBManagerFactory::getInstance();

        $spiceAttachmentIds = $db->query("SELECT id FROM spiceattachments WHERE bean_type = '$mergeBeanType' and bean_id = '$delBeanId'");

        while($spiceAttachmentId = $db->fetchByAssoc($spiceAttachmentIds) ) {
            if (isset($spiceAttachmentId['id'])) {
                $db = DBManagerFactory::getInstance();

                // overwrite bean_id with the ID of the merged Bean
                $sql = "UPDATE spiceattachments SET bean_id='{$masterBeanId}' WHERE  id='{$spiceAttachmentId['id']}'";
                $db->query($sql);
            }
        }
    }

    /**
     * Converts an email attachment in the .eml format into an Email bean in order to be easily concatenated
     * into a string for display.
     *
     * The Email bean is created only during runtime and is not saved in the DB.
     *
     * @param array $attachment
     * @return array
     */
    public static function convertEmlFile4display(array $attachment): array {
        $email = BeanFactory::getBean('Emails');
        $email->id = SpiceUtils::createGuid();
        $email->new_with_id = true;
        $email->file_name = $attachment['filename'];
        $email->file_mime_type = $attachment['file_mime_type'];

        $decodedFile = base64_decode($attachment['file']);

        $email->file_md5 = md5($decodedFile);

        // convert the message
        $email->convertEMLToEmail($email->file_md5, $decodedFile);

        $ccString   = implode(', ', array_column($email->cc(), 'email'));

        $inceptionEmail = "<strong>From: </strong>" . implode(', ', array_column($email->from(), 'email')) . "<br>" .
                          "<strong>To: </strong>" . implode(', ', array_column($email->to(), 'email')) . "<br>" .
                          (!empty($ccString) ? "<strong>Cc: </strong>" . $ccString . "<br>" : '') .
                          "<strong>Subject: </strong>" . $email->name . "<br><br>" .
                          $email->body;

        $attachment['file'] = base64_encode($inceptionEmail);
        $attachment['file_mime_type'] = 'text/html';

        return $attachment;
    }

    /**
     * recursively collects the files from folders and it's subfolders
     * @param array $folders
     * @param array $allAttachments
     * @return array
     * @throws Exception
     */
    public static function getFilesInFolders(array $folders, array &$allAttachments = []): array {
        $visited = [];

        foreach ($folders as $folder) {
            if (isset($visited[$folder['id']])) {
                continue;
            }

            $visited[$folder['id']] = true;

            $sql = "SELECT * FROM spiceattachments WHERE folder_id = '{$folder['id']}'";
            $children = DBManagerFactory::getInstance()->fetchAll($sql);

            $childFolders = [];

            foreach ($children as $child) {
                $child['folder_path'] = $folder['folder_path'] ? $folder['folder_path'] . DIRECTORY_SEPARATOR . $folder['filename'] : $folder['filename'];
                $allAttachments[] = $child;

                if ($child['file_mime_type'] == 'folder') {
                    $childFolders[] = $child;
                }
            }

            if (!empty($childFolders)) {
                self::getFilesInFolders($childFolders, $allAttachments);
            }
        }

        return $allAttachments;
    }

    /**
     * used when sending attachment per e-mail
     * To ensure the file has an extension in case is was renamed without extension
     * example: document.pdf to document
     **/
    public static function handleFileExtensionInDisplayName($attachment){
        if($attachment->display_name && $attachment->fileextension && !preg_match('/\.'.$attachment->fileextension.'$/i', $attachment->display_name)){
            $attachment->display_name.= '.'.$attachment->fileextension;
        }
    }
}

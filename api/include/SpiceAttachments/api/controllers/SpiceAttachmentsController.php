<?php

namespace SpiceCRM\includes\SpiceAttachments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\DataStreams\wrappers\UploadStream;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachmentsMobileUpload;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\TimeDate;
use ZipArchive;

class SpiceAttachmentsController
{
    /**
     * returns the list of attachments
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function getAttachments(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }
        $params = $req->getQueryParams();
        return $res->withJson(SpiceAttachments::getAttachmentsForBean($args['beanName'], $args['beanId'], 100, false, $params['categoryId']));
    }

    /**
     * the attachment records with the given ids that belong to the given record
     * @param string $beanName
     * @param string $beanId
     * @param array $attachmentIds
     * @return array
     * @throws \Exception when the query fails
     */
    private function getRecordAttachments(string $beanName, string $beanId, array $attachmentIds): array
    {
        if (empty($attachmentIds)) return [];

        $db = DBManagerFactory::getInstance();
        $quotedIds = implode(', ', array_map(fn($attachmentId) => $db->quoted($attachmentId), $attachmentIds));
        return $db->fetchAll("SELECT * FROM spiceattachments WHERE id IN ($quotedIds) AND bean_id = {$db->quoted($beanId)} AND bean_type = {$db->quoted($beanName)}") ?: [];
    }

    /**
     * downloads the attachments and preserves the folder structure
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws \Exception
     */
    public function downloadAttachments(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        $body = $req->getParsedBody();

        $attachments = $this->getRecordAttachments($args['beanName'], $args['beanId'], $body['selectedAttachments']);

        $folders = array_filter($attachments, fn($a) => $a['file_mime_type'] == 'folder');

        if ($folders) {
            $attachments = array_merge($attachments, SpiceAttachments::getFilesInFolders($folders));
        }

        if (!$attachments) {
            return $res->withJson(['error' => 'Attachments not found']);
        }

        $zipFilename = 'attachments-' . date('Ymd-His') . '.zip';
        $tmpDir = sys_get_temp_dir();
        $zipPath = @tempnam($tmpDir, 'spicezip_');

        if ($zipPath === false) {
            $fallbackDir = rtrim(StreamFactory::getPathPrefix('upload'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR;
            if (!is_dir($fallbackDir)) {
                if (!@mkdir($fallbackDir, 0775, true) && !is_dir($fallbackDir)) {
                    return $res->withJson(['error' => 'Cannot create temporary directory for ZIP']);
                }
            }
            $zipPath = $fallbackDir . 'attachments-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
        }

        $zip = new ZipArchive();
        $openRes = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($openRes !== true) {
            return $res->withJson(['error' => 'Cannot create ZIP archive (check Zip extension/permissions)']);
        }

        $uploadPrefix = StreamFactory::getPathPrefix('upload');

        $added = 0;

        foreach ($attachments as $attachment) {
            $storageName = $attachment['filemd5'] ?: $attachment['id'];
            $streamPath = $uploadPrefix . $storageName;
            $fsPath = UploadStream::path($streamPath);
            if (($attachment['file_mime_type'] != 'folder' && (!$fsPath || !is_file($fsPath))) || (($attachment['file_mime_type'] == 'folder' && $attachment['folder_path']))) {
                continue;
            }

            if ($attachment['file_mime_type'] == 'folder') {
                $zip->addEmptyDir($attachment['filename']);
                $added++;
                continue;
            }

            $filePath = ($attachment['folder_path'] ? $attachment['folder_path'] . '/' : '') . $attachment['filename'];

            if ($zip->addFile($fsPath, $filePath)) {
                $added++;
            }
        }

        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            return $res->withJson(['error' => 'No attachment files found on disk']);
        }

        $streamRes = RESTManager::getInstance()->app->getResponseFactory()->createResponse();
        $fh = @fopen($zipPath, 'rb');

        if ($fh === false) {
            @unlink($zipPath);
            return $res->withJson(['error' => 'Cannot read generated ZIP']);
        }

        try {
            while (!feof($fh)) {
                $streamRes->getBody()->write(fread($fh, 1048576));
            }
        } finally {
            fclose($fh);
            @unlink($zipPath);
        }

        return $streamRes
            ->withHeader('Content-Type', 'application/zip')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $zipFilename . '"');
    }

    /**
     * marks the selected attachments of the record, and the files in selected folders, as deleted
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view the record
     * @throws \Exception when a query fails
     */
    public function deleteAttachments(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        $params = $req->getQueryParams();

        $attachments = $this->getRecordAttachments($args['beanName'], $args['beanId'], explode(',', $params['selectedAttachments']));

        $folderIds = array_filter($attachments, fn($a) => $a['file_mime_type'] == 'folder');

        if ($folderIds) {
            $attachments = array_merge($attachments, SpiceAttachments::getFilesInFolders($folderIds));
        }

        if ($attachments) {
            $db = DBManagerFactory::getInstance();
            $attachmentIds = implode(', ', array_map(fn($attachmentId) => $db->quoted($attachmentId), array_column($attachments, 'id')));
            $db->query("UPDATE spiceattachments SET deleted = '1' WHERE id IN ($attachmentIds) AND bean_id = {$db->quoted($args['beanId'])} AND bean_type = {$db->quoted($args['beanName'])}");
        }

        return $res->withJson(['success' => true]);
    }

    /**
     * returns the list of attachments
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function getAttachmentsCount(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        $params = $req->getParsedBody();

        return $res->withJson(['count' => SpiceAttachments::getAttachmentsCount($args['beanName'], $args['beanId'], $params['categoryId'])]);
    }
    /**
     * returns the list of attachments for given bean ids
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function getAttachmentsCountPerBean(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();

        return $res->withJson(SpiceAttachments::getAttachmentsCountPerBean($args['beanName'], $params['beanIds'], $params['returnFiles']));
    }

    /**
     * saves an attachment
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function saveAttachment(Request $req, Response $res, array $args): Response
    {
        $postBody = $req->getParsedBody();
        $postParams = $req->getQueryParams();
        return $res->withJson(SpiceAttachments::saveAttachmentHashFiles($args['beanName'], $args['beanId'], array_merge($postBody, $postParams)));
    }


    /**
     * saves attachments
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function saveAttachments(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleView');
        }

        $postBody = $req->getParsedBody();
        $postParams = $req->getQueryParams();

        $savedAttachments = SpiceAttachments::saveAttachmentHashFiles($args['beanName'], $args['beanId'], array_merge($postBody, $postParams));

        if($seed)
        {
            $seed->call_custom_logic('attachment_added');
        }

        return $res->withJson($savedAttachments);
    }

    /**
     * attaches the pdf of the latest released revision of a document to a record
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the record may not be edited or the document not viewed
     * @throws NotFoundException when the document does not exist, has no released revision or its released file is missing
     */
    public function attachReleasedDocument(Request $req, Response $res, array $args): Response
    {
        # the record may not exist yet while attachments are added to a new record
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException('not allowed to edit this record'))->setErrorCode('noModuleEdit');
        }

        $document = BeanFactory::getBean('Documents', $args['documentId']);
        if (!$document) {
            throw new NotFoundException('document not found');
        }
        if (!$document->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this document'))->setErrorCode('noModuleView');
        }
        if (empty($document->file_released_md5)) {
            throw (new NotFoundException('the document has no released revision'))->setErrorCode('noReleasedRevision');
        }

        $savedAttachments = SpiceAttachments::saveReleasedDocumentFile($args['beanName'], $args['beanId'], $document, $req->getParsedBody()['categoryId'] ?? null);
        if ($seed) $seed->call_custom_logic('attachment_added');

        return $res->withJson($savedAttachments);
    }

    /**
     * saves multiple attachments
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function saveMultipleAttachments(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleView');
        }

        $postBody = $req->getParsedBody();
        $postParams = $req->getQueryParams();

        $savedAttachments = SpiceAttachments::saveMultipleAttachmentHashFiles($args['beanName'], $args['beanId'], array_merge($postBody, $postParams));

        if($seed)
        {
            $seed->call_custom_logic('attachment_added');
        }

        return $res->withJson($savedAttachments);
    }

    /**
     * adds a folder
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function saveFolder(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleView');
        }

        $postBody = $req->getParsedBody();
        return $res->withJson(SpiceAttachments::saveFolder($args['beanName'], $args['beanId'], $postBody));
    }


    /**
     * deletes an attachment
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function deleteAttachment(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('edit') && !$seed->ACLAccess('manageattachments')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleView');
        }

        return $res->withJson(SpiceAttachments::deleteAttachment($args['attachmentId']));
    }


    /**
     * retrievs an attachment
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function getAttachment(Request $req, Response $res, array $args): Response
    {
        // try to load the seed and check if we have access.
        // It might happen that seed does not yet exists when attachments are managed on new beans
        // so no explicit check if the bean exists
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']); //set encode to false to avoid things like ' being translated to &#039;
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        $attachment = SpiceAttachments::getAttachment($args['attachmentId'], false);

        if ($attachment['file_mime_type'] == 'message/rfc822') {
            $attachment = SpiceAttachments::convertEmlFile4display($attachment);
        }

        return $res->withJson($attachment);
    }

    /**
     * retrieve an attachment stored in a field of a bean: the file of a file field, or with fieldmd5 one file of a multifile field or a file the user uploaded in this session and has not saved on the record yet
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the record may not be viewed, or the requested file neither belongs to the field nor was uploaded in this session
     * @throws NotFoundException when the record or the file does not exist
     */
    public function getAttachmentForField(Request $req, Response $res, array $args): Response
    {
        # the record does not exist yet for a file uploaded while it is created, which is why a missing record is no error here
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if ($seed && !$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        $prefix = StreamFactory::getPathPrefix('upload');

        if (!empty($args['fieldmd5'])) {
            $fieldFile = $seed ? SpiceAttachments::findFieldFile($seed, $args['fieldprefix'], $args['fieldmd5']) : null;

            # an md5 alone grants nothing: the file has to be stored on the record or be the user's own fresh upload
            if (!$fieldFile && !SpiceAttachments::isSessionUpload($args['fieldmd5'])) {
                throw (new ForbiddenException('the file does not belong to this field'))->setErrorCode('noFieldFile');
            }

            $fileMd5 = $args['fieldmd5'];
        } else if (!$seed) {
            throw new NotFoundException('record not found');
        } else {
            $fieldFile = null;
            # legacy records store their file under the record id instead of its md5
            $fileMd5 = $seed->{$args['fieldprefix'] . '_md5'} ?: $args['beanId'];
        }

        if (!file_exists($prefix . $fileMd5)) {
            throw new NotFoundException('attachment not found');
        }

        $modifiedTimestamp = filemtime($prefix . $fileMd5);
        $mimeType = $fieldFile['file_mime_type'] ?? ($seed ? $seed->{$args['fieldprefix'] . '_mime_type'} : null);

        # with thumbnail only the small preview picture is sent, for a list of files that would otherwise load every file in full
        if (!empty($req->getQueryParams()['thumbnail'])) {
            return $res->withJson(['filemd5' => $fileMd5, 'thumbnail' => SpiceAttachments::createThumbnail($fileMd5, (string) $mimeType)]);
        }

        return $res->withJson([
            'filename' => $fieldFile['filename'] ?? ($seed ? ($seed->{$args['fieldprefix'] . '_name'} ?: $seed->filename) : null),
            'filesize' => filesize($prefix . $fileMd5),
            'file_mime_type' => $mimeType,
            'file' => base64_encode(file_get_contents($prefix . $fileMd5)),
            'filemd5' => $fileMd5,
            'date_modified' => !$modifiedTimestamp ? '' : TimeDate::getInstance()->fromTimestamp($modifiedTimestamp)->format(TimeDate::DB_DATETIME_FORMAT),
        ]);
    }

    /**
     * update/create attachment file content
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function saveAttachmentContentByField(Request $req, Response $res, array $args): Response
    {
        $postBody = $req->getParsedBody();

        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);

        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleEdit');
        }

        # if file does not exist set the name and mime type
        if (!$seed->{$args['fieldprefix'] . '_md5'}) {
            $seed->{$args['fieldprefix'] . '_mime_type'} = $postBody['file_mime_type'];
            $seed->{$args['fieldprefix'] . '_name'} = $postBody['file_name'];
        }

        $seed->{$args['fieldprefix'] . '_md5'} = md5(base64_decode($postBody['file']));

        $seed->save();

        $postBody['filemd5'] = $seed->{$args['fieldprefix'] . '_md5'};

        $response = SpiceAttachments::saveAttachmentFile($postBody);

        return $res->withJson($response);
    }

    /**
     * replaces the file content of an attachment of a record
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     * @throws Exception
     */
    public function updateAttachmentContentById(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);

        if ($seed && !$seed->ACLAccess('edit')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleEdit');
        }

        $savedFile = SpiceAttachments::updateAttachmentContent($args['beanName'], $args['beanId'], $args['attachmentId'], $req->getParsedBody()['file']);

        return $res->withJson($savedFile);
    }


    /**
     * clones the attachments from one bean to another one
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function cloneAttachments(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean($args['fromBeanName'], $args['fromBeanId']); //set encode to false to avoid things like ' being translated to &#039;
        if (!$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to edit this record"))->setErrorCode('noModuleView');
        }
        $params = $req->getParsedBody();
        $selectedFiles = $params['selectedFiles'];

        if (is_array($params['selectedFileIds'] ?? null)) {
            $selectedFiles = $this->filterAttachmentsById($args['fromBeanName'], $args['fromBeanId'], $params['selectedFileIds']);

            # an empty selection would make the clone fall back to all attachments of the source record
            if (count($selectedFiles) == 0) {
                return $res->withJson([]);
            }
        }

        $clonedAttachments = SpiceAttachments::cloneAttachmentsForBean($args['beanName'], $args['beanId'], $args['fromBeanName'], $args['fromBeanId'], true, $params['categoryId'], $selectedFiles, $params['excludedFileIds']);
        return $res->withJson($clonedAttachments);
    }

    /**
     * returns the attachments of the given record whose id is in the given list of attachment ids
     *
     * @param string $beanName
     * @param string $beanId
     * @param string[] $attachmentIds
     * @return array
     */
    private function filterAttachmentsById(string $beanName, string $beanId, array $attachmentIds): array
    {
        $attachments = SpiceAttachments::getAttachmentsForBean($beanName, $beanId, 100, false);

        return array_values(array_filter($attachments, fn(array $attachment): bool => in_array($attachment['id'], $attachmentIds, true)));
    }

    /**
     * analyses the entreis
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getAnalysis(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(SpiceAttachments::getAnalysis());
    }

    public function getMissingFiles(Request $req, Response $res, array $args): Response
    {
        $files = SpiceAttachments::getMissingFiles();
        $files['attachments']['label'] = 'LBL_ATTACHMENTS';
        $files['emails']['label'] = 'LBL_EMAILS';
        $files['notes']['label'] = 'LBL_NOTES';
        return $res->withJson( $files );
    }

    /**
     * analyses the entreis
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function cleanErroneous(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(['success' => SpiceAttachments::cleanErroneous()]);
    }

    /**
     * get the attachment categories
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getModuleCategories(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(SpiceAttachments::getAttachmentCategories($args['module']));
    }

    /**
     * update the attachment data
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function SpiceUpdateAttachmentData(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(SpiceAttachments::updateAttachmentData($args['id'], $req->getParsedBody()));
    }

    /**
     * opens a one-time token for a file taken or picked on another device for a record
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the mobile upload landing page or the socket is not configured
     * @throws ForbiddenException when the current user may not edit the record
     */
    public function openMobileUpload(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();

        return $res->withJson(SpiceAttachmentsMobileUpload::register($body['beanModule'], $body['beanId'], (int)($body['maxFiles'] ?? 1)));
    }

    /**
     * a file uploaded on the other device with a token of the current user, once
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the token is unknown, expired or opened by another user, or the file is unknown or already fetched
     */
    public function fetchMobileUpload(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(SpiceAttachmentsMobileUpload::fetchFile($args['token'], $args['fileId']));
    }

    /**
     * closes a token of the current user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function cancelMobileUpload(Request $req, Response $res, array $args): Response
    {
        SpiceAttachmentsMobileUpload::cancel($args['token']);

        return $res->withStatus(204);
    }
}

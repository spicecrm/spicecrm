<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceSingleton;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use stdClass;

/**
 * central place for the separate attachments index, holding every file once under its md5 hash and linking it to the
 * beans it is attached to
 */
class SpiceFTSAttachmentsHandler extends SpiceSingleton
{
    /**
     * the elastic handler, created on first use so the class can be loaded without an fts configuration
     */
    private ?ElasticHandler $elasticHandler = null;

    /**
     * the index settings flag that enables the attachment indexing for a module
     */
    const INDEX_SETTING = 'attachments';

    /**
     * the name the separate attachments index is prefixed with, one document per file, keyed by its md5 hash
     */
    const INDEX_MODULE = 'spiceattachments';

    /**
     * the cache key holding whether the attachments index is mapped on the elastic server
     */
    const INDEX_EXISTS_CACHE_KEY = 'ftsAttachmentsIndexExists';

    /**
     * the name of the nested object holding one entry per bean the file is attached to
     */
    const BEANS_INDEX_OBJECT = '_beans';

    /**
     * the field the base64 encoded file is sent in, consumed and removed by the ingest pipeline
     */
    const FILE_CONTENT_FIELD = 'filecontent';

    /**
     * the field holding the md5 hash of the file, which is also the id of the document
     */
    const FILEMD5_FIELD = 'filemd5';

    /**
     * the field holding the id of the attachment record the file was first indexed from
     */
    const ID_FIELD = 'id';

    /**
     * the field of a bean entry holding the module of the bean the file is attached to
     */
    const BEAN_NAME_FIELD = 'bean_name';

    /**
     * the field of a bean entry holding the id of the bean the file is attached to
     */
    const BEAN_ID_FIELD = 'bean_id';

    /**
     * the field holding the name of the file
     */
    const FILENAME_FIELD = 'filename';

    /**
     * the field of a bean entry holding the folder the file is filed in on the bean
     */
    const FOLDER_ID_FIELD = 'folder_id';

    /**
     * the field of a bean entry holding the user that attached the file to the bean
     */
    const USER_ID_FIELD = 'user_id';

    /**
     * the field holding the size of the file in bytes
     */
    const FILESIZE_FIELD = 'filesize';

    /**
     * the field holding the mime type of the file as the attachment record has it
     */
    const FILE_MIME_TYPE_FIELD = 'file_mime_type';

    /**
     * the field holding the text the user entered for the file
     */
    const TEXT_FIELD = 'text';

    /**
     * the field holding the name the file is displayed with
     */
    const DISPLAY_NAME_FIELD = 'display_name';

    /**
     * the field holding the ids of the categories the file is filed under
     */
    const CATEGORY_IDS_FIELD = 'category_ids';

    /**
     * the field holding the id the file carries in the external system it came from
     */
    const EXTERNAL_ID_FIELD = 'external_id';

    /**
     * the field the ingest pipeline writes the extracted text of the file to
     */
    const CONTENT_FIELD = 'content';

    /**
     * the field the ingest pipeline writes the title of the file to
     */
    const TITLE_FIELD = 'title';

    /**
     * the field the ingest pipeline writes the author of the file to
     */
    const AUTHOR_FIELD = 'author';

    /**
     * the field the ingest pipeline writes the content type the file reports itself to
     */
    const CONTENT_TYPE_FIELD = 'content_type';

    /**
     * the field the ingest pipeline writes the length of the extracted text to
     */
    const CONTENT_LENGTH_FIELD = 'content_length';

    /**
     * the field the ingest pipeline writes the date the file reports itself to
     */
    const DATE_FIELD = 'date';

    /**
     * the field the ingest pipeline writes the language of the extracted text to
     */
    const LANGUAGE_FIELD = 'language';

    /**
     * the fields of the document a searchterm is matched against
     */
    const SEARCH_FIELDS = [self::CONTENT_FIELD, self::TITLE_FIELD, self::FILENAME_FIELD, self::DISPLAY_NAME_FIELD, self::TEXT_FIELD];

    /**
     * the analyzer the searchable fields are indexed with, so a part of a word finds the file as well
     */
    const SEARCH_ANALYZER = 'spice_ngram';

    /**
     * the analyzer a searchterm is analyzed with, which must not be the ngram one, as the term is matched against
     * the ngrams the indexing produced rather than being cut into ngrams itself
     */
    const SEARCH_QUERY_ANALYZER = 'standard';

    /**
     * the index settings the searchterm parser builds its queries with
     */
    const SEARCH_INDEX_SETTINGS = [
        'search_analyzer' => self::SEARCH_QUERY_ANALYZER,
        'operator' => 'and',
        # the parser reads both of these, an empty value leaves them out of the query
        'fuzziness' => '',
        'multimatch_type' => ''
    ];

    /**
     * the mapping of a searchable text field of this index
     */
    const SEARCH_FIELD_MAPPING = [
        'type' => 'text',
        'analyzer' => self::SEARCH_ANALYZER,
        'search_analyzer' => self::SEARCH_QUERY_ANALYZER
    ];

    /**
     * the maximum size in bytes of a single file that is sent to the ingest pipeline, unless configured otherwise
     */
    const DEFAULT_MAX_FILESIZE = 10485760;

    /**
     * the maximum number of files a module wide search returns, unless configured otherwise
     */
    const DEFAULT_MAX_SEARCH_HITS = 500;

    /**
     * the number of unindexed attachments the scheduler indexes in one run, unless configured otherwise
     */
    const DEFAULT_INDEXING_BATCH_SIZE = 500;

    /**
     * mime type prefixes that carry no extractable text, so the file is not sent to the ingest pipeline
     */
    const SKIPPED_MIME_PREFIXES = ['image/', 'video/', 'audio/', 'font/'];

    /**
     * mime types that carry no extractable text, so the file is not sent to the ingest pipeline
     */
    const SKIPPED_MIME_TYPES = [
        'application/zip',
        'application/gzip',
        'application/x-tar',
        'application/x-7z-compressed',
        'application/x-rar-compressed',
        'application/octet-stream'
    ];

    /**
     * the mapping properties of the separate attachments index
     */
    public array $indexMapping = [
        self::ID_FIELD => ['type' => 'keyword', 'index' => true],
        self::FILEMD5_FIELD => ['type' => 'keyword', 'index' => true],
        self::FILENAME_FIELD => self::SEARCH_FIELD_MAPPING,
        self::FILESIZE_FIELD => ['type' => 'long'],
        self::FILE_MIME_TYPE_FIELD => ['type' => 'keyword', 'index' => true],
        self::TEXT_FIELD => self::SEARCH_FIELD_MAPPING,
        self::DISPLAY_NAME_FIELD => self::SEARCH_FIELD_MAPPING,
        self::CATEGORY_IDS_FIELD => ['type' => 'keyword', 'index' => true],
        self::EXTERNAL_ID_FIELD => ['type' => 'keyword', 'index' => true],
        # everything the ingest pipeline extracts from the file
        self::CONTENT_FIELD => self::SEARCH_FIELD_MAPPING,
        self::TITLE_FIELD => self::SEARCH_FIELD_MAPPING,
        self::AUTHOR_FIELD => ['type' => 'keyword', 'index' => true],
        self::CONTENT_TYPE_FIELD => ['type' => 'keyword', 'index' => true],
        self::CONTENT_LENGTH_FIELD => ['type' => 'long'],
        self::DATE_FIELD => ['type' => 'date'],
        self::LANGUAGE_FIELD => ['type' => 'keyword', 'index' => true],
        # nested because the same file is attached to any number of beans, each carrying its own name, filename
        # and access control data
        self::BEANS_INDEX_OBJECT => [
            'type' => 'nested',
            'properties' => [
                self::BEAN_NAME_FIELD => ['type' => 'keyword', 'index' => true],
                self::BEAN_ID_FIELD => ['type' => 'keyword', 'index' => true],
                self::FOLDER_ID_FIELD => ['type' => 'keyword', 'index' => true],
                self::USER_ID_FIELD => ['type' => 'keyword', 'index' => true],
                self::FILENAME_FIELD => self::SEARCH_FIELD_MAPPING,
                # the acl object is mapped without properties, its fields are typed by a dynamic template
                SpiceFTSACLHandler::ACL_INDEX_OBJECT => ['type' => 'object']
            ]
        ]
    ];

    protected function __construct()
    {
        # the index is created on the first attachment handled after the fts setup
        if (!$this->indexExists()) {
            $this->createIndex();
        }
    }

    /**
     * true if the module indexes the content of its attachments, taken from the cached fts information
     * @param string $module
     */
    public function isEnabled(string $module): bool
    {
        return SpiceFTSHandler::getInstance()->indexesAttachments($module);
    }

    /**
     * returns the elastic handler
     */
    private function getElasticHandler(): ElasticHandler
    {
        if ($this->elasticHandler === null) {
            $this->elasticHandler = new ElasticHandler();
        }

        return $this->elasticHandler;
    }

    /**
     * returns the name of the separate attachments index
     */
    public function getIndexName(): string
    {
        return SpiceFTSUtils::getIndexNameForModule(self::INDEX_MODULE);
    }

    /**
     * true if the separate attachments index exists on the elastic server, asking the server only until it does,
     * as an index that is mapped is never unmapped by the indexing itself
     */
    public function indexExists(): bool
    {
        if (SpiceCache::get(self::INDEX_EXISTS_CACHE_KEY)) return true;

        $exists = $this->getElasticHandler()->checkIndex(self::INDEX_MODULE);

        if ($exists) SpiceCache::set(self::INDEX_EXISTS_CACHE_KEY, true);

        return $exists;
    }

    /**
     * checks the ingest pipeline that extracts the file content and creates it when it is missing
     */
    public function ensureIngestPipeline(): void
    {
        $this->getElasticHandler()->attachmentPipelineCheck();
    }

    /**
     * creates and maps the separate attachments index with the ingest pipeline that extracts the file content as its
     * default pipeline, and returns the elastic response
     * @param bool $recreate drops the index with all indexed files before creating it again
     */
    public function createIndex(bool $recreate = false): array
    {
        if ($recreate) {
            $this->deleteIndex();
        }

        $this->ensureIngestPipeline();

        $response = $this->getElasticHandler()->queryArray('PUT', $this->getIndexName(), [], [
            'settings' => array_merge($this->getElasticHandler()->standardSettings, ['index.default_pipeline' => $this->getElasticHandler()->attachmentPipeline['name']]),
            'mappings' => [
                # the acl objects sit inside the nested beans object, where their fields need a template to be typed
                'dynamic_templates' => SpiceFTSACLHandler::getMappingDynamicTemplates(),
                'properties' => $this->indexMapping
            ]
        ]);

        if (!empty($response['acknowledged'])) SpiceCache::set(self::INDEX_EXISTS_CACHE_KEY, true);

        return $response;
    }

    /**
     * deletes the separate attachments index with the extracted content of every file in it, along with the ingest
     * pipeline so the current definition is written again when the index is created, and returns the elastic response
     */
    public function deleteIndex(): array
    {
        # dropped even when the index is gone already, an existing pipeline is never overwritten otherwise
        $this->deleteIngestPipeline();

        if (!$this->indexExists()) return [];

        $response = $this->getElasticHandler()->deleteIndex(self::INDEX_MODULE);
        SpiceCache::deleteByKey(self::INDEX_EXISTS_CACHE_KEY);

        return json_decode($response, true) ?? [];
    }

    /**
     * deletes the ingest pipeline extracting the file content
     */
    public function deleteIngestPipeline(): void
    {
        $this->getElasticHandler()->attachmentPipelineDelete();
    }

    /**
     * indexes an attachment in the separate attachments index under the md5 hash of its file, sending the file
     * content through the ingest pipeline the first time and only adding the bean to the nested beans object of the
     * existing document on every further attachment of the same file, and returns the elastic response
     *
     * a file no text can be extracted from is indexed by its data alone, so it is still found by its name
     * @param array{id: string, bean_type: string, bean_id: string, filename: string, filemd5: string, filesize: int, file_mime_type: string, text: string, display_name: string, category_ids: string, external_id: string, folder_id: string, user_id: string} $attachment
     */
    public function indexAttachment(array $attachment): array
    {
        # the md5 hash of the file is the id of the document, so nothing can be written without it
        if (empty($attachment['filemd5'])) return [];

        $beanEntry = $this->getBeanEntry($attachment);
        $indexedBeans = $this->getIndexedBeans($attachment['filemd5']);

        if ($indexedBeans === null) {
            return $this->createDocument($attachment, [$beanEntry]);
        }

        # the bean's entry is already in the document, so nothing needs writing - reported the same way
        # elastic itself reports a no-op update, so indexingSucceeded() still recognizes it as done
        if ($this->isBeanIndexed($indexedBeans, $beanEntry)) return ['result' => 'noop'];

        $indexedBeans[] = $beanEntry;

        return $this->updateIndexedBeans($attachment['filemd5'], $indexedBeans);
    }

    /**
     * true if an elastic response of indexAttachment reports the document as written, noop included since it means
     * the document already holds what was sent
     * @param array $response
     */
    public function indexingSucceeded(array $response): bool
    {
        return in_array($response['result'] ?? '', ['created', 'updated', 'noop']);
    }

    /**
     * removes the bean the given spicebean-to-attachment connection belongs to from the file's document in the
     * separate attachments index, deleting the whole document when it was the last bean the file was attached to,
     * and returns the elastic response, empty when the file is not indexed or was not linked to the bean
     * @param array{bean_type: string, bean_id: string, filemd5: string} $attachment
     */
    public function removeAttachment(array $attachment): array
    {
        # the md5 hash of the file is the id of the document, so nothing can be looked up without it
        if (empty($attachment['filemd5'])) return [];

        $indexedBeans = $this->getIndexedBeans($attachment['filemd5']);

        if ($indexedBeans === null) return [];

        $remainingBeans = $this->removeBeanEntry($indexedBeans, $attachment['bean_type'], $attachment['bean_id']);

        # nothing matched, so the document is left untouched
        if (count($remainingBeans) === count($indexedBeans)) return [];

        if (empty($remainingBeans)) {
            return $this->deleteDocument($attachment['filemd5']);
        }

        return $this->updateIndexedBeans($attachment['filemd5'], $remainingBeans);
    }

    /**
     * indexes attachments that have not been indexed yet into the separate attachments index, working through up
     * to $limit records of the modules that currently have attachment indexing enabled, oldest first, so a large
     * backlog - left behind by an update, or by a module that just had attachment indexing turned on - is worked
     * through gradually across repeated scheduled runs instead of all at once
     * @param int $limit the maximum number of attachment records to index in this call
     */
    public function indexUnindexedAttachments(int $limit): int
    {
        if (!$this->hasDateIndexedField()) {
            LoggerManager::getLogger()->warn(__CLASS__ . '::' . __FUNCTION__ . '() spiceattachments has no date_indexed field, nothing to do');
            return 0;
        }

        $enabledModules = array_keys(array_filter(
            SpiceFTSHandler::getInstance()->modules,
            fn(array $module) => !empty($module[self::INDEX_SETTING])
        ));

        if (empty($enabledModules)) return 0;

        $db = DBManagerFactory::getInstance();
        $modulesIn = implode("','", array_map([$db, 'quote'], $enabledModules));

        $unindexed = $db->limitQuery(
            "SELECT * FROM spiceattachments WHERE date_indexed IS NULL AND deleted = 0 AND file_mime_type <> 'folder' "
            . "AND filemd5 IS NOT NULL AND filemd5 <> '' AND bean_type IN ('$modulesIn') ORDER BY " . $this->getAttachmentDateField() . " ASC",
            0, $limit
        );

        $indexedCount = 0;

        while ($attachment = $db->fetchByAssoc($unindexed)) {
            $indexResponse = $this->indexAttachment([
                'id' => $attachment['id'],
                'bean_type' => $attachment['bean_type'],
                'bean_id' => $attachment['bean_id'],
                'filename' => $attachment['filename'],
                'filemd5' => $attachment['filemd5'],
                'filesize' => $attachment['filesize'],
                'file_mime_type' => $attachment['file_mime_type'],
                'text' => $attachment['text'],
                'display_name' => $attachment['display_name'],
                'category_ids' => $attachment['category_ids'],
                'external_id' => $attachment['external_id'],
                'folder_id' => $attachment['folder_id'],
                'user_id' => $attachment['user_id']
            ]);

            # left with date_indexed still NULL, so an attachment that fails is picked up again by the next run
            if (!$this->indexingSucceeded($indexResponse)) {
                LoggerManager::getLogger()->warn(__CLASS__ . '::' . __FUNCTION__ . "() attachment {$attachment['id']} ({$attachment['filename']}) could not be indexed, left for a later run");
                continue;
            }

            $this->setDateIndexed($attachment['id']);
            $indexedCount++;
        }

        return $indexedCount;
    }

    /**
     * true if the spiceattachments table dictionary holds the date_indexed field, which the scheduled indexer needs
     * to tell an unindexed record apart from one that carries no extractable content
     */
    private function hasDateIndexedField(): bool
    {
        $tableDefs = SpiceDictionary::getInstance()->getDefsByTableName('spiceattachments');

        return !empty($tableDefs['fields']['date_indexed']);
    }

    /**
     * returns the field the creation date of an attachment record is written to, the deprecated trdate while the
     * dictionary of the attachments table does not hold date_entered yet, used to work through a backlog oldest first
     */
    private function getAttachmentDateField(): string
    {
        $tableDefs = SpiceDictionary::getInstance()->getDefsByTableName('spiceattachments');

        return !empty($tableDefs['fields']['date_entered']) ? 'date_entered' : 'trdate';
    }

    /**
     * stamps an attachment record as indexed
     * @param string $attachmentId
     */
    private function setDateIndexed(string $attachmentId): void
    {
        DBManagerFactory::getInstance()->updateQuery('spiceattachments', ['id' => $attachmentId], ['date_indexed' => TimeDate::getInstance()->nowDb()]);
    }

    /**
     * returns the bean entries of the document of the file with the given md5 hash, null when the file is not
     * indexed yet
     * @param string $fileMd5
     */
    private function getIndexedBeans(string $fileMd5): ?array
    {
        $document = $this->getElasticHandler()->queryArray(
            'GET',
            $this->getIndexName() . '/_doc/' . $fileMd5,
            ['_source' => self::BEANS_INDEX_OBJECT]
        );

        if (empty($document['found'])) return null;

        return $document['_source'][self::BEANS_INDEX_OBJECT] ?? [];
    }

    /**
     * true if the file is already linked to the bean the entry belongs to
     * @param array $indexedBeans
     * @param array{bean_name: string, bean_id: string, filename: string} $beanEntry
     */
    private function isBeanIndexed(array $indexedBeans, array $beanEntry): bool
    {
        foreach ($indexedBeans as $indexedBean) {
            if ($this->matchesBeanEntry(
                $indexedBean,
                $beanEntry[self::BEAN_NAME_FIELD],
                $beanEntry[self::BEAN_ID_FIELD],
                $beanEntry[self::FILENAME_FIELD],
                $beanEntry[self::FOLDER_ID_FIELD]
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * returns the bean entries of the given ones with every entry belonging to the bean identified by module and id
     * removed, unchanged when none of them matches
     * @param array $indexedBeans
     * @param string $beanName
     * @param string $beanId
     */
    private function removeBeanEntry(array $indexedBeans, string $beanName, string $beanId): array
    {
        return array_values(array_filter(
            $indexedBeans,
            fn(array $indexedBean) => !$this->matchesBean($indexedBean, $beanName, $beanId)
        ));
    }

    /**
     * true if a bean entry of the nested beans object belongs to the given bean, by module and id alone — enough to
     * recognize the bean a removed spicebean-to-attachment connection belonged to
     * @param array $indexedBean
     * @param string $beanName
     * @param string $beanId
     */
    private function matchesBean(array $indexedBean, string $beanName, string $beanId): bool
    {
        return $indexedBean[self::BEAN_NAME_FIELD] == $beanName
            && $indexedBean[self::BEAN_ID_FIELD] == $beanId;
    }

    /**
     * true if a bean entry of the nested beans object identifies the same bean, filename and folder as given, which
     * is what makes an entry unique within the document, as the same file can be attached to the same bean more than
     * once under a different name or in a different folder
     * @param array $indexedBean
     * @param string $beanName
     * @param string $beanId
     * @param string $filename
     * @param string $folderId
     */
    private function matchesBeanEntry(array $indexedBean, string $beanName, string $beanId, string $filename, string $folderId): bool
    {
        return $indexedBean[self::BEAN_NAME_FIELD] == $beanName
            && $indexedBean[self::BEAN_ID_FIELD] == $beanId
            && $indexedBean[self::FILENAME_FIELD] == $filename
            && ($indexedBean[self::FOLDER_ID_FIELD] ?? '') == $folderId;
    }

    /**
     * writes the document of a file that is not indexed yet, sending the file content through the ingest pipeline
     * when text can be extracted from it, and its data alone otherwise
     * @param array $attachment
     * @param array $beans
     */
    private function createDocument(array $attachment, array $beans): array
    {
        $document = [
            self::ID_FIELD => $attachment['id'],
            self::FILEMD5_FIELD => $attachment['filemd5'],
            self::FILENAME_FIELD => $attachment['filename'] ?? '',
            self::FILESIZE_FIELD => (int)$attachment['filesize'],
            self::FILE_MIME_TYPE_FIELD => $attachment['file_mime_type'] ?? '',
            self::TEXT_FIELD => $attachment['text'] ?? '',
            self::DISPLAY_NAME_FIELD => $attachment['display_name'] ?? '',
            self::CATEGORY_IDS_FIELD => $attachment['category_ids'] ?? '',
            self::EXTERNAL_ID_FIELD => $attachment['external_id'] ?? '',
            self::BEANS_INDEX_OBJECT => $beans
        ];

        $content = $this->isExtractable($attachment) ? $this->getFileContent($attachment) : null;

        if ($content !== null) {
            $document[self::FILE_CONTENT_FIELD] = $content;
        }

        # the pipeline is named on the request itself, so the extraction does not depend on the default pipeline
        # setting of an index that was created by an earlier version
        return $this->getElasticHandler()->queryArray('POST', $this->getIndexName() . '/_doc/' . $attachment['filemd5'], ['pipeline' => $this->getElasticHandler()->attachmentPipeline['name']], $document);
    }

    /**
     * writes the bean entries of an already indexed file, leaving the extracted file content untouched
     * @param string $fileMd5
     * @param array $beans
     */
    private function updateIndexedBeans(string $fileMd5, array $beans): array
    {
        return $this->getElasticHandler()->queryArray('POST', $this->getIndexName() . '/_update/' . $fileMd5, [], [
            'doc' => [self::BEANS_INDEX_OBJECT => $beans]
        ]);
    }

    /**
     * deletes the document of one file, with its extracted content, from the separate attachments index and returns
     * the elastic response
     * @param string $fileMd5
     */
    private function deleteDocument(string $fileMd5): array
    {
        return $this->getElasticHandler()->queryArray('DELETE', $this->getIndexName() . '/_doc/' . $fileMd5);
    }

    /**
     * returns the entry of the nested beans object for the bean the attachment belongs to, holding its module, its id,
     * the name the file is attached under, the folder it is filed in, the user that attached it and the acl object
     * of the bean
     * @param array{bean_type: string, bean_id: string, filename: string, folder_id: string, user_id: string} $attachment
     */
    private function getBeanEntry(array $attachment): array
    {
        $bean = BeanFactory::getBean($attachment['bean_type'], $attachment['bean_id']);

        return [
            self::BEAN_NAME_FIELD => $attachment['bean_type'],
            self::BEAN_ID_FIELD => $attachment['bean_id'],
            self::FOLDER_ID_FIELD => $attachment['folder_id'] ?? '',
            self::USER_ID_FIELD => $attachment['user_id'] ?? '',
            self::FILENAME_FIELD => $attachment['filename'] ?? '',
            SpiceFTSACLHandler::ACL_INDEX_OBJECT => $bean ? $this->getAclObject($bean) : []
        ];
    }

    /**
     * returns the acl object of a bean the file is attached to, as it is written into its entry of the nested beans
     * object
     * @param SpiceBean $bean
     */
    public function getAclObject(SpiceBean $bean): array
    {
        $indexFields = SpiceFTSACLHandler::getIndexFields($bean);
        $aclObject = $indexFields[SpiceFTSACLHandler::ACL_INDEX_OBJECT] ?? [];

        # acl fields the module does not know about are computed by the acl implementation and stay next to the rest
        unset($indexFields[SpiceFTSACLHandler::ACL_INDEX_OBJECT]);

        return array_merge($aclObject, $indexFields);
    }

    /**
     * true if the attachment is small enough and of a mime type text can be extracted from, so its file is worth
     * sending through the ingest pipeline
     * @param array{filename: string, filesize: int, file_mime_type: string} $attachment
     */
    private function isExtractable(array $attachment): bool
    {
        if ((int)$attachment['filesize'] > $this->getMaxFileSize()) return false;

        return $this->isExtractableMimeType($attachment['file_mime_type'] ?? '');
    }

    /**
     * true if text can be extracted from the given mime type
     * @param string $mimeType
     */
    private function isExtractableMimeType(string $mimeType): bool
    {
        $mimeType = strtolower($mimeType);

        if (empty($mimeType)) return false;

        if (in_array($mimeType, self::SKIPPED_MIME_TYPES)) return false;

        foreach (self::SKIPPED_MIME_PREFIXES as $skippedPrefix) {
            if (strpos($mimeType, $skippedPrefix) === 0) return false;
        }

        return true;
    }

    /**
     * returns the base64 encoded content of an attachment, null when the file is missing or unreadable
     * @param array{id: string, filemd5: string, filename: string} $attachment
     */
    private function getFileContent(array $attachment): ?string
    {
        $filePath = StreamFactory::getPathPrefix('upload') . (!empty($attachment['filemd5']) ? $attachment['filemd5'] : $attachment['id']);

        if (!file_exists($filePath)) {
            LoggerManager::getLogger()->warn(__CLASS__ . '::' . __FUNCTION__ . "() attachment file {$attachment['filename']} not found, not indexed");
            return null;
        }

        $content = file_get_contents($filePath);

        return $content === false ? null : base64_encode($content);
    }

    /**
     * searches the files attached to one bean by a searchterm and returns the md5 hash and the matching text
     * passages per hit, empty when nothing is indexed yet
     * @param string $searchTerm
     * @param string $beanModule
     * @param string $beanId
     * @param string $folderId narrows the files down to the ones filed in one folder when given
     */
    public function searchAttachments(string $searchTerm, string $beanModule, string $beanId, string $folderId = ''): array
    {
        if (empty($searchTerm) || !$this->indexExists()) return ['total' => 0, 'files' => []];

        $response = $this->getElasticHandler()->queryArray('POST', $this->getIndexName() . '/_search', [], [
            '_source' => [self::FILEMD5_FIELD],
            'query' => [
                'bool' => [
                    'must' => [$this->getSearchQuery($searchTerm)],
                    'filter' => [$this->getBeanFilter($beanModule, $beanId, $folderId)]
                ]
            ],
            'highlight' => ['fields' => array_fill_keys(self::SEARCH_FIELDS, new stdClass())]
        ]);

        $files = [];
        foreach ($response['hits']['hits'] ?? [] as $hit) {
            $files[] = [
                self::FILEMD5_FIELD => $hit['_source'][self::FILEMD5_FIELD] ?? $hit['_id'],
                'highlight' => $hit['highlight'] ?? []
            ];
        }

        return ['total' => $response['hits']['total']['value'] ?? 0, 'files' => $files];
    }

    /**
     * searches the files attached to any record of a module by a searchterm and returns the ids of the records the
     * matching files are attached to, empty when nothing is indexed yet
     * @param string $searchTerm
     * @param string $beanModule
     */
    public function searchAttachmentsForModule(string $searchTerm, string $beanModule): array
    {
        if (empty($searchTerm) || !$this->indexExists()) return ['total' => 0, 'beanids' => []];

        $maxHits = $this->getMaxSearchHits();

        $response = $this->getElasticHandler()->queryArray('POST', $this->getIndexName() . '/_search', [], [
            '_source' => [self::BEANS_INDEX_OBJECT . '.' . self::BEAN_NAME_FIELD, self::BEANS_INDEX_OBJECT . '.' . self::BEAN_ID_FIELD],
            'size' => $maxHits,
            'query' => [
                'bool' => [
                    'must' => [$this->getSearchQuery($searchTerm)],
                    'filter' => [$this->getBeanFilter($beanModule)]
                ]
            ]
        ]);

        $total = $response['hits']['total']['value'] ?? 0;

        if ($total > $maxHits) {
            LoggerManager::getLogger()->warn(__CLASS__ . '::' . __FUNCTION__ . "() $total files matched in $beanModule, only the first $maxHits are considered");
        }

        return ['total' => $total, 'beanids' => $this->getBeanIds($response, $beanModule)];
    }

    /**
     * returns the ids of the beans of one module the files of a search response are attached to, without duplicates
     * @param array $response
     * @param string $beanModule
     */
    private function getBeanIds(array $response, string $beanModule): array
    {
        $beanIds = [];

        foreach ($response['hits']['hits'] ?? [] as $hit) {
            foreach ($hit['_source'][self::BEANS_INDEX_OBJECT] ?? [] as $beanEntry) {
                # the same file hangs off other modules as well, whose entries the source filter keeps
                if (($beanEntry[self::BEAN_NAME_FIELD] ?? '') != $beanModule) continue;

                $beanIds[$beanEntry[self::BEAN_ID_FIELD]] = true;
            }
        }

        return array_keys($beanIds);
    }

    /**
     * returns the query clause matching a searchterm against the fields of the document and against the name the
     * file is attached under, which sits in the nested beans object, parsed so the search language of the bean
     * search applies here as well
     * @param string $searchTerm
     */
    public function getSearchQuery(string $searchTerm): array
    {
        $parser = new SpiceFTSSearchtermParser();

        return [
            'bool' => [
                'should' => [
                    $parser->parse($searchTerm, self::SEARCH_INDEX_SETTINGS, $this->getSearchProperties()),
                    [
                        'nested' => [
                            'path' => self::BEANS_INDEX_OBJECT,
                            'query' => $parser->parse($searchTerm, self::SEARCH_INDEX_SETTINGS, $this->getBeanSearchProperties())
                        ]
                    ]
                ],
                'minimum_should_match' => 1
            ]
        ];
    }

    /**
     * returns the searchable fields of the document as the index properties the searchterm parser expects
     */
    private function getSearchProperties(): array
    {
        return array_map(fn(string $field) => $this->getSearchProperty($field), self::SEARCH_FIELDS);
    }

    /**
     * returns the name the file is attached under as the index property the searchterm parser expects
     */
    private function getBeanSearchProperties(): array
    {
        return [$this->getSearchProperty(self::BEANS_INDEX_OBJECT . '.' . self::FILENAME_FIELD)];
    }

    /**
     * returns one searchable field as the index property the searchterm parser expects
     *
     * the parser addresses a quoted term by the fieldname rather than by the indexfieldname, so both carry the full
     * path, and the keyword indextype keeps it off a raw sub field this index does not map, a wildcard is what
     * matches part of a value here
     *
     * @param string $field
     */
    private function getSearchProperty(string $field): array
    {
        return [
            'fieldname' => $field,
            'indexfieldname' => $field,
            'indextype' => 'keyword',
            'search' => true
        ];
    }

    /**
     * returns the filter clause narrowing the files down to the ones attached to a module, or to one single bean of
     * it, applying the access control the acl implementation contributes for the module on the acl object of the
     * bean entry
     * @param string $beanModule
     * @param string $beanId narrows the files down to the ones of one record when given
     * @param string $folderId narrows the files down to the ones filed in one folder of the record when given
     */
    public function getBeanFilter(string $beanModule, string $beanId = '', string $folderId = ''): array
    {
        $beanQuery = [
            'bool' => [
                'must' => [
                    ['term' => [self::BEANS_INDEX_OBJECT . '.' . self::BEAN_NAME_FIELD => $beanModule]]
                ]
            ]
        ];

        if (!empty($beanId)) {
            $beanQuery['bool']['must'][] = ['term' => [self::BEANS_INDEX_OBJECT . '.' . self::BEAN_ID_FIELD => $beanId]];
        }

        if (!empty($folderId)) {
            $beanQuery['bool']['must'][] = ['term' => [self::BEANS_INDEX_OBJECT . '.' . self::FOLDER_ID_FIELD => $folderId]];
        }

        # the acl fields of the bean sit in the same nested entry, so they are filtered inside the same nested query
        foreach (SpiceFTSACLHandler::getNestedQueryFilters($beanModule, self::BEANS_INDEX_OBJECT) as $occurrence => $clauses) {
            $beanQuery['bool']['filter']['bool'][$occurrence] = $clauses;
        }

        return [
            'nested' => [
                'path' => self::BEANS_INDEX_OBJECT,
                'query' => $beanQuery
            ]
        ];
    }

    /**
     * returns the configured maximum number of files a module wide search returns
     */
    private function getMaxSearchHits(): int
    {
        return (int)SpiceConfig::getInstance()->get('fts.attachments_max_search_hits', self::DEFAULT_MAX_SEARCH_HITS);
    }

    /**
     * returns the configured maximum size in bytes of a single indexed file
     */
    private function getMaxFileSize(): int
    {
        return (int)SpiceConfig::getInstance()->get('fts.attachments_max_filesize', self::DEFAULT_MAX_FILESIZE);
    }

    /**
     * returns the configured number of unindexed attachments the scheduler indexes in one run, capping the work a
     * single run does so a large backlog left behind by an update or a newly enabled module is worked through
     * gradually across scheduled runs rather than all at once
     */
    public function getIndexingBatchSize(): int
    {
        return (int)(SpiceConfig::getInstance()->config['fts']['attachmentsbulkcommitsize'] ?: self::DEFAULT_INDEXING_BATCH_SIZE);
    }
}

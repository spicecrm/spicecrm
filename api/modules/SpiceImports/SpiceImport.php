<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceImports;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\UnprocessableContentException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

class SpiceImport extends SpiceBean
{
    var $objectimport;

    const IMPORT_TASKS_DIRECTORY = 'importtasks';

    /**
     * @param $params
     * @return array
     * @throws BadRequestException
     */
    public static function getFilePreview($params)
    {
        $delimiter = ",";
        switch ($params['separator']) {
            case 'comma':
                $delimiter = ",";
                break;
            case 'semicolon':
                $delimiter = ";";
                break;
            case 'endofline':
                $delimiter = "\\n";
                break;
        }

        $enclosure = chr(8);
        switch ($params['enclosure']) {
            case 'single':
                $enclosure = "'";
                break;
            case 'double':
                $enclosure = '"';
                break;
        }

        $row = 0;
        $fileData = [];
        $fileHeader = [];

        $maxRows = (isset(SpiceConfig::getInstance()->config['import_max_records_per_file']) ? SpiceConfig::getInstance()->config['import_max_records_per_file'] : 200);


        if (($handle = fopen(StreamFactory::getPathPrefix('upload') . $params['file_md5'], "r")) !== FALSE) {
            $fileHeader = fgetcsv($handle, 0, $delimiter, $enclosure, '');
            $fileHeader = array_map(function ($item) {
                return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1') : $item;
            }, $fileHeader);

            if (!is_array($fileHeader) || count($fileHeader) < 1) {
                throw new BadRequestException('separator or enclosure settings do not match the file settings');
            }

            while (($data = fgetcsv($handle, 0, $delimiter, $enclosure, '')) !== FALSE) {
                if ([null] !== $data) {
                    if ($row < 2) {
                        $fileData[] = array_map(function ($item) {
                            return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8') : $item;
                        }, $data);
                    }
                    $row++;
                }
            }
            fclose($handle);
        }

        $attachments = [
            'fileHeader' => $fileHeader,
            'fileData' => $fileData,
            'fileRows' => $row,
            'fileTooBig' => $row > $maxRows
        ];

        return $attachments;
    }

    /**
     * @param $filemd5
     * @return string[]
     */
    public function deleteImportFile($filemd5)
    {
        if (!unlink(StreamFactory::getPathPrefix('upload') . $filemd5)) {
            return ['status' => 'File cant be deleted'];
        } else {
            return ['status' => 'succeed'];
        }
    }

    /**
     * overrides parent class
     * @param $id
     * @return bool
     * @throws \Exception
     */
    public function mark_deleted($id)
    {
        $db = DBManagerFactory::getInstance();

        $filemd5 = $this->file_md5;

        $beanList = $this->get_list("", " file_md5 = " . $db->quoted($filemd5) . " ");

        if (count($beanList['list']) == 1)
            $this->deleteImportFile($filemd5);

        parent::mark_deleted($id);

        $query = $db->query("DELETE FROM spiceimportlogs WHERE import_id = " . $db->quoted($id));
        if (!$query)
            return false;

        return true;

    }

    public function getSavedImports($module)
    {
        $db = DBManagerFactory::getInstance();
        $imports = [];
        $savedImports = $db->query("SELECT * FROM spiceimporttemplates WHERE module = " . $db->quoted($module) . " ORDER BY name");
        while ($savedImport = $db->fetchByAssoc($savedImports)) {
            $savedImport['mappings'] = json_decode(str_replace(["\r", "\n", "&#039;"], ['', '', '"'], html_entity_decode($savedImport['mappings'], ENT_QUOTES)), true) ?: [];
            $savedImport['fixed'] = json_decode(str_replace(["\r", "\n", "&#039;"], ['', '', '"'], html_entity_decode($savedImport['fixed'], ENT_QUOTES)), true) ?: [];
            $savedImport['checks'] = json_decode(str_replace(["\r", "\n", "&#039;"], ['', '', '"'], html_entity_decode($savedImport['checks'], ENT_QUOTES)), true) ?: [];

            $imports[] = $savedImport;
        }

        return $imports;
    }

    /**
     * @param $data
     * @return array|string[]
     * @throws \Exception
     */
    public function saveFromImport($data)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $this->data = json_encode($data);
        $this->objectimport = (object)$data;
        $this->module = $this->objectimport->module;
        $this->csv_enclosure = $this->objectimport->enclosure;
        $this->csv_delimiter = $this->objectimport->separator;
        $this->import_action = $this->objectimport->importAction;
        $this->method = $this->objectimport->selectedMethod;
        $this->name = $this->objectimport->module . "_" . gmdate('Y-m-d H:i:s');
        $this->assigned_user_id = $current_user->id;

        $this->file_name = $data['file']['file_name'];
        $this->file_md5 = $data['file']['file_md5'];
        $this->file_mime_type = $data['file']['file_mime_type'];

        $this->rows_total = $this->getRowCount();

        $this->status = 'q';

        // save the bean
        $id = parent::save();

        // if we have a status to process
        if (!$this->objectimport->fileTooBig) {
            $this->process();
        }

        return $id;
    }

    /**
     * gets the first row in the file and processes it as a header
     * @param $delimiter
     * @param $enclosure
     * @return array|string[]
     */
    public function getFileHeader($delimiter, $enclosure){
        if (($handle = fopen(StreamFactory::getPathPrefix('upload') . $this->file_md5, "r")) !== FALSE) {
            $fileHeader = fgetcsv($handle, 1000, $delimiter, $enclosure, '');
            $fileHeader = array_map(function ($item) {
                return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1') : $item;
            }, $fileHeader);
            fclose($handle);
        }
        return $fileHeader;
    }

    /**
     * return classmethod for import
     * @return mixed
     */
    public function getObjectImportSelectedMethod(){
        return $this->objectimport->selectedMethod;
    }

    /**
     * processes the data row by row in the csv file
     * pointer is used to show locations in file for dividing the processing into smaller pieces
     * specifiv method of processing can be defined
     * @return array
     * @throws \Exception
     */
    public function process()
    {
        $error = false;
        $list = [];
        if (is_null($this->objectimport)) $this->objectimport = json_decode($this->data);
        $classMethod = SpiceUtils::loadExecutionClassMethod($this->getObjectImportSelectedMethod());
        $maxRows = (isset(SpiceConfig::getInstance()->config['import_max_records_per_file']) ? SpiceConfig::getInstance()->config['import_max_records_per_file'] : 200);
        /**
         * get the pointer for the end of the file
         * get the file header
         * set the limit for the file
         */
        $fileHeader = $this->getFileHeader($this->delimiter(),$this->enclosure());
        //set limit for rows amount to process in one batch
        $limit = $maxRows;
        if (($handle = fopen(StreamFactory::getPathPrefix('upload') . $this->file_md5, "r")) !== FALSE) {

            // find if the pointer has been set otherwise set it to 0
            if(!$this->rows_imported) $this->rows_imported = 1;

            //count rows for the limit
            $processedRowsCount = 0;
            $bucketRowsCount = 0;

            while ($row = fgetcsv($handle, 0, $this->delimiter(),$this->enclosure(),'')) {

                $processedRowsCount++;

                //skip the first row (header row) or empty row and set the pointer to the first data row
                if ($processedRowsCount < $this->rows_imported + 1){
                    continue;
                }

                $bucketRowsCount++;
                $this->rows_imported++;

                // increase row count

                $row = array_map(function ($item) {
                    return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1') : $item;
                }, $row);

                $retrieve = [];
                if (empty($classMethod)) {
                    foreach ($this->objectimport->checkFields as $check_field)
                        $retrieve[$check_field['moduleField']] = $row[array_search($check_field['mappedField'], $fileHeader)];
                }
                $newBean = BeanFactory::getBean($this->module);

                try {
                    switch ($this->import_action) {
                    case 'update':
                        if (!empty($classMethod)) {
                            $result = $classMethod->class->{$classMethod->method}($row, $fileHeader, $this->objectimport, $list, $this->rows_imported);
                            $this->addLogEntry($result['msg'], $row, ($result['data'] ?? null));
                        } else {
                            $this->updateExistingRecord($fileHeader, $newBean, $row, $retrieve, $error, $list);
                        }
                        break;
                    case 'new':
                        if (!empty($classMethod)) {
                            $result = $classMethod->class->{$classMethod->method}($row, $fileHeader, $this->objectimport, $list, $this->rows_imported);
                            $this->addLogEntry($result['msg'], $row, ($result['data'] ?? null));
                        } else {
                            $this->createNewRecord($newBean, $row, $fileHeader, $error, $list);
                        }
                        break;
                    }
                } catch (DatabaseException $exception) {
                    $errorCode = $exception->getErrorCode() ?: $exception->getCode();
                    $message = 'Import failed in row ' . $this->rows_imported . '. The record could not be saved. Please check the values in this row.';
                    throw (new UnprocessableContentException($message, $errorCode))->setLogMessage($exception->getMessageToLog());
                }

                // reset the pointer after the rowcount reaches its limit
                if ($bucketRowsCount >= $limit) {
                    break;
                }
            }

            // close the file handle
            fclose($handle);

            // set the status to processing or imported
            $this->status = $processedRowsCount >= $this->rows_total ? 'i' : 'p';

            // check if we have an error
            if ($error && $this->status != 'i') $this->status = 'e';

            $this->save();

        } else {

            $sql = "INSERT INTO spiceimportlogs (id, import_id, msg, data) VALUES (".$this->db->getGuidSQL().", '" . $this->id . "', 'Cant open file', 'upload://" . $this->objectimport->fileId . "')";
            $this->db->query($sql);
            throw (new UnprocessableContentException('The import file could not be opened.'))
                ->setLogMessage('Cannot open import file upload://' . $this->objectimport->fileId);
        }

        return ['status' => 'imported', 'list' => $list, 'import_id' => $this->id];
    }

    /**
     * tells if the field is a database column of the bean, so it can be used in the duplicate check
     * @param SpiceBean $bean
     * @param string|null $fieldName
     * @return bool
     */
    private function isImportDbField(SpiceBean $bean, ?string $fieldName): bool
    {
        if (empty($fieldName) || !isset($bean->field_defs[$fieldName])) return false;
        $source = $bean->field_defs[$fieldName]['source'] ?? '';
        return empty($source) || $source === 'db';
    }

    /**
     * creates a new record from import row
     * @param $newBean
     * @param $row
     * @param $fileHeader
     * @param $error
     * @param $list
     * @return void
     */
    public function createNewRecord($newBean, $row, $fileHeader, &$error, &$list)
    {
        $checkExistingKeys = [];
        $existingId = false;
        $newGuidSQL = $this->db->getGuidSQL();

        if ($this->objectimport->idFieldAction == 'have' && $this->isImportDbField($newBean, $this->objectimport->idField)) {
            $id = $row[array_search($this->objectimport->idField, $fileHeader)];
            $checkExistingKeys[] = "{$this->objectimport->idField} = " . $this->db->quoted($id);
        }

        if ($this->objectimport->importDuplicateAction == 'reject_existing') {
            [$headerField, $beanField] = explode('::', $this->objectimport->rejectExistingKey);
            $keyIndex = array_search($headerField, $fileHeader);
            if ($this->isImportDbField($newBean, $beanField)) {
                $checkExistingKeys[] = "$beanField = " . $this->db->quoted($row[$keyIndex]);
            }
        }
        if (!empty($checkExistingKeys)){
            $where = implode(' OR ', $checkExistingKeys);
            $existingId = $this->db->getOne("SELECT id FROM $newBean->_tablename WHERE $where");
        }

        if (!$existingId) {

            foreach ($row as $idx => $col) {

                if (isset($this->objectimport->fileMapping[$fileHeader[$idx]])) {
                    $newBean->{$this->objectimport->fileMapping[$fileHeader[$idx]]} = $col;

                    if ($this->objectimport->idFieldAction == 'have' &&
                        $this->objectimport->idField == $this->objectimport->fileMapping[$fileHeader[$idx]]) {

                        $newBean->new_with_id = true;
                        $newBean->id = $col;
                    }
                }
            }

            foreach ($this->objectimport->fixedFields as $field) {
                $newBean->{$field['field']} = $this->objectimport->fixedFieldsValues[$field['field']];
            }

            $newBeanId = $newBean->save();
            // file_put_contents('import.log', __FUNCTION__.' '.__LINE__.' '.print_r($newBeanId, true)."\n", FILE_APPEND);
            $assignedUser = BeanFactory::getBean('Users', $newBean->assigned_user_id);
            $notify = boolval(!$assignedUser ? false : $assignedUser->receive_notifications);
            // $newBean->save($notify);
            $list[] = ['status' => 'imported', 'recordId' => $newBeanId, 'data' => [$row[0], $row[1], $row[2], $row[3]]];

            if ($this->objectimport->importDuplicateAction == 'log') {
                $dupRecs = $newBean->checkForDuplicates();

                if (count($dupRecs) > 0) {
                    $error = true;
                    $newBeanId = $newBean->save();
                    LoggerManager::getLogger()->debug('SpiceImports saved id ' . $newBeanId);
                    //$sql = "INSERT INTO spiceimportlogs (id, import_id, msg, data) VALUES ({$newGuidSQL}, '{$this->id}', 'Duplicate Entry', '" . implode('";"', $row) . "')";
                    $list[] = ['status' => 'Duplicate Entry', 'data' => [$row[0], $row[1], $row[2], $row[3]]];
                    $this->addLogEntry('Duplicate Entry',$row, $newBean);
                    //$this->db->query($sql);
                    return;
                }
            }
            $this->addLogEntry('Record Created',$row, $newBean);
            //$this->db->query("INSERT INTO spiceimportlogs (id, import_id, reference_id, reference_summary, msg, data) VALUES ({$newGuidSQL}, '{$this->id}', '{$newBean->id}', '".$newBean->get_summary_text()."', 'Record Created', '" . implode('";"', $row) . "')");
        } else {
            $this->addLogEntry('Record Exists',$row, $newBean);
            //$sql = "INSERT INTO spiceimportlogs (id, import_id, msg, data) VALUES ({$newGuidSQL}, '{$this->id}', 'Record Exists', '" . implode('";"', $row) . "')";
            $error = true;
            $list[] = ['status' => 'Record Exists', 'data' => [$row[0], $row[1], $row[2], $row[3]]];
            //$this->db->query($sql);
        }
    }

    /***
     * updates an existing record from import row
     * @param $fileHeader
     * @param $newBean
     * @param $row
     * @param $retrieve
     * @param $error
     * @param $list
     * @return void
     */
    public function updateExistingRecord($fileHeader, $newBean, $row, $retrieve, &$error, &$list)
    {
        $newBean->retrieve_by_string_fields($retrieve);
        $newGuidSQL = $this->db->getGuidSQL();

        if (!empty($newBean->id)) {
            foreach ($row as $idx => $col) {
                if (!empty($this->objectimport->fileMapping[$fileHeader[$idx]]))
                    $newBean->{$this->objectimport->fileMapping[$fileHeader[$idx]]} = $col;
            }

            foreach ($this->objectimport->fixedFields as $field)
                $newBean->{$field['field']} = $this->objectimport->fixedFieldsValues[$field['field']];

            $assignedUser = BeanFactory::getBean('Users', $newBean->assigned_user_id, ['relationships' => false]);
            $notify = boolval(!$assignedUser ? false : $assignedUser->receive_notifications);
            $newBeanId = $newBean->save($notify);
            LoggerManager::getLogger()->debug('SpiceImports saved id ' . $newBeanId);
            $list[] = ['status' => 'updated', 'recordId' => $newBeanId, 'data' => [$row[0], $row[1], $row[2], $row[3]]];
            $this->addLogEntry('Record Updated',$row, $newBean);
            // $this->db->query("INSERT INTO spiceimportlogs (id, import_id, reference_id, reference_summary, msg, data) VALUES ({$newGuidSQL}, '{$this->id}', '{$newBean->id}', '".$newBean->get_summary_text()."', 'Record Updated', '" . implode('";"', $row) . "')");
        } else {
            $this->addLogEntry('No Entries',$row);
            //$sql = "INSERT INTO spiceimportlogs (id, import_id, msg, data) VALUES ({$newGuidSQL}, '{$this->id}','No Entries'" . implode('";"', $row) . "')";
            $error = true;
            $list[] = ['status' => 'No Entries', 'data' => [$row[0], $row[1], $row[2], $row[3]]];
            //$this->db->query($sql);
        }
    }

    /**
     * Persists a reusable import mapping template.
     *
     * @param array $data
     * @return void
     * @throws DatabaseException
     */
    public function saveTemplate(array $data)
    {
        $spiceImportTemplates = BeanFactory::newBean("SpiceImportTemplates");
        if (!$spiceImportTemplates) {
            throw new DatabaseException('Unable to create import template.');
        }

        $spiceImportTemplates->name = $data['templateName'];
        $spiceImportTemplates->module = $data['module'];
        $spiceImportTemplates->mappings = json_encode($data['fileMapping']);
        $spiceImportTemplates->fixed = json_encode($data['fixedFields']);
        if ($data['importAction'] == 'update')
            $spiceImportTemplates->checks = json_encode($data['checkFields']);

        if (!$spiceImportTemplates->save()) {
            throw new DatabaseException('Unable to save import template.');
        }
    }

    private function addLogEntry($msg, $row, $newBean = null){
        $newGuidSQL = $this->db->getGuidSQL();
        $date = TimeDate::getInstance()->nowDb();
        $this->db->query("INSERT INTO spiceimportlogs (id, date_entered, rowpointer, import_id, reference_id, reference_type, reference_summary, msg, data) VALUES ({$newGuidSQL}, '{$date}', " . (int) $this->rows_imported . ", " . $this->db->quoted($this->id) . ", " . $this->db->quoted($newBean->id ?? '') . ", " . $this->db->quoted($newBean ? $newBean->_module : '') . ", " . $this->db->quoted($newBean ? $newBean->get_summary_text() : '') . ", " . $this->db->quoted($msg) . ", '" . $this->db->quote('"' . implode('";"', $row) . '"') . "')");
    }

    private function delimiter(){
        switch($this->csv_delimiter){
            case 'semicolon':
                return ';';
            case 'comma':
                return ',';
            case 'endofline':
                return "/n/r";
            default:
                return ',';
        }
    }

    private function enclosure(){
        switch($this->csv_enclosure){
            case 'single':
                return "'";
            case 'double':
                return '"';
            default:
                return chr(8);
        }
    }

    private function getRowCount(){
        $row = 0;
        if (($handle = fopen(StreamFactory::getPathPrefix('upload') . $this->file_md5, "r")) !== FALSE) {
            $fileHeader = fgetcsv($handle, 0, $this->delimiter(), $this->enclosure(), '');
            $fileHeader = array_map(function ($item) {
                return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1') : $item;
            }, $fileHeader);

            if (!is_array($fileHeader) || count($fileHeader) < 1) {
                throw new BadRequestException('separator or enclosure settings do not match the file settings');
            }

            while (($data = fgetcsv($handle, 0, $this->delimiter(), $this->enclosure(), '')) !== FALSE) {
                if ([null] !== $data) {
                    if ($row < 2) {
                        $fileData[] = array_map(function ($item) {
                            return !mb_detect_encoding($item, 'utf-8', true) ? mb_convert_encoding($item, 'UTF-8') : $item;
                        }, $data);
                    }
                    $row++;
                }
            }
            fclose($handle);
        }
        return $row;
    }

}


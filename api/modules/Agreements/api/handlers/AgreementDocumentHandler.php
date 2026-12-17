<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Agreements\api\handlers;

use SpiceCRM\extensions\modules\DocumentRevisions\DocumentRevision;
use SpiceCRM\extensions\modules\Documents\Document;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TXControlEditor\TXControlHandler;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\modules\Agreements\Agreement;

/**
 * renders the released Word revision of a Document personalized with the parent of an Agreement and attaches the result as PDF to the Agreement
 */
class AgreementDocumentHandler
{
    /**
     * the revision status of the revision that is currently in force
     */
    const REVISION_STATUS_RELEASED = 'r';

    /**
     * the editor type of a revision that holds a Word document
     */
    const EDITOR_TYPE_DOCX = 'docx';

    /**
     * renders the template document with the parent bean of the agreement and attaches the PDF to the agreement
     *
     * @param string $agreementId
     * @param string $documentId
     * @return array{id: string, filename: string, filesize: int, file_mime_type: string, filemd5: string}
     * @throws NotFoundException
     * @throws BadRequestException
     * @throws Exception
     */
    public function createPdfFromTemplate(string $agreementId, string $documentId): array
    {
        /** @var Agreement $agreement */
        $agreement = BeanFactory::getBean('Agreements', $agreementId);
        if (!$agreement) {
            throw new NotFoundException('Agreement not found');
        }

        /** @var Document $document */
        $document = BeanFactory::getBean('Documents', $documentId);
        if (!$document) {
            throw new NotFoundException('Document not found');
        }

        $parentBean = $this->getParentBean($agreement);
        $docxContent = $this->getReleasedDocxContent($document);
        $pdfContent = $this->renderPdf($docxContent, $parentBean);

        $attachments = SpiceAttachments::saveAttachmentHashFiles('Agreements', $agreement->id, [
            'file' => $pdfContent,
            'filename' => $this->getPdfFileName($agreement, $document),
            'filemimetype' => 'application/pdf',
        ]);

        return $attachments[0];
    }

    /**
     * returns the bean the agreement belongs to, which the merge fields of the template are filled from
     *
     * @param Agreement $agreement
     * @return SpiceBean
     * @throws BadRequestException
     */
    private function getParentBean(Agreement $agreement): SpiceBean
    {
        $parentBean = !empty($agreement->parent_type) && !empty($agreement->parent_id)
            ? BeanFactory::getBean($agreement->parent_type, $agreement->parent_id)
            : null;

        if (!$parentBean) {
            throw (new BadRequestException('The agreement has no parent record'))->setLbl('MSG_AGREEMENT_NO_PARENT');
        }

        return $parentBean;
    }

    /**
     * returns the base64 encoded Word file of the released revision of the document
     *
     * @param Document $document
     * @return string
     * @throws BadRequestException
     */
    private function getReleasedDocxContent(Document $document): string
    {
        /** @var DocumentRevision $revision */
        $revision = BeanFactory::getBean('DocumentRevisions')->retrieve_by_string_fields([
            'document_id' => $document->id,
            'documentrevisionstatus' => self::REVISION_STATUS_RELEASED,
        ]);

        if (!$revision || $revision->editor_type != self::EDITOR_TYPE_DOCX || empty($revision->file_md5)) {
            throw (new BadRequestException('The document has no released Word revision'))->setLbl('MSG_AGREEMENT_TEMPLATE_NO_DOCX');
        }

        $filePath = StreamFactory::getPathPrefix('upload') . $revision->file_md5;
        if (!file_exists($filePath)) {
            throw (new BadRequestException('The file of the released revision is missing'))->setLbl('MSG_AGREEMENT_TEMPLATE_NO_DOCX');
        }

        return base64_encode(file_get_contents($filePath));
    }

    /**
     * fills the merge fields of the Word document with the given bean and returns the base64 encoded PDF
     *
     * @param string $docxContent base64 encoded Word document
     * @param SpiceBean $bean
     * @return string
     * @throws BadRequestException
     * @throws Exception
     */
    private function renderPdf(string $docxContent, SpiceBean $bean): string
    {
        $editorConfig = SpiceConfig::getInstance()->get('DocXEditor', []);
        if (empty($editorConfig['clientId'])) {
            throw (new BadRequestException('The DocX editor is not configured'))->setLbl('MSG_DOCX_EDITOR_NOT_CONFIGURED');
        }

        return TXControlHandler::getInstance()->parse($docxContent, 'PDF', $bean);
    }

    /**
     * builds the file name of the generated PDF from the agreement and the template name
     *
     * @param Agreement $agreement
     * @param Document $document
     * @return string
     */
    private function getPdfFileName(Agreement $agreement, Document $document): string
    {
        return trim($agreement->name . ' - ' . $document->name, ' -') . '.pdf';
    }
}

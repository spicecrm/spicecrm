<?php

namespace SpiceCRM\modules\Mailboxes\Handlers;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use SpiceCRM\includes\utils\SpiceUtils;
use Symfony\Component\Mime\Email as MimeEmail;
use Symfony\Component\Mime\Part\DataPart;

trait SymfonyInlineImagesTrait
{
    private function handleSymfonyInlineImages(MimeEmail $message): MimeEmail
    {
        $images = $this->findSymfonyInlineImages($message);

        /** @var DOMElement $image */
        foreach ($images as $image) {
            $cid = $this->generateSymfonyInlineImage($message, $image);
            $this->replaceSymfonyInlineImage($message, $cid);
        }

        return $message;
    }

    /**
     * Generates an inline image object and returns its CID.
     *
     * @param MimeEmail $message
     * @param DOMElement $image
     * @return string
     */
    private function generateSymfonyInlineImage(MimeEmail $message, DOMElement $image): string
    {
        $imageData = $image->getAttribute('src');
        $imageArray = explode(',' , $imageData);

        // get the image type
        $matches = [];
        $matched = preg_match('/image\/(.*);/', $imageArray[0], $matches);

        $extension = $matched === 1 ? $matches[1] : 'png';

        $inlineImage = (new DataPart(
            base64_decode($imageArray[1]),
            SpiceUtils::createGuid() . '.' . $extension,
            'image/' . $extension
        ))->asInline();

        $message->addPart($inlineImage);

        return 'cid:' . $inlineImage->getContentId();
    }

    /**
     * Replaces an inline base64 image with a reference to an attachment.
     *
     * @param MimeEmail $message
     * @param string $cid
     */
    private function replaceSymfonyInlineImage(MimeEmail $message, string $cid): void
    {
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $message->getHtmlBody());
        $selector = new DOMXPath($doc);

        // query all inline images.
        $inlineImages = $selector->query("//img[contains(@src, 'data:image/') or contains(@src, 'data:IMAGE/')]");

        // replace the first one
        $inlineImage = $inlineImages->item(0);
        $inlineImage->setAttribute('src', $cid);

        $message->html($doc->saveHTML());
    }

    /**
     * Searches for inline base64 images in the email body.
     */
    private function findSymfonyInlineImages(MimeEmail $message): DOMNodeList
    {
        $doc = new DOMDocument();
        // load html and use utf-8 encoding
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $message->getHtmlBody());
        $selector = new DOMXPath($doc);

        // query all inline images. some images include charset utf-8 in the src
        return $selector->query("//img[contains(@src, 'data:image/') or contains(@src, 'data:IMAGE/')]");
    }
}

<?php

namespace Biz\QuestionBank\Service;

interface ItemAttachmentAccessService
{
    public function canDelete($id, array $context);

    /**
     * Return the authorised attachment, or null without issuing cloud credentials.
     */
    public function getForRead($id, array $context, $download);
}

<?php

namespace Biz\File\Service;

interface AttachmentAccessService
{
    /**
     * Returns the authorized file_used row, or null if the context is ambiguous or unavailable.
     */
    public function getVideoForPreview($fileId, $useId = null, $admin = false);

    /**
     * Resolves an authorized attachment by file_used.id, never by upload_files.id.
     */
    public function getAttachmentForDownload($useId);

    public function getFileForPreview($useId);

    public function getFileForDisplay($globalId);
}

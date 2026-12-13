<?php

namespace Biz\Registration\Service;

interface RegistrationExportService
{
    public function createExportTask(array $recordNos);

    public function getExportTask($token);

    public function updateExportTask($token, array $changes);

    public function getExportDownload($token);

    public function recordExportDownload($token);
}

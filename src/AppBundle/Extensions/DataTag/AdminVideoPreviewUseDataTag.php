<?php

namespace AppBundle\Extensions\DataTag;

use Biz\File\Dao\FileUsedDao;
use Biz\File\Service\AttachmentAccessService;

class AdminVideoPreviewUseDataTag extends BaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['fileId']) || empty($arguments['targetType'])
            || !in_array($arguments['targetType'], ['course.thread', 'course.thread.post'], true)) {
            return null;
        }

        $conditions = [
            'type' => 'attachment',
            'fileId' => $arguments['fileId'],
            'targetType' => $arguments['targetType'],
        ];
        if (!empty($arguments['targetId'])) {
            $conditions['targetId'] = $arguments['targetId'];
        }
        $uses = $this->getFileUsedDao()->search($conditions, ['id' => 'DESC'], 0, 2);
        if (1 !== count($uses)) {
            return null;
        }
        $use = $this->getAttachmentAccessService()->getVideoForPreview($conditions['fileId'], $uses[0]['id'], true);

        return $use ? $use['id'] : null;
    }

    /**
     * @return FileUsedDao
     */
    protected function getFileUsedDao()
    {
        return $this->createDao('File:FileUsedDao');
    }

    /**
     * @return AttachmentAccessService
     */
    protected function getAttachmentAccessService()
    {
        return $this->createService('File:AttachmentAccessService');
    }
}

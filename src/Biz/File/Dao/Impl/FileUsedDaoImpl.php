<?php

namespace Biz\File\Dao\Impl;

use Biz\File\Dao\FileUsedDao;
use Codeages\Biz\Framework\Dao\AdvancedDaoImpl;

class FileUsedDaoImpl extends AdvancedDaoImpl implements FileUsedDao
{
    protected $table = 'file_used';

    public function declares()
    {
        return array(
            'timestamps' => array('createdTime'),
            'conditions' => array(
                'id = :id',
                'type = :type',
                'type IN ( :types )',
                'targetType = :targetType',
                'targetType IN (:targetTypes)',
                'targetId = :targetId',
                'targetId IN ( :targetIds )',
                'fileId = :fileId',
                'fileId IN (:fileIds)',
            ),
            'orderbys' => array(
                'createdTime',
                'id',
            ),
        );
    }

    // The legacy question attachments predate biz_item_attachment. Their ids
    // refer to the original question and individual answer tables.
    public function getLegacyQuestion($id)
    {
        return $this->db()->fetchAssoc('SELECT id, bankId FROM question WHERE id = ?', [$id]);
    }

    public function getLegacyAnswerResult($itemResultId)
    {
        $sql = 'SELECT r.userId, r.courseId, r.status, r.type FROM testpaper_item_result_v8 i
            INNER JOIN testpaper_result_v8 r ON r.id = i.resultId AND r.userId = i.userId AND r.testId = i.testId
            WHERE i.id = ?';

        return $this->db()->fetchAssoc($sql, [$itemResultId]);
    }

    public function findLegacyQuestionResults($questionId, $userId)
    {
        $sql = "SELECT DISTINCT r.courseId, r.status,
                NOT EXISTS (SELECT 1 FROM testpaper_result_v8 other
                    WHERE other.testId = r.testId AND other.courseId = r.courseId AND other.lessonId = r.lessonId
                    AND other.status <> 'finished') AS allReviewed
            FROM testpaper_item_result_v8 i
            INNER JOIN testpaper_result_v8 r ON r.id = i.resultId AND r.userId = i.userId AND r.testId = i.testId
            WHERE i.questionId = ? AND r.userId = ?";

        return $this->db()->fetchAll($sql, [$questionId, $userId]);
    }
}

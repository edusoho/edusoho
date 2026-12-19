<?php

namespace AppBundle\Component\File;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class CourseAttachmentPreview
{
    const PURPOSE = 'course_attachment_preview';

    // A temporary exercise has no saved assessment. Bind each link to the actual
    // item and subquestion rendered by this draw, without storing the entire paper.
    public static function issue(SessionInterface $session, $userId, array $activity, array $assessment)
    {
        $scope = [
            'activityId' => $activity['id'],
            'courseId' => $activity['fromCourseId'],
            'mediaId' => $activity['mediaId'],
            'mediaType' => $activity['mediaType'],
            'assessmentId' => $assessment['id'],
        ];
        if (!empty($activity['ext']['drawCondition'])) {
            $scope['draw'] = hash('sha256', json_encode($activity['ext']['drawCondition']));
        }

        $tokens = [];
        foreach ($assessment['sections'] ?? [] as $section) {
            foreach ($section['items'] ?? [] as $item) {
                if (!empty($item['isDelete'])) {
                    continue;
                }
                $itemScope = $scope + ['itemId' => $item['id']];
                foreach ($item['attachments'] ?? [] as $file) {
                    $tokens[$file['id']] = self::sign($session, $userId, $file, $itemScope);
                }
                foreach ($item['questions'] ?? [] as $question) {
                    if (!empty($question['isDelete'])) {
                        continue;
                    }
                    foreach ($question['attachments'] ?? [] as $file) {
                        $tokens[$file['id']] = self::sign($session, $userId, $file, $itemScope + ['questionId' => $question['id']]);
                    }
                }
            }
        }

        return $tokens;
    }

    private static function sign(SessionInterface $session, $userId, array $file, array $scope)
    {
        return AttachmentSessionSigner::sign($session, self::PURPOSE, $userId, $scope + ['fileId' => $file['id'], 'module' => $file['module']]);
    }
}

<?php

namespace ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Resource\User\UserFilter;
use AppBundle\Common\ArrayToolkit;

class CourseMemberReadFilter extends CourseMemberFilter
{
    public function filter(&$data)
    {
        if (empty($data['_selfView'])) {
            parent::filter($data);

            return;
        }

        // 本人学习视图不调用会补充联系方式的管理端过滤器。
        $data = ArrayToolkit::parts($data, [
            'id', 'courseId', 'courseSetId', 'user', 'role', 'deadline', 'createdTime',
            'learnedNum', 'learnedCompulsoryTaskNum', 'learningProgressPercent', 'isLearned',
            'noteNum', 'noteLastUpdateTime', 'lastLearnTime', 'lastViewTime', 'finishedTime',
        ]);
        foreach (['createdTime', 'deadline', 'noteLastUpdateTime', 'lastLearnTime', 'lastViewTime', 'finishedTime'] as $key) {
            // 保持原成员接口的时间格式。长期有效的 deadline 仍返回 0。
            if (isset($data[$key]) && ('deadline' !== $key || $data[$key])) {
                $data[$key] = date('c', $data[$key]);
            }
        }
        if (!empty($data['user'])) {
            (new UserFilter())->filter($data['user']);
            $data['user'] = ArrayToolkit::parts($data['user'], ['id', 'nickname', 'avatar']);
        }
    }
}

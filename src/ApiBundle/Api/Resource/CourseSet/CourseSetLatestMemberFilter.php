<?php

namespace ApiBundle\Api\Resource\CourseSet;

use ApiBundle\Api\Resource\Filter;
use ApiBundle\Api\Resource\User\UserFilter;

class CourseSetLatestMemberFilter extends Filter
{
    public function filter(&$data)
    {
        $user = $data['user'] ?? [];
        if (empty($user) || !empty($user['destroyed']) || !empty($user['locked'])) {
            $data = ['user' => null];

            return;
        }
        (new UserFilter())->filter($user);
        $name = $user['nickname'];
        $data = ['user' => [
            'nickname' => mb_strlen($name) > 1 ? mb_substr($name, 0, 1).'*' : '*',
            'avatar' => $user['avatar'],
        ]];
    }
}

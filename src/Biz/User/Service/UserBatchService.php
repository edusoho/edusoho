<?php

namespace Biz\User\Service;

interface UserBatchService
{
    /**
     * 批量创建用户接口的单条处理。
     *
     * @param string $createdIp
     *
     * @return array
     */
    public function createUser(array $item, $createdIp = '');
}

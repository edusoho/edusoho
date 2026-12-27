<?php

namespace ApiBundle\Api\Resource\UserBatchCreate;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Batch\AbstractBatchResource;

class UserBatchCreate extends AbstractBatchResource
{
    /**
     * @return array
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function add(ApiRequest $request)
    {
        $this->assertSuperAdmin();
        $items = $this->getBatchItems($request);
        $clientIp = $request->getHttpRequest()->getClientIp();
        $service = $this->service('User:UserBatchService');

        return $this->processBatchItems($items, function ($item) use ($service, $clientIp) {
            $fields = $this->extractItemFields(
                $item,
                ['nickname', 'email', 'verifiedMobile', 'initialPassword', 'truename', 'orgCode'],
                [
                    'nickname' => 'string',
                    'email' => 'string',
                    'verifiedMobile' => 'string',
                    'initialPassword' => 'string',
                    'truename' => 'string',
                    'orgCode' => 'string',
                ]
            );

            return $service->createUser($fields, $clientIp);
        });
    }

    /**
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function search(ApiRequest $request)
    {
        $this->assertSuperAdmin();

        throw $this->methodNotAllowedException();
    }

    /**
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function remove(ApiRequest $request)
    {
        $this->assertSuperAdmin();

        throw $this->methodNotAllowedException();
    }
}

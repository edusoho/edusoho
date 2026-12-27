<?php

namespace ApiBundle\Api\Resource\ClassroomBatchCreate;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Batch\AbstractBatchResource;

class ClassroomBatchCreate extends AbstractBatchResource
{
    /**
     * @return array
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function add(ApiRequest $request)
    {
        $this->assertSuperAdmin();
        $items = $this->getBatchItems($request);
        $service = $this->service('Classroom:ClassroomBatchService');

        return $this->processBatchItems($items, function ($item) use ($service) {
            $fields = $this->extractItemFields(
                $item,
                ['title', 'about', 'description', 'categoryId', 'orgCode'],
                [
                    'title' => 'string',
                    'about' => 'string',
                    'description' => 'string',
                    'categoryId' => 'int',
                    'orgCode' => 'string',
                ]
            );

            return $service->createClassroom($fields);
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

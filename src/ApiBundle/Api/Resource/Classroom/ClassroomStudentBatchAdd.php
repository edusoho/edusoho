<?php

namespace ApiBundle\Api\Resource\Classroom;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Batch\AbstractBatchResource;
use Biz\Classroom\ClassroomException;
use Biz\Common\CommonException;

class ClassroomStudentBatchAdd extends AbstractBatchResource
{
    /**
     * @param string $classroomId
     *
     * @return array
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function add(ApiRequest $request, $classroomId)
    {
        $this->assertSuperAdmin();
        $items = $this->getBatchItems($request);

        if (is_int($classroomId)) {
            $classroomId = (string) $classroomId;
        }
        if (!is_string($classroomId) || !preg_match('/^[1-9][0-9]*$/', $classroomId)) {
            throw $this->invalidArgumentException();
        }

        $classroomId = (int) $classroomId;
        $classroom = $this->service('Classroom:ClassroomService')->getClassroom($classroomId);
        if (empty($classroom)) {
            throw ClassroomException::NOTFOUND_CLASSROOM();
        }

        $service = $this->service('Classroom:ClassroomStudentBatchService');

        return $this->processBatchItems($items, function ($item) use ($service, $classroomId) {
            $fields = $this->extractItemFields($item, ['userId'], ['userId' => 'int']);
            if (!array_key_exists('userId', $fields)) {
                throw CommonException::ERROR_PARAMETER_MISSING();
            }
            if ($fields['userId'] <= 0) {
                throw $this->invalidArgumentException();
            }

            return $service->addStudent($classroomId, $fields['userId']);
        });
    }

    /**
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function search(ApiRequest $request, $classroomId)
    {
        $this->assertSuperAdmin();

        throw $this->methodNotAllowedException();
    }

    /**
     * @Access(roles="ROLE_SUPER_ADMIN")
     */
    public function remove(ApiRequest $request, $classroomId)
    {
        $this->assertSuperAdmin();

        throw $this->methodNotAllowedException();
    }
}

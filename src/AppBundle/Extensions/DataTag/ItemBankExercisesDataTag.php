<?php

namespace AppBundle\Extensions\DataTag;

use AppBundle\Common\ArrayToolkit;
use Biz\ItemBankExercise\Service\AssessmentExerciseService;
use Biz\ItemBankExercise\Service\ExerciseModuleService;
use Biz\ItemBankExercise\Service\ExerciseService;
use Biz\QuestionBank\Service\CategoryService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;

class ItemBankExercisesDataTag extends BaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['ids']) && empty($arguments['count'])) {
            throw new \InvalidArgumentException($this->getServiceKernel()->trans('count参数缺失'));
        }
        $conditions = [
            'status' => 'published',
        ];
        if (!empty($arguments['categoryId'])) {
            $conditions['categoryIds'] = $this->getCategoryService()->findAllChildrenIdsByParentId($arguments['categoryId']);
            array_unshift($conditions['categoryIds'], $arguments['categoryId']);
        }
        if (!empty($arguments['ids'])) {
            $conditions['ids'] = $arguments['ids'];
        }
        $searchLimit = empty($conditions['ids']) ? $arguments['count'] : count($conditions['ids']);

        $sort = $this->getSort($arguments);
        if (array_key_exists('recommendedSeq', $sort)) {
            $conditions['recommended'] = 1;
        }

        $itemBankExercises = $this->getItemBankExerciseService()->search($conditions, $sort, 0, $searchLimit);
        $bankIds = array_column($itemBankExercises, 'id');
        // 以下这段代码逻辑复制自 src/ApiBundle/Api/Resource/ItemBankExercise/ItemBankExercise.php
        if (!empty($bankIds)) {
            foreach ($itemBankExercises as &$itemBankExercise) {
                $modules = $this->getExerciseModuleService()->findByExerciseIdAndType($itemBankExercise['id'], ExerciseModuleService::TYPE_ASSESSMENT);
                $moduleIds = ArrayToolkit::column($modules, 'id');
                if (empty($moduleIds)) {
                    $itemBankExercise['assessmentTypes'] = [];
                    continue ;
                }
                $moduleId = $moduleIds[0];
                $assessmentExercises = $this->getAssessmentExerciseService()->search(
                    ['moduleId' => $moduleId],
                    ['createdTime' => 'ASC'],
                    0,
                    $arguments['count']
                );
                $assessmentIds = ArrayToolkit::column($assessmentExercises, 'assessmentId');
                $assessmentTypes = $this->getAssessmentService()->searchAssessments(['ids' => $assessmentIds, 'parent_id' => 0], [], 0, PHP_INT_MAX, ['bank_id', 'type']);
                $itemBankExercise['assessmentTypes'] = array_values(array_unique(array_column($assessmentTypes, 'type')));
            }
        }

        if (!empty($conditions['ids'])) {
            // 按传入 ids 顺序排序
            $idsPos = array_flip($arguments['ids']);
            usort($itemBankExercises, function ($a, $b) use ($idsPos) {
                return $idsPos[$a['id']] <=> $idsPos[$b['id']];
            });

            $itemBankExercises = array_slice($itemBankExercises, 0, $arguments['count']);
        }

        return $itemBankExercises;
    }

    private function getSort($arguments)
    {
        $orderBy = empty($arguments['orderBy']) ? '' : $arguments['orderBy'];
        if ($orderBy == 'studentNum') {
            return ['studentNum' => 'DESC'];
        } else if ($orderBy == 'recommendedSeq') {
            return ['recommendedSeq' => 'ASC'];
        }
        return ['createdTime' => 'DESC'];
    }

    /**
     * @return AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->createService('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return ExerciseService
     */
    protected function getItemBankExerciseService()
    {
        return $this->createService('ItemBankExercise:ExerciseService');
    }

    /**
     * @return CategoryService
     */
    private function getCategoryService()
    {
        return $this->createService('QuestionBank:CategoryService');
    }

    /**
     * @return ExerciseModuleService
     */
    protected function getExerciseModuleService()
    {
        return $this->createService('ItemBankExercise:ExerciseModuleService');
    }

    /**
     * @return AssessmentExerciseService
     */
    protected function getAssessmentExerciseService()
    {
        return $this->createService('ItemBankExercise:AssessmentExerciseService');
    }
}
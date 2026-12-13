<?php

namespace ApiBundle\Api\Resource\ItemBankExercise;

use AgentBundle\Biz\AgentConfig\Service\AgentConfigService;
use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use ApiBundle\Api\Util\AssetHelper;
use AppBundle\Common\ArrayToolkit;
use Biz\AI\Constant\AICompanionAssistantConfig;
use Biz\Contract\Service\ContractService;
use Biz\ItemBankExercise\ItemBankExerciseException;
use Biz\ItemBankExercise\Service\AssessmentExerciseService;
use Biz\ItemBankExercise\Service\ExerciseModuleService;
use Biz\User\Service\UserService;

class ItemBankExercise extends AbstractResource
{
    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function get(ApiRequest $request, $id)
    {
        $itemBankExercise = $this->getItemBankExerciseService()->get($id);
        if (empty($itemBankExercise)) {
            throw ItemBankExerciseException::NOTFOUND_EXERCISE();
        }

        $user = $this->getCurrentUser();
        if ($user->isLogin()) {
            $member = $this->getItemBankExerciseMemberService()->getExerciseStudent($id, $user['id']);
        }

        $itemBankExercise['isMember'] = !empty($member);
        if ($itemBankExercise['isMember']) {
            $itemBankExercise['canLearn'] = (int) ($member['canLearn'] && $itemBankExercise['canLearn']);
        }
        if (!empty($member)) {
            $itemBankExercise['access'] = $this->getItemBankExerciseService()->canLearnExercise($id);
        } else {
            $itemBankExercise['access'] = $this->getItemBankExerciseService()->canJoinExercise($id);
        }
        $goodsKey = 'itemBankExercise_'.$itemBankExercise['id'];
        $signRecord = $this->getContractService()->getSignRecordByUserIdAndGoodsKey($this->getCurrentUser()->getId(), $goodsKey);
        $itemBankExercise['isContractSigned'] = empty($signRecord) ? 0 : 1;
        if (0 == $itemBankExercise['isContractSigned']) {
            $member = $this->getItemBankExerciseMemberService()->getExerciseStudent($id, $user['id']);
            if ('bind_join' == $member['joinedChannel']) {
                $itemBankExercise['isContractSigned'] = 1;
            }
        }
        $itemBankExercise['contract'] = $this->getContractService()->getRelatedContractByGoodsKey($goodsKey);
        $member = $this->getItemBankExerciseMemberService()->getExerciseStudent($itemBankExercise['id'], $user['id']);
        if (empty($itemBankExercise['contract']) || (!empty($member) && 'bind_join' == $member['joinedChannel'])) {
            $itemBankExercise['contract'] = [
                'sign' => 'no',
            ];
        } else {
            $itemBankExercise['contract'] = [
                'sign' => $itemBankExercise['contract']['sign'] ? 'required' : 'optional',
                'name' => $itemBankExercise['contract']['contractName'],
                'id' => $itemBankExercise['contract']['contractId'],
                'goodsKey' => $goodsKey,
            ];
        }
        if (!empty($itemBankExercise['canLearn'])) {
            $itemBankExercise = $this->appendAiTeacherDomainIfNecessary($itemBankExercise);
        }
        $identity = $this->getAssistantIdentity();
        $itemBankExercise['assistantName'] = $identity['assistantName'];
        $itemBankExercise['assistantAvatar'] = $identity['assistantAvatar'];

        return $itemBankExercise;
    }

    private function getAssistantIdentity()
    {
        $setting = $this->service('System:SettingService')->get(AICompanionAssistantConfig::SETTING_NAME, []);
        $path = AICompanionAssistantConfig::DEFAULT_AVATAR_PATH;
        if (!empty($setting['assistantAvatar'])) {
            global $kernel;
            $webRoot = realpath($kernel->getRootDir().'/../web');
            if ($webRoot && is_file($webRoot.'/'.$setting['assistantAvatar'])) {
                $path = $setting['assistantAvatar'];
            }
        }

        return [
            'assistantName' => AICompanionAssistantConfig::getName($setting),
            'assistantAvatar' => AssetHelper::uriForPath('/'.ltrim($path, '/')),
        ];
    }

    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function search(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = $request->query->all();
        $conditions['status'] = 'published';

        if (isset($conditions['categoryId'])) {
            if (!empty($conditions['categoryId'])) {
                $conditions['categoryIds'] = $this->getCategoryService()->findAllChildrenIdsByParentId($conditions['categoryId']);
                array_unshift($conditions['categoryIds'], $conditions['categoryId']);
            }
            unset($conditions['categoryId']);
        }
        if (isset($conditions['bindId']) && isset($conditions['bindType'])) {
            $exerciseBinds = $this->getItemBankExerciseService()->findBindExercise($conditions['bindType'], $conditions['bindId']);
            $exerciseIds = array_column($exerciseBinds, 'itemBankExerciseId');
            $conditions['excludeIds'] = $exerciseIds;
            unset($conditions['bindId']);
            unset($conditions['bindType']);
        }
        if (isset($conditions['updatedUser'])) {
            $user = $this->getUserService()->findUserLikeNickname($conditions['updatedUser']);
            $conditions['updatedUsers'] = array_column($user, 'id');

            unset($conditions['updatedUser']);
        }
        if (isset($conditions['updatedUsers']) && empty($conditions['updatedUsers'])) {
            $conditions['updatedUsers'] = [-1];
        }

        $sort = $this->getSort($request) ?: ['recommendedSeq' => 'ASC'];

        if (array_key_exists('recommendedSeq', $sort)) {
            $sort = ['recommended' => 'DESC', 'recommendedSeq' => 'ASC', 'updatedTime' => 'DESC'];
            $searchLimit = empty($conditions['ids']) ? $limit : count($conditions['ids']);
            $itemBankExercises = $this->getItemBankExerciseService()->search($conditions, $sort, $offset, $searchLimit);
        } elseif (array_key_exists('studentNum', $sort) && array_key_exists('lastDays', $conditions)) {
            $itemBankExercises = $this->getItemBankExerciseService()->searchOrderByStudentNumAndLastDays($conditions, $conditions['lastDays'], $offset, $limit);
        } elseif (array_key_exists('rating', $sort) && array_key_exists('lastDays', $conditions)) {
            $itemBankExercises = $this->getItemBankExerciseService()->searchOrderByRatingAndLastDays($conditions, $conditions['lastDays'], $offset, $limit);
        } else {
            $searchLimit = empty($conditions['ids']) ? $limit : count($conditions['ids']);
            $itemBankExercises = $this->getItemBankExerciseService()->search($conditions, $sort, $offset, $searchLimit);
        }
        $userIds = array_values(array_unique(array_column($itemBankExercises, 'updated_user_id')));
        $users = $this->getUserService()->findUsersByIds($userIds);
        foreach ($itemBankExercises as &$itemBankExercise) {
            $itemBankExercise['updatedUser'] = $users[$itemBankExercise['updated_user_id']] ?? null;
        }
        $categoryIds = array_values(array_unique(array_column($itemBankExercises, 'categoryId')));
        $categories = $this->getCategoryService()->findCategoriesByIds($categoryIds);
        foreach ($itemBankExercises as &$itemBankExercise) {
            $itemBankExercise['category'] = $categories[$itemBankExercise['categoryId']] ?? null;
        }
        $bankIds = array_column($itemBankExercises, 'id');
        if (!empty($bankIds)) {
            foreach ($itemBankExercises as &$itemBankExercise) {
                $modules = $this->getExerciseModuleService()->findByExerciseIdAndType($itemBankExercise['id'], ExerciseModuleService::TYPE_ASSESSMENT);
                $moduleIds = ArrayToolkit::column($modules, 'id');
                if (empty($modules)) {
                    throw ItemBankExerciseException::NOTFOUND_MODULE();
                }
                $moduleId = $conditions['moduleId'];
                if (!empty($moduleId) && !in_array($moduleId, $moduleIds)) {
                    $moduleId = $modules[0]['id'];
                }
                $moduleId = empty($moduleId) ? $modules[0]['id'] : $moduleId;
                list($offset, $limit) = $this->getOffsetAndLimit($request);
                $total = $this->getAssessmentExerciseService()->count($conditions);
                $assessmentExercises = $this->getAssessmentExerciseService()->search(
                    ['moduleId' => $moduleId],
                    ['createdTime' => 'ASC'],
                    $offset,
                    $limit
                );
                $assessmentIds = ArrayToolkit::column($assessmentExercises, 'assessmentId');
                $assessmentTypes = $this->getAssessmentService()->searchAssessments(['ids' => $assessmentIds, 'parent_id' => 0], [], 0, PHP_INT_MAX, ['bank_id', 'type']);
                $itemBankExercise['assessmentTypes'] = array_values(array_unique(array_column($assessmentTypes, 'type')));
            }
        }
        if (!empty($conditions['ids'])) {
            // 按传入 ids 顺序排序
            $idsPos = array_flip($conditions['ids']);
            usort($itemBankExercises, function ($a, $b) use ($idsPos) {
                return $idsPos[$a['id']] <=> $idsPos[$b['id']];
            });
            $itemBankExercises = array_slice($itemBankExercises, 0, $limit);
        }

        return $this->makePagingObject($itemBankExercises, $this->getItemBankExerciseService()->count($conditions), $offset, $limit);
    }

    private function appendAiTeacherDomainIfNecessary($itemBankExercise)
    {
        if (!empty($itemBankExercise['isAgentActive']) && !empty($itemBankExercise['agentDomainId'])) {
            $itemBankExercise['aiTeacherDomain'] = $itemBankExercise['agentDomainId'];

            return $itemBankExercise;
        }
        $exerciseBinds = $this->getItemBankExerciseService()->findExerciseBindByExerciseId($itemBankExercise['id']);
        if (empty($exerciseBinds)) {
            return $itemBankExercise;
        }
        foreach ($exerciseBinds as $exerciseBind) {
            if ('course' == $exerciseBind['bindType']) {
                $agentConfig = $this->getAgentConfigService()->getAgentConfigByCourseId($exerciseBind['bindId']);
                if (!empty($agentConfig['isActive'])) {
                    $itemBankExercise['aiTeacherDomain'] = $agentConfig['domainId'];

                    return $itemBankExercise;
                }
            }
        }

        return $itemBankExercise;
    }

    /**
     * @return \Biz\ItemBankExercise\Service\ExerciseService
     */
    protected function getItemBankExerciseService()
    {
        return $this->service('ItemBankExercise:ExerciseService');
    }

    /**
     * @return \Biz\ItemBankExercise\Service\ExerciseMemberService
     */
    protected function getItemBankExerciseMemberService()
    {
        return $this->service('ItemBankExercise:ExerciseMemberService');
    }

    /**
     * @return ContractService
     */
    private function getContractService()
    {
        return $this->service('Contract:ContractService');
    }

    /**
     * @return UserService
     */
    private function getUserService()
    {
        return $this->service('User:UserService');
    }

    /**
     * @return \Biz\QuestionBank\Service\CategoryService
     */
    private function getCategoryService()
    {
        return $this->service('QuestionBank:CategoryService');
    }

    /**
     * @return AgentConfigService
     */
    private function getAgentConfigService()
    {
        return $this->biz->service('AgentBundle:AgentConfig:AgentConfigService');
    }

    /**
     * @return \Codeages\Biz\ItemBank\Assessment\Service\AssessmentService
     */
    protected function getAssessmentService()
    {
        return $this->biz->service('ItemBank:Assessment:AssessmentService');
    }

    /**
     * @return ExerciseModuleService
     */
    protected function getExerciseModuleService()
    {
        return $this->biz->service('ItemBankExercise:ExerciseModuleService');
    }

    /**
     * @return AssessmentExerciseService
     */
    protected function getAssessmentExerciseService()
    {
        return $this->biz->service('ItemBankExercise:AssessmentExerciseService');
    }
}

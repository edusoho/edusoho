<?php

namespace ApiBundle\Api\Resource\ItemBankExercise;

use ApiBundle\Api\Resource\Filter;
use ApiBundle\Api\Resource\User\UserFilter;
use ApiBundle\Api\Util\AssetHelper;
use ApiBundle\Api\Util\Money;
use AppBundle\Common\ArrayToolkit;

class ItemBankExerciseFilter extends Filter
{
    protected $simpleFields = [
        'id', 'title', 'cover', 'status', 'canLearn',
    ];

    protected $publicFields = [
        'id', 'seq', 'title', 'status', 'chapterEnable', 'assessmentEnable', 'questionBankId',
        'categoryId', 'cover', 'studentNum', 'joinEnable', 'expiryMode', 'expiryDays', 'expiryStartDate', 'expiryEndDate',
        'isFree', 'price', 'originPrice', 'ratingNum', 'rating',
        'recommended', 'recommendedSeq', 'recommendedTime', 'createdTime', 'updatedTime', 'access', 'isMember', 'contractId', 'needSignContract',
        'isContractSigned', 'contract', 'updatedUser', 'category', 'aiTeacherDomain', 'assessmentTypes', 'hidePrice', 'isAgentActive', 'agentDomainId', 'assistantName', 'assistantAvatar',
    ];

    protected function publicFields(&$data)
    {
        $this->transformCover($data['cover']);
        $data['price2'] = Money::convert($data['price']);
        $data['originPrice2'] = Money::convert($data['originPrice']);

        if (!empty($data['updatedUser'])) {
            $userFilter = new UserFilter();
            $userFilter->setMode(Filter::SIMPLE_MODE);
            $userFilter->filter($data['updatedUser']);
            $data['updatedUser'] = ArrayToolkit::parts($data['updatedUser'], ['id', 'nickname', 'avatar']);
        }
    }

    protected function simpleFields(&$data)
    {
        $this->transformCover($data['cover']);
    }

    private function transformCover(&$cover)
    {
        $cover['small'] = AssetHelper::getFurl(empty($cover['small']) ? '' : $cover['small'], 'item_bank_exercise.png');
        $cover['middle'] = AssetHelper::getFurl(empty($cover['middle']) ? '' : $cover['middle'], 'item_bank_exercise.png');
        $cover['large'] = AssetHelper::getFurl(empty($cover['large']) ? '' : $cover['large'], 'item_bank_exercise.png');
    }
}

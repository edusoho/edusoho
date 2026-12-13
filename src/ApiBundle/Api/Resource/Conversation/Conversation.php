<?php

namespace ApiBundle\Api\Resource\Conversation;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;

class Conversation extends AbstractResource
{
    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function search(ApiRequest $request)
    {
        $user = $this->getCurrentUser();
        $newMessageNum = $user['newMessageNum'];
        if ($newMessageNum > 5) {
            $newMessageNum = 5;
        }
        $conversations = $this->getMessageService()->findNewUserConversations(
            $user->id,
            0,
            $newMessageNum
        );

        $users = $this->getUserService()->findUsersByIds(ArrayToolkit::column($conversations, 'fromId'));
        // 兼容营销新主题
        $theme = $request->query->get('theme', '');
        if ('marketing' === $theme) {
            foreach ($conversations as &$conversation) {
                if (isset($users[$conversation['fromId']])) {
                    $conversation['user'] = $users[$conversation['fromId']];
                }
            }
            unset($conversation);

            return $conversations;
        }

        return $this->renderView('ApiBundle:message:user-inform-message.html.twig', [
            'conversations' => $conversations,
            'users' => $users,
        ]);
    }

    protected function getMessageService()
    {
        return $this->service('User:MessageService');
    }

    protected function getUserService()
    {
        return $this->service('User:UserService');
    }
}

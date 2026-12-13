<?php

namespace ApiBundle\Api\Resource\NewNotification;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ExtensionManager;

class NewNotification extends AbstractResource
{
    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function search(ApiRequest $request)
    {
        $user = $this->getCurrentUser();
        $newNotificationNum = isset($user['newNotificationNum']) ? $user['newNotificationNum'] : 0;
        if ($newNotificationNum > 5) {
            $newNotificationNum = 5;
        }
        $newNotifications = $this->getNotificationService()->searchNotifications(
            ['userId' => $user->id, 'isRead' => 0],
            ['createdTime' => 'DESC'],
            0,
            $newNotificationNum
        );
        // 兼容营销新主题
        $theme = $request->query->get('theme', '');
        if ('marketing' === $theme) {
            $newNotifications = array_map(function ($notification) {
                return $this->renderNotification($notification);
            }, $newNotifications);

            return $newNotifications;
        }

        return $this->renderView('ApiBundle:newNotification:user-inform-notification.html.twig', [
            'notifications' => $newNotifications,
        ]);
    }

    protected function renderNotification($notification)
    {
        if ($notification) {
            $manager = ExtensionManager::instance();
            $notification['message'] = $manager->renderNotification($notification);
        }

        return $notification;
    }

    protected function getNotificationService()
    {
        return $this->service('User:NotificationService');
    }

    protected function getUserService()
    {
        return $this->service('User:UserService');
    }
}

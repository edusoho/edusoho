<?php

namespace Biz\OrderFacade\Job;

use Biz\OrderFacade\Service\WeChatAppVirtualPaymentSyncService;
use Codeages\Biz\Framework\Scheduler\AbstractJob;

class WeChatAppVirtualPaymentOrderSyncJob extends AbstractJob
{
    public function execute()
    {
        $tradeSn = empty($this->args['tradeSn']) ? '' : $this->args['tradeSn'];
        if (empty($tradeSn)) {
            return;
        }

        $this->getWeChatAppVirtualPaymentSyncService()->syncFromScheduledJob(
            $tradeSn,
            (int) (empty($this->args['attempt']) ? 1 : $this->args['attempt']),
            empty($this->args['reason']) ? WeChatAppVirtualPaymentSyncService::REASON_ORDER_CREATE : $this->args['reason']
        );
    }

    protected function getWeChatAppVirtualPaymentSyncService()
    {
        return $this->biz->service('OrderFacade:WeChatAppVirtualPaymentSyncService');
    }
}

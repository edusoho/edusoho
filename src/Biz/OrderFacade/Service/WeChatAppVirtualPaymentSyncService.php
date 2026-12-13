<?php

namespace Biz\OrderFacade\Service;

interface WeChatAppVirtualPaymentSyncService
{
    const PAYMENT_WECHAT_APP = 'wechat_app';
    const STATUS_PAID = 'paid';
    const SYNC_STATUS_PAID = 'paid';
    const SYNC_STATUS_WAITING = 'waiting';
    const REASON_ORDER_CREATE = 'order_create';
    const REASON_CLIENT_SUCCESS = 'client_success';
    const MAX_ATTEMPTS = 12;
    const RETRY_DELAY_SECONDS = 30;

    public function syncFromClientSuccess($tradeSn);

    public function syncFromScheduledJob($tradeSn, $attempt, $reason);

    public function schedule($tradeSn, $attempt, $reason, $delay = self::RETRY_DELAY_SECONDS);
}

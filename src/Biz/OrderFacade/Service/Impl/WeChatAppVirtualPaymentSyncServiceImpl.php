<?php

namespace Biz\OrderFacade\Service\Impl;

use Biz\BaseService;
use Biz\Crontab\SystemCrontabInitializer;
use Biz\OrderFacade\Service\WeChatAppVirtualPaymentSyncService;
use Codeages\Biz\Pay\Service\PayService;

class WeChatAppVirtualPaymentSyncServiceImpl extends BaseService implements WeChatAppVirtualPaymentSyncService
{
    const ORDER_SYNC_JOB_CLASS = 'Biz\OrderFacade\Job\WeChatAppVirtualPaymentOrderSyncJob';
    const SYNC_LOCK_TIMEOUT = 10;

    public function syncFromClientSuccess($tradeSn)
    {
        return $this->syncAndSchedule($tradeSn, 1, self::REASON_CLIENT_SUCCESS, true);
    }

    public function syncFromScheduledJob($tradeSn, $attempt, $reason)
    {
        return $this->syncAndSchedule($tradeSn, (int) $attempt, $this->normalizeReason($reason), false);
    }

    public function schedule($tradeSn, $attempt, $reason, $delay = self::RETRY_DELAY_SECONDS)
    {
        $attempt = (int) $attempt;
        $reason = $this->normalizeReason($reason);
        if (empty($tradeSn) || $attempt < 1 || $attempt > self::MAX_ATTEMPTS) {
            return null;
        }

        $name = $this->makeJobName($tradeSn, $attempt, $reason);
        $existingJob = $this->getSchedulerService()->getJobByName($name);
        if (!empty($existingJob)) {
            return $existingJob;
        }

        try {
            return $this->getSchedulerService()->register([
                'name' => $name,
                'source' => SystemCrontabInitializer::SOURCE_SYSTEM,
                'expression' => time() + (int) $delay,
                'class' => self::ORDER_SYNC_JOB_CLASS,
                'misfire_threshold' => 10 * 60,
                'args' => [
                    'tradeSn' => $tradeSn,
                    'attempt' => $attempt,
                    'reason' => $reason,
                ],
            ]);
        } catch (\Exception $e) {
            $existingJob = $this->getSchedulerService()->getJobByName($name);
            if (!empty($existingJob)) {
                return $existingJob;
            }

            throw $e;
        }
    }

    protected function syncAndSchedule($tradeSn, $attempt, $reason, $scheduleCurrentAttempt)
    {
        if (empty($tradeSn)) {
            return $this->createWaitingResult([], 0);
        }

        $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
        if (empty($trade) || self::PAYMENT_WECHAT_APP !== $trade['platform']) {
            return $this->createWaitingResult(empty($trade) ? [] : $trade, 0);
        }

        if (self::STATUS_PAID === $trade['status']) {
            return $this->createPaidResult($trade);
        }

        $lockName = $this->makeLockName($tradeSn);
        $lockResult = $this->getTradeSyncLock()->get($lockName, self::SYNC_LOCK_TIMEOUT);
        if (!$lockResult) {
            return $this->createWaitingResult($trade, self::RETRY_DELAY_SECONDS);
        }

        try {
            $trade = $this->getPayService()->getTradeByTradeSn($tradeSn);
            if (empty($trade) || self::PAYMENT_WECHAT_APP !== $trade['platform']) {
                return $this->createWaitingResult(empty($trade) ? [] : $trade, 0);
            }

            if (self::STATUS_PAID === $trade['status']) {
                return $this->createPaidResult($trade);
            }

            $syncedTrade = null;
            try {
                $syncedTrade = $this->getPayService()->queryTradeFromPlatform($tradeSn);
            } catch (\Exception $e) {
                $this->logOrderSyncQueryException($tradeSn, (int) $attempt, $reason, $e);
                $syncedTrade = null;
            }

            if (!empty($syncedTrade) && self::STATUS_PAID === $syncedTrade['status']) {
                return $this->createPaidResult($syncedTrade);
            }

            $nextAttempt = $scheduleCurrentAttempt ? (int) $attempt : (int) $attempt + 1;
            $nextJob = $this->schedule($tradeSn, $nextAttempt, $reason);

            return $this->createWaitingResult(empty($syncedTrade) ? $trade : $syncedTrade, empty($nextJob) ? 0 : self::RETRY_DELAY_SECONDS);
        } finally {
            $this->getTradeSyncLock()->release($lockName);
        }
    }

    protected function makeJobName($tradeSn, $attempt, $reason)
    {
        return sprintf('WeChatAppVirtualPaymentOrderSyncJob_%s_%s_%s', $reason, $tradeSn, (int) $attempt);
    }

    protected function makeLockName($tradeSn)
    {
        return 'wechat_app_virtual_payment_sync_'.$tradeSn;
    }

    protected function normalizeReason($reason)
    {
        if (self::REASON_CLIENT_SUCCESS === $reason) {
            return self::REASON_CLIENT_SUCCESS;
        }

        return self::REASON_ORDER_CREATE;
    }

    protected function createPaidResult(array $trade)
    {
        return [
            'trade' => $trade,
            'isPaid' => true,
            'syncStatus' => self::SYNC_STATUS_PAID,
            'nextRetrySeconds' => 0,
        ];
    }

    protected function createWaitingResult(array $trade, $nextRetrySeconds)
    {
        return [
            'trade' => $trade,
            'isPaid' => false,
            'syncStatus' => self::SYNC_STATUS_WAITING,
            'nextRetrySeconds' => (int) $nextRetrySeconds,
        ];
    }

    protected function logOrderSyncQueryException($tradeSn, $attempt, $reason, \Exception $e)
    {
        try {
            $this->getLogger()->error('wechat_app_virtual_payment.order_sync_query.exception', [
                'tradeSn' => $tradeSn,
                'attempt' => (int) $attempt,
                'reason' => $reason,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);
        } catch (\Exception $loggerException) {
            // 日志不可用时不能影响订单同步重试。
        }
    }

    /**
     * @return PayService
     */
    protected function getPayService()
    {
        return $this->createService('Pay:PayService');
    }

    protected function getSchedulerService()
    {
        return $this->createService('Scheduler:SchedulerService');
    }

    protected function getTradeSyncLock()
    {
        return $this->biz['lock'];
    }
}

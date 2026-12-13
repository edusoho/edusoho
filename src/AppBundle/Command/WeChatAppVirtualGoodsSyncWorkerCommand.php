<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WeChatAppPlugin\Biz\VirtualGoods\Service\VirtualGoodsService;

class WeChatAppVirtualGoodsSyncWorkerCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('wechat-app:virtual-goods:sync-worker')
            ->setDescription('微信小程序虚拟道具同步执行器，建议由 crontab 每分钟唤醒')
            ->addOption('wechat-env', null, InputOption::VALUE_REQUIRED, '微信虚拟支付环境：0 正式，1 沙箱', '0')
            ->addOption('time-limit', null, InputOption::VALUE_REQUIRED, '本次 worker 最长运行秒数', '600')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, '微信任务等待时的短轮询间隔秒数', '3')
            ->addOption('batch-id', null, InputOption::VALUE_REQUIRED, '只处理指定批次，留空则处理当前环境最早的活动批次', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        try {
            $wechatEnv = $this->parseWechatEnv($input->getOption('wechat-env'));
            $options = [
                'timeLimit' => $this->parsePositiveInteger($input->getOption('time-limit'), 'time-limit'),
                'sleep' => $this->parseNonNegativeInteger($input->getOption('sleep'), 'sleep'),
            ];
            $batchId = trim((string) $input->getOption('batch-id'));
            if ('' !== $batchId) {
                $options['batchId'] = $batchId;
            }

            $result = $this->getVirtualGoodsService()->runSyncWorker($wechatEnv, $options);
            $output->writeln(empty($result['message']) ? '同步执行器运行完成' : $result['message']);
            $output->writeln('processed: '.(empty($result['processed']) ? 0 : (int) $result['processed']));

            return 0;
        } catch (\Exception $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return 1;
        }
    }

    private function parseWechatEnv($value)
    {
        $value = trim((string) $value);
        if (!in_array($value, ['0', '1'], true)) {
            throw new \InvalidArgumentException('wechat-env 必须是 0 或 1；0 正式，1 沙箱');
        }

        return (int) $value;
    }

    private function parsePositiveInteger($value, $name)
    {
        $value = trim((string) $value);
        if ('' === $value || !ctype_digit($value) || (int) $value <= 0) {
            throw new \InvalidArgumentException("{$name} 必须是正整数");
        }

        return (int) $value;
    }

    private function parseNonNegativeInteger($value, $name)
    {
        $value = trim((string) $value);
        if ('' === $value || !ctype_digit($value)) {
            throw new \InvalidArgumentException("{$name} 必须是非负整数");
        }

        return (int) $value;
    }

    /**
     * @return VirtualGoodsService
     */
    protected function getVirtualGoodsService()
    {
        return $this->createService('WeChatAppPlugin:VirtualGoods:VirtualGoodsService');
    }
}

<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WeChatAppPlugin\Biz\VirtualGoods\Service\VirtualGoodsService;

class WeChatAppVirtualGoodsSyncCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('wechat-app:virtual-goods:sync')
            ->setDescription('本地测试单个微信小程序虚拟道具同步')
            ->addArgument('targetType', InputArgument::REQUIRED, '商品规格类型：course 或 classroom')
            ->addArgument('targetId', InputArgument::REQUIRED, '商品规格ID')
            ->addOption('wechat-env', null, InputOption::VALUE_REQUIRED, '微信虚拟支付环境：0 正式，1 沙箱', '0')
            ->addOption('price', null, InputOption::VALUE_REQUIRED, '商品价格，单位：分；不传则从当前商品规格读取')
            ->setHelp(<<<'HELP'
本地测试单个微信小程序虚拟道具同步。

命令示例：
* 正式环境，按当前规格价格同步：app/console wechat-app:virtual-goods:sync course 331 --wechat-env=0 --env=dev
* 沙箱环境，按当前规格价格同步：app/console wechat-app:virtual-goods:sync course 331 --wechat-env=1 --env=dev
* 沙箱环境，指定价格为 1 分：app/console wechat-app:virtual-goods:sync classroom 25 --wechat-env=1 --price=1 --env=dev

注意：Symfony 的 --env 是应用运行环境，微信正式/沙箱环境请使用 --wechat-env。
HELP
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        try {
            $wechatEnv = $this->parseWechatEnv($input->getOption('wechat-env'));
            $targetType = $this->parseTargetType($input->getArgument('targetType'));
            $targetId = $this->parsePositiveInteger($input->getArgument('targetId'), 'targetId');
            $price = $this->resolvePrice($wechatEnv, $targetType, $targetId, $input->getOption('price'));

            $output->writeln('<info>开始同步微信小程序虚拟道具。</info>');
            $output->writeln("wechatEnv: {$wechatEnv}");
            $output->writeln("targetType: {$targetType}");
            $output->writeln("targetId: {$targetId}");
            $output->writeln("price: {$price}");

            $record = $this->getVirtualGoodsService()->syncAndPublish($wechatEnv, $targetType, $targetId, $price);
            $this->writeRecord($output, $record);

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

    private function parseTargetType($targetType)
    {
        $targetType = trim((string) $targetType);
        if (!in_array($targetType, [VirtualGoodsService::TARGET_TYPE_COURSE, VirtualGoodsService::TARGET_TYPE_CLASSROOM], true)) {
            throw new \InvalidArgumentException('targetType 必须是 course 或 classroom');
        }

        return $targetType;
    }

    private function parsePositiveInteger($value, $name)
    {
        $value = trim((string) $value);
        if ('' === $value || !ctype_digit($value) || (int) $value <= 0) {
            throw new \InvalidArgumentException("{$name} 必须是正整数");
        }

        return (int) $value;
    }

    private function resolvePrice($wechatEnv, $targetType, $targetId, $priceOption)
    {
        if (null !== $priceOption && '' !== trim((string) $priceOption)) {
            return $this->parsePositiveInteger($priceOption, 'price');
        }

        $candidates = $this->getVirtualGoodsService()->searchSyncCandidates([
            'env' => $wechatEnv,
            'targetType' => $targetType,
            'targetId' => $targetId,
        ], 0, 1);

        if (empty($candidates)) {
            throw new \InvalidArgumentException("未找到可同步商品规格，targetType: {$targetType}, targetId: {$targetId}");
        }

        $candidate = reset($candidates);
        if (!empty($candidate['error'])) {
            throw new \InvalidArgumentException('商品规格暂不可同步：'.$candidate['error']);
        }

        if (!isset($candidate['price'])) {
            throw new \InvalidArgumentException("未读取到商品规格价格，targetType: {$targetType}, targetId: {$targetId}");
        }

        return $this->parsePositiveInteger($candidate['price'], 'price');
    }

    private function writeRecord(OutputInterface $output, array $record)
    {
        $output->writeln('<info>同步结果：</info>');
        foreach ($this->getRecordOutputFields() as $field) {
            $output->writeln(sprintf('%s: %s', $field, $this->formatValue($this->getValue($record, $field))));
        }
    }

    private function getRecordOutputFields()
    {
        return [
            'productId',
            'targetType',
            'targetId',
            'price',
            'syncStatus',
            'syncErrcode',
            'syncErrmsg',
            'wechatUploadStatus',
            'publishStatus',
            'publishErrcode',
            'publishErrmsg',
            'wechatPublishStatus',
            'syncTaskStatus',
            'lastJobId',
            'lastMessage',
        ];
    }

    private function getValue(array $record, $field)
    {
        return array_key_exists($field, $record) ? $record[$field] : '';
    }

    private function formatValue($value)
    {
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }

    /**
     * @return VirtualGoodsService
     */
    protected function getVirtualGoodsService()
    {
        return $this->createService('WeChatAppPlugin:VirtualGoods:VirtualGoodsService');
    }
}

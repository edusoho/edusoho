<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WeChatAppPlugin\Biz\VirtualGoods\Service\VirtualGoodsService;

class WeChatAppVirtualGoodsQueryUploadCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('wechat-app:virtual-goods:query-upload')
            ->setDescription('本地查询微信小程序批量上传道具任务')
            ->addOption('wechat-env', null, InputOption::VALUE_REQUIRED, '微信虚拟支付环境：0 正式，1 沙箱', '0')
            ->addOption('product-id', null, InputOption::VALUE_REQUIRED, '只显示指定 productId 的上传结果')
            ->setHelp(<<<'HELP'
本地查询微信小程序批量上传道具任务，对应微信 query_upload_goods 接口。

命令示例：
* 查询正式环境上传任务：app/console wechat-app:virtual-goods:query-upload --wechat-env=0 --env=dev
* 查询沙箱环境上传任务：app/console wechat-app:virtual-goods:query-upload --wechat-env=1 --env=dev
* 只看某个 productId：app/console wechat-app:virtual-goods:query-upload --wechat-env=1 --product-id=vg1c1234567890abcdef123456 --env=dev

注意：Symfony 的 --env 是应用运行环境，微信正式/沙箱环境请使用 --wechat-env。
HELP
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        try {
            $wechatEnv = $this->parseWechatEnv($input->getOption('wechat-env'));
            $productId = trim((string) $input->getOption('product-id'));

            $output->writeln('<info>开始查询微信小程序批量上传道具任务。</info>');
            $output->writeln("wechatEnv: {$wechatEnv}");
            if ('' !== $productId) {
                $output->writeln("productId: {$productId}");
            }

            $result = $this->getVirtualGoodsService()->queryUploadGoods($wechatEnv);
            $this->writeUploadItems($output, $result, $productId);
            $output->writeln('raw: '.$this->encodeJson($result));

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

    private function writeUploadItems(OutputInterface $output, array $result, $productId)
    {
        $output->writeln(sprintf('errcode: %s', isset($result['errcode']) ? $result['errcode'] : ''));
        $output->writeln(sprintf('errmsg: %s', isset($result['errmsg']) ? $result['errmsg'] : ''));

        $items = empty($result['upload_item']) || !is_array($result['upload_item']) ? [] : $result['upload_item'];
        if ('' !== $productId) {
            $items = array_values(array_filter($items, function ($item) use ($productId) {
                return isset($item['id']) && $productId === (string) $item['id'];
            }));
        }

        if (empty($items)) {
            $output->writeln('<comment>未查询到匹配的上传道具结果。</comment>');

            return;
        }

        $output->writeln('<info>upload_item:</info>');
        foreach ($items as $index => $item) {
            $output->writeln(sprintf('#%d', $index + 1));
            foreach ($item as $key => $value) {
                $output->writeln(sprintf('%s: %s', $key, $this->formatValue($value)));
            }
        }
    }

    private function formatValue($value)
    {
        if (is_array($value)) {
            return $this->encodeJson($value);
        }

        return (string) $value;
    }

    private function encodeJson($value)
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return VirtualGoodsService
     */
    protected function getVirtualGoodsService()
    {
        return $this->createService('WeChatAppPlugin:VirtualGoods:VirtualGoodsService');
    }
}

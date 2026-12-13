<?php

namespace AppBundle\Command;

use Codeages\Biz\Pay\Service\PayService;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class PayOrderSyncCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('pay:order-sync')
            ->addArgument('tradeSn', InputArgument::REQUIRED, 'tradeSn')
            ->setDescription('sync order status from pay.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $tradeSn = $input->getArgument('tradeSn');
        $output->writeln('sync order status from pay: '. $tradeSn);

        $trade = $this->getPayService()->queryTradeFromPlatform($tradeSn);

        $output->writeln('trade: '. json_encode($trade));
        $output->writeln('sync order status from pay finished.');
    }

    /**
     * @return PayService
     */
    private function getPayService()
    {
        return $this->getBiz()->service('Pay:PayService');
    }
}
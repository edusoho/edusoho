<?php

namespace AppBundle\Command;

use AppBundle\Common\ConvertIpToolkit;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Topxia\Service\Common\ServiceKernel;

class TestIp2RegionCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('util:test-ip2region')
            ->addArgument('ip', InputArgument::REQUIRED, 'IP地址, 如 124.160.104.78')
            ->setDescription('将ip转换为地理位置');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $ip = $input->getArgument('ip');
        $region = ConvertIpToolkit::convertIp($ip);
        $output->writeln('<info>IP地址: '.$ip.', 地址位置: '.$region.'</info>');
        $isForeign = $this->getIpService()->isForeignIp($ip);
        $output->writeln('<info>是否海外IP: '.($isForeign ? '是' : '否').'</info>');
    }

    protected function getIpService()
    {
        return ServiceKernel::instance()->createService('System:IpService');
    }
}

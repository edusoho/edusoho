<?php

namespace AppBundle\Command;

use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\Util\DingTalkNotifier;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SmsDefenceNotifyCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;

    protected function configure()
    {
        $this->setName('sms-defence-notify')
            ->setDescription('短信防刷通知')
            ->addArgument('access-token', InputArgument::REQUIRED, '钉钉机器人 webhook access_token')
            ->addOption('total-count', null, InputOption::VALUE_OPTIONAL, '总发送次数下限（低于则不通知）', 10)
            ->addOption('denied-rate', null, InputOption::VALUE_OPTIONAL, '拦截率阈值（%），达到或超过则告警', 20)
            ->addOption('sent-rate', null, InputOption::VALUE_OPTIONAL, '发送率阈值（%），低于则告警', 70)
            ->addOption('used-rate', null, InputOption::VALUE_OPTIONAL, '验证码填写率阈值（%），低于则告警', 50);
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $logger->pushHandler(new StreamHandler("{$biz['log_directory']}/sms-defence-notify.log", Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $thresholds = [
            'totalCount' => (int) $input->getOption('total-count'),
            'deniedRate' => (int) $input->getOption('denied-rate'),
            'sentRate' => (int) $input->getOption('sent-rate'),
            'usedRate' => (int) $input->getOption('used-rate'),
        ];

        $stats = $this->getSmsDefenceService()->statsLatest(10*60);

        if ($stats['totalCount'] < $thresholds['totalCount']) {
            $this->logger->info("短信防刷通知：总发送 {$stats['totalCount']} 次，不足 {$thresholds['totalCount']} 次，不发送通知");
            return;
        }

        $deniedRate = number_format($stats['deniedCount'] / $stats['totalCount'] * 100, 2, '.', '');
        $sentRate = number_format($stats['sentCount'] / $stats['totalCount'] * 100, 2, '.', '');
        $usedRate = number_format($stats['usedCount'] / $stats['totalCount'] * 100, 2, '.', '');

        if ($deniedRate < $thresholds['deniedRate'] && $sentRate >= $thresholds['sentRate'] && $usedRate >= $thresholds['usedRate']) {
            $this->logger->info('短信防刷通知：指标正常，不发送通知');
            return;
        }

        $markdown = "# 短信防刷告警通知\n";
        $markdown .= "过去 10 分钟：\n";
        $markdown .= "* 总发送：{$stats['totalCount']}\n";
        $markdown .= "* 拦截次数：{$stats['deniedCount']}\n";
        $markdown .= "* 发送次数：{$stats['sentCount']}\n";
        $markdown .= "* 验证码填写次数：{$stats['usedCount']}\n";
        $markdown .= "---\n";
        $markdown .= "* 拦截率：{$deniedRate} %\n";
        $markdown .= "* 发送率：{$sentRate} %\n";
        $markdown .= "* 验证码填写率：{$usedRate} %\n";

        $accessToken = $input->getArgument('access-token');
        $notifier = new DingTalkNotifier();
        $notifier->send($accessToken, '短信防刷告警通知', $markdown);
    }

    /**
     * @return SmsDefenceService
     */
    protected function getSmsDefenceService()
    {
        return $this->getServiceKernel()->createService('SmsDefence:SmsDefenceService');
    }
}
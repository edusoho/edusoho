<?php

namespace AppBundle\Command;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class DeleteExpiredTokenCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;
    protected function configure()
    {
        // 1767196800
        $this->setName('support:delete-expired-token')
            ->addArgument('before-timestamp', InputArgument::REQUIRED, '删除这个时间点之前的数据')
            ->addArgument('limit', InputArgument::REQUIRED, '删除的条数')
            ->addOption(
                'real',
                InputArgument::OPTIONAL
            )
            ->setDescription('删除被刷的 Token.');
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $logger = new Logger('DeleteExpiredTokenCommand > ');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $real = $input->getOption('real');
        $limit = $input->getArgument('limit') ?? 1000;
        $beforeTimestamp = $input->getArgument('before-timestamp');
        $beforeTimeFormated = date('Y-m-d H:i:s', $beforeTimestamp);
        $this->logger->info("before time: $beforeTimeFormated, limit: $limit");
        
        if ($real) {
            $this->createService('User:TokenService')->deleteExpiredTokens($limit);
            // $db = $this->getBiz()['db'];
            // $sql = "DELETE FROM user_token WHERE createdTime < ? AND userId = 0 AND (type = 'mobile_login' OR type = 'refreshToken' ) LIMIT {$limit};";
            // $this->logger->info("execute sql: $sql");
            // $deleted = $db->executeQuery($sql, [$beforeTimestamp]);
        }
    }
}
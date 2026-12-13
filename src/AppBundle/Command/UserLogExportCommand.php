<?php

namespace AppBundle\Command;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class UserLogExportCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;

    protected function configure()
    {
        $this->setName('export-user-log')
            ->addArgument('nicknames', InputArgument::REQUIRED, '用户名，多个以逗号隔开')
            ->addArgument('csv-file', InputArgument::REQUIRED, '导出 CSV 文件路径')
            ->setDescription('导出用户登录记录');
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $nicknames = $input->getArgument('nicknames');
        $nicknames = explode(',', $nicknames);
        $csvFile = $input->getArgument('csv-file');
        $db = $this->getBiz()['db'];

        $users = [];
        foreach ($nicknames as $nickname) {
            $sql = "SELECT * FROM user WHERE nickname = '{$nickname}'";
            $user = $db->fetchAssoc($sql);
            if (empty($user)) {
                $this->logger->error("用户 {$nickname} 不存在");
                return ;
            }
            $users[] = $user;
        }

        $fp = fopen($csvFile, 'w');
        if ($fp === false) {
            $this->logger->error("无法打开 CSV 文件进行写入: {$csvFile}");
            return;
        }

        $headers = [
            '用户名',
            '登录时间',
            '登录IP',
        ];
        fputcsv($fp, $headers);

        foreach ($users as $user) {
            $this->logger->info("正在查询 {$user['nickname']} 的日志");
            $sql = "SELECT * FROM log_v8 WHERE userId = {$user['id']} AND (module = 'user') AND (action = 'login_success')";
            $rows = $db->fetchAll($sql);
            $count = count($rows);
            $this->logger->info("查询到 {$count} 条日志");
            foreach ($rows as $row) {
                var_dump($row);
                fputcsv($fp, [
                    $user['nickname'],
                    date('Y-m-d H:i:s', $row['createdTime']),
                    $row['ip'],
                ]);
            }
        }
        fclose($fp);
        $this->logger->info('导出完成');
    }
}
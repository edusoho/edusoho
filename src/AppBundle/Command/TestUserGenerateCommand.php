<?php

namespace AppBundle\Command;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class TestUserGenerateCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;

    protected function configure()
    {
        $this->setName('test-user-generate')
            ->setDescription('测试用户生成，用于性能测试')
            ->addArgument('startId', InputArgument::REQUIRED, '开始的用户 ID')
            ->addArgument('endId', InputArgument::REQUIRED, '结束的用户 ID');
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $logger->pushHandler(new StreamHandler("{$biz['log_directory']}/test-user-generate.log", Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $db = $this->getBiz()['db'];
        if (method_exists($db, 'getConfiguration') && null !== $db->getConfiguration()) {
            // 长时间批量写入时关闭 SQL logger，避免调试日志不断堆积占用内存
            $db->getConfiguration()->setSQLLogger(null);
        }
        $startId = (int) $input->getArgument('startId');
        $endId = (int) $input->getArgument('endId');

        if ($startId > $endId) {
            $this->logger->error('开始的用户 ID 不能大于结束的用户 ID');
            return 1;
        }

        if ($startId > 10000000) {
            $this->logger->error('开始的用户 ID 不能大于 1000 万');
            return 1;
        }

        if ($endId > 10000000) {
            $this->logger->error('结束的用户 ID 不能大于 1000 万');
            return 1;
        }

        if ($startId < 1) {
            $this->logger->error('开始的用户 ID 不能小于 1');
            return 1;
        }

        $prefix = 'test_user_';
        

        $batchSize = 1000;
        $now = time();
        // 密码为 kaifazhe00
        $password = 'w4SFvOd6Nhw9wtbUqITE4HK+qa4ucCCXT5MKV1bgA/I=';
        $salt = '7jc5561toeck844kc8k4wggkcoggocs';
        $inserted = 0;

        $db->beginTransaction();

        try {
            $userInsertSql = 'INSERT INTO user (email, verifiedMobile, password, salt, locale, nickname, type, roles, createdIp, createdTime, updatedTime, orgId, orgCode, uuid, passwordInit, showable, isStudent, passwordChanged) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $profileInsertSql = 'INSERT INTO user_profile (id, gender, mobile) VALUES (?, ?, ?)';

            $userStmt = $db->prepare($userInsertSql);
            $profileStmt = $db->prepare($profileInsertSql);

            for ($currentId = $startId; $currentId <= $endId; $currentId++) {
                // 用户后缀保持 7 位，避免在循环中覆盖计数变量
                $idSuffix = str_pad((string) $currentId, 7, '0', STR_PAD_LEFT);
                $email = "{$prefix}{$idSuffix}@example.com";
                $mobile = "1234{$idSuffix}";
                $nickname = "{$prefix}{$idSuffix}";
                $uuid = sha1(uniqid('', true).mt_rand());

                $userStmt->execute([
                    $email,
                    $mobile,
                    $password,
                    $salt,
                    'zh_CN',
                    $nickname,
                    'import',
                    '|ROLE_USER|',
                    '127.0.0.1',
                    $now,
                    $now,
                    '1',
                    '1.',
                    $uuid,
                    '1',
                    1,
                    1,
                    1,
                ]);

                $userId = $db->lastInsertId();
                $profileStmt->execute([$userId, 'secret', $mobile]);

                ++$inserted;

                if (0 === $inserted % $batchSize) {
                    $db->commit();
                    $this->logger->info("已生成 {$inserted} 个测试用户");
                    gc_collect_cycles();
                    $db->beginTransaction();
                }
            }

            $db->commit();
            $this->logger->info("测试用户生成完成，共 {$inserted} 个");
        } catch (\Exception $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            $this->logger->error(sprintf('测试用户生成失败：%s', $e->getMessage()));

            return 1;
        }

        return 0;
    }
}
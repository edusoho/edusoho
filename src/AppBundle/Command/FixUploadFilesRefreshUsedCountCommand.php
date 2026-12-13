<?php

namespace AppBundle\Command;

use AppBundle\Common\ArrayToolkit;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class FixUploadFilesRefreshUsedCountCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;
    protected function configure()
    {
        $this->setName('fix:upload-files-refresh-used-count')
            ->addOption(
                'real',
                InputArgument::OPTIONAL
            )
            ->setDescription('修复云文件的使用次数');
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $logger->pushHandler(new StreamHandler("{$biz['log_directory']}/fix-upload-files-refresh-used-count.log", Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $real = $input->getOption('real');
        $db = $this->getBiz()['db'];

        $sql = "SELECT id, targetType, status, filename, ext, type, usedCount, createdTime FROM upload_files WHERE (targetType <> 'attachment') AND (storage = 'cloud')";
        $rows = $db->fetchAll($sql);
        $count = count($rows);
        $this->logger->info("共查询到 {$count} 条数据");

        $needUpdateCount = 0;

        $sql = "SELECT * FROM activity_download";
        $downloads = $db->fetchAll($sql);
        $downloadFileIdsList = ArrayToolkit::column($downloads, 'fileIds');
        $downloadIds = [];
        foreach ($downloadFileIdsList as $downloadFileIdsItem) {
            $downloadIds = array_merge($downloadIds, json_decode($downloadFileIdsItem));
        }

        $downloadIdsMap = array_count_values($downloadIds);

        foreach ($rows as $row) {
            if ($row['usedCount'] > 0) {
                continue ;
            }

            if (isset($downloadIdsMap[$row['id']]) && $downloadIdsMap[$row['id']] > 0) {
                var_dump($downloadIdsMap[$row['id']]);
            }

            $time = date('Y-m-d H:i:s', $row['createdTime']);
            if ($row['type'] == 'video') {
                $sql = "SELECT COUNT(*) FROM activity_video WHERE mediaId = {$row['id']}";
                $count = $db->fetchColumn($sql);
            } else if ($row['type'] == 'audio') {
                $sql = "SELECT COUNT(*) FROM activity_audio WHERE mediaId = {$row['id']}";
                $count = $db->fetchColumn($sql);
            } else if ($row['type'] == 'ppt') {
                $sql = "SELECT COUNT(*) FROM activity_ppt WHERE mediaId = {$row['id']}";
                $count = $db->fetchColumn($sql);
            } else if ($row['type'] == 'document') {
                $sql = "SELECT COUNT(*) FROM activity_doc WHERE mediaId = {$row['id']}";
                $count = $db->fetchColumn($sql);
            } else if ($row['type'] == 'flash') {
                $sql = "SELECT COUNT(*) FROM activity_flash WHERE mediaId = {$row['id']}";
                $count = $db->fetchColumn($sql);
//            } else if ($row['type'] == 'other' || $row['type'] == 'image') {
//                $sql = "SELECT COUNT(*) FROM activity_download WHERE mediaId = {$row['id']}";
//                $count = $db->fetchColumn($sql);
            } else {
                $this->logger->info("IGNORE: {$row['id']}\t{$row['filename']}\t{$row['type']}\t{$row['usedCount']}\t$time");
                continue ;
            }

            if ($count != $row['usedCount']) {
                $needUpdateCount ++;
                $this->logger->warn("[{$row['usedCount']}---{$count}]\t{$row['type']}\t{$row['id']}\t{$row['filename']}\t$time");
                if ($real) {
                    $db->update('upload_files', array(
                        'usedCount' => $count
                    ), array(
                        'id' => $row['id']
                    ));
                }
            }
        }
        $this->logger->info("共需要更新 {$needUpdateCount} 条数据");
    }
}
<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Convert user approval image paths to paths relative to app/.
 */
class NormalizeUserApprovalImagePathCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('util:normalize-user-approval-image-path')
            ->setDescription('将实名认证图片路径转换为相对于 app/ 的路径，适用于迁移后的存量数据')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, '只统计，不更新数据库');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $db = $this->getBiz()['db'];
        $rows = $db->fetchAll("SELECT id, faceImg, backImg FROM user_approval WHERE faceImg LIKE '%/app/data/private_files/approval/%' OR backImg LIKE '%/app/data/private_files/approval/%'");
        $updated = 0;

        foreach ($rows as $row) {
            $fields = array();
            $faceImg = $this->normalizePath($row['faceImg']);
            $backImg = $this->normalizePath($row['backImg']);

            if ($faceImg !== $row['faceImg']) {
                $fields['faceImg'] = $faceImg;
            }
            if ($backImg !== $row['backImg']) {
                $fields['backImg'] = $backImg;
            }
            if (empty($fields)) {
                continue;
            }

            ++$updated;
            if (!$input->getOption('dry-run')) {
                $db->update('user_approval', $fields, array('id' => $row['id']));
            }
        }

        $output->writeln(sprintf('<info>%s %d 条实名认证记录。</info>', $input->getOption('dry-run') ? '待处理' : '已处理', $updated));

        return 0;
    }

    protected function normalizePath($path)
    {
        $marker = '/app/data/private_files/approval/';
        $position = strpos($path, $marker);
        if (false === $position) {
            return $path;
        }

        return substr($path, $position + strlen('/app/'));
    }
}

<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

use Symfony\Component\Console\Output\OutputInterface;

class DeleteActivityCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('activity:delete')
            ->setDescription('手动删除活动及关联的直播记录')
            ->addArgument('activityIds', InputArgument::REQUIRED, '活动ID，多个用逗号分隔');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $ids = array_map('intval', explode(',', $input->getArgument('activityIds')));

        foreach ($ids as $id) {
            $output->writeln("开始删除活动 ID: {$id}");

            try {
                $activity = $this->getBiz()->service('Activity:ActivityService')->getActivity($id);
                if (empty($activity)) {
                    $output->writeln("  活动 {$id} 不存在，跳过");
                    continue;
                }

                $output->writeln("  类型: {$activity['mediaType']}, 课程ID: {$activity['fromCourseId']}");
                $this->getBiz()->service('Activity:ActivityService')->deleteActivity($id);
                $output->writeln("  活动 {$id} 删除成功");
            } catch (\Exception $e) {
                $output->writeln("  活动 {$id} 删除失败: {$e->getMessage()}");
            }
        }

        $output->writeln('完成');
    }
}
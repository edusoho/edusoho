<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SyncCourseGoodsSpecsImagesCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('util:sync-course-goods-specs-images')
            ->setDescription('同步课程商品规格封面为商品封面，用于修复旧数据中 App 我的订单封面与 PC 课程封面不一致的问题')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, '只统计将要同步的数据，不实际更新')
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, '每批处理的课程商品数量', 100)
            ->addOption('goods-id', null, InputOption::VALUE_REQUIRED, '只同步指定课程商品 ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $dryRun = (bool) $input->getOption('dry-run');
        $batchSize = max(1, (int) $input->getOption('batch-size'));
        $goodsId = $input->getOption('goods-id');

        $output->writeln(sprintf(
            '<info>Start syncing course goods specs images. dry-run: %s, batch-size: %d%s</info>',
            $dryRun ? 'yes' : 'no',
            $batchSize,
            empty($goodsId) ? '' : ', goods-id: '.$goodsId
        ));

        $stats = [
            'goods' => 0,
            'specs' => 0,
            'updated' => 0,
            'same' => 0,
            'skippedEmptyGoodsImages' => 0,
        ];

        if (!empty($goodsId)) {
            $goods = $this->getGoodsService()->getGoods($goodsId);
            if (empty($goods) || 'course' !== $goods['type']) {
                $output->writeln('<error>Course goods not found.</error>');

                return 1;
            }

            $this->syncGoodsSpecsImages($goods, $dryRun, $stats, $output);
            $this->printStats($stats, $dryRun, $output);

            return 0;
        }

        $total = $this->getGoodsService()->countGoods(['type' => 'course']);
        for ($offset = 0; $offset < $total; $offset += $batchSize) {
            $goodsList = $this->getGoodsService()->searchGoods(
                ['type' => 'course'],
                ['id' => 'ASC'],
                $offset,
                $batchSize
            );

            foreach ($goodsList as $goods) {
                $this->syncGoodsSpecsImages($goods, $dryRun, $stats, $output);
            }

            $output->writeln(sprintf('Processed course goods: %d/%d', min($offset + $batchSize, $total), $total));
        }

        $this->printStats($stats, $dryRun, $output);

        return 0;
    }

    private function syncGoodsSpecsImages($goods, $dryRun, array &$stats, OutputInterface $output)
    {
        ++$stats['goods'];

        if (empty($goods['images'])) {
            ++$stats['skippedEmptyGoodsImages'];
            $output->writeln(sprintf('<comment>Skip goods #%s because goods images is empty.</comment>', $goods['id']));

            return;
        }

        $specsList = $this->getGoodsService()->findGoodsSpecsByGoodsId($goods['id']);
        foreach ($specsList as $specs) {
            ++$stats['specs'];

            if ($this->isSameImages($goods['images'], empty($specs['images']) ? [] : $specs['images'])) {
                ++$stats['same'];
                continue;
            }

            ++$stats['updated'];
            $output->writeln(sprintf(
                '%s specs #%s of goods #%s: %s -> %s',
                $dryRun ? '[dry-run]' : 'Update',
                $specs['id'],
                $goods['id'],
                json_encode(empty($specs['images']) ? [] : $specs['images']),
                json_encode($goods['images'])
            ));

            if (!$dryRun) {
                $this->getGoodsService()->updateGoodsSpecs($specs['id'], ['images' => $goods['images']]);
            }
        }
    }

    private function isSameImages($left, $right)
    {
        $left = $this->sortArrayRecursive($left);
        $right = $this->sortArrayRecursive($right);

        return json_encode($left) === json_encode($right);
    }

    private function sortArrayRecursive($array)
    {
        if (!is_array($array)) {
            return $array;
        }

        ksort($array);
        foreach ($array as &$value) {
            $value = $this->sortArrayRecursive($value);
        }

        return $array;
    }

    private function printStats(array $stats, $dryRun, OutputInterface $output)
    {
        $output->writeln('<info>Done.</info>');
        $output->writeln(sprintf('Course goods scanned: %d', $stats['goods']));
        $output->writeln(sprintf('Goods specs scanned: %d', $stats['specs']));
        $output->writeln(sprintf('%s specs: %d', $dryRun ? 'Would update' : 'Updated', $stats['updated']));
        $output->writeln(sprintf('Already same specs: %d', $stats['same']));
        $output->writeln(sprintf('Skipped empty goods images: %d', $stats['skippedEmptyGoodsImages']));
    }

    /**
     * @return \Biz\Goods\Service\GoodsService
     */
    private function getGoodsService()
    {
        return $this->createService('Goods:GoodsService');
    }
}

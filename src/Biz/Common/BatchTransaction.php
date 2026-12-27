<?php

namespace Biz\Common;

use Codeages\Biz\Framework\Context\Biz;
use Doctrine\DBAL\Connection;

class BatchTransaction
{
    /**
     * @var Biz
     */
    private $biz;

    public function __construct(Biz $biz)
    {
        $this->biz = $biz;
    }

    /**
     * 在独立事务中执行单条批量项。
     *
     * 当外部已经存在事务（例如控制器或测试用例的事务）时，开启 savepoint，
     * 使业务服务内部的嵌套事务回滚不会污染外层事务状态。
     *
     * @return mixed
     */
    public function run(\Closure $callback)
    {
        $connection = $this->biz['db'];
        $previousSavepoints = $connection->getNestTransactionsWithSavepoints();
        $supportsSavepoints = $connection->getDatabasePlatform()->supportsSavepoints();
        $nestingLevel = $connection->getTransactionNestingLevel();
        $savepointsToggled = false;

        if ($supportsSavepoints && !$previousSavepoints) {
            $this->setNestTransactionsWithSavepoints($connection, true);
            $savepointsToggled = true;
        }

        try {
            $connection->beginTransaction();
            $itemNestingLevel = $connection->getTransactionNestingLevel();

            $result = $callback();

            if ($connection->getTransactionNestingLevel() !== $itemNestingLevel) {
                throw new \RuntimeException('Batch transaction nesting level was changed by the item callback.');
            }

            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            while ($connection->getTransactionNestingLevel() > $nestingLevel) {
                try {
                    $connection->rollBack();
                } catch (\Throwable $rollbackException) {
                    break;
                }
            }

            throw $e;
        } finally {
            if ($savepointsToggled) {
                $this->setNestTransactionsWithSavepoints($connection, $previousSavepoints);
            }
        }
    }

    private function setNestTransactionsWithSavepoints(Connection $connection, $enabled)
    {
        if (0 === $connection->getTransactionNestingLevel()) {
            $connection->setNestTransactionsWithSavepoints($enabled);

            return;
        }

        $property = new \ReflectionProperty(Connection::class, '_nestTransactionsWithSavepoints');
        $property->setAccessible(true);
        $property->setValue($connection, (bool) $enabled);
    }
}

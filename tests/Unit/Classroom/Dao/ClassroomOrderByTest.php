<?php

namespace Tests\Unit\Classroom\Dao;

use Biz\Classroom\Dao\Impl\ClassroomDaoImpl;
use Biz\Classroom\Dao\Impl\ClassroomMemberDaoImpl;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Dao\Connection;
use Codeages\Biz\Framework\Dao\DaoException;
use Codeages\Biz\Framework\Dao\GeneralDaoInterface;
use Doctrine\DBAL\Driver\PDOMySql\Driver;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\Platforms\MySqlPlatform;
use PHPUnit\Framework\TestCase;

class ClassroomOrderByTest extends TestCase
{
    /**
     * @dataProvider invalidOrderBys
     */
    public function testRejectsInvalidOrderByBeforeQuery($conditions, $orderBy)
    {
        list($dao, $connection) = $this->createDao();
        $connection->expects($this->never())->method('executeQuery');
        $this->expectException(DaoException::class);

        $dao->search($conditions, $orderBy, 0, 9);
    }

    public function invalidOrderBys()
    {
        $cases = [];
        $directions = [
            'statement delimiter' => ';SELECT 1',
            'comment' => 'DESC /* invalid direction */',
            'expression' => 'DESC, (SELECT 1)',
            'trailing token' => 'DESC NULLS LAST',
            'leading whitespace' => ' DESC',
            'trailing whitespace' => 'DESC ',
            'empty' => '',
            'array' => ['DESC'],
            'integer' => 1,
            'boolean' => true,
            'null' => null,
        ];
        foreach ([0, 1, 7] as $days) {
            foreach (['studentNum', 'rating'] as $field) {
                foreach ($directions as $label => $direction) {
                    $cases["{$field}/{$days}/{$label}"] = [['lastDays' => $days], [$field => $direction]];
                }
                $cases["{$field}/{$days}/invalid secondary field"] = [['lastDays' => $days], [$field => 'DESC', 'unknown' => 'ASC']];
                $cases["{$field}/{$days}/invalid secondary direction"] = [['lastDays' => $days], [$field => 'DESC', 'id' => 'DESC /* invalid */']];
            }
        }
        $cases['unknown field'] = [[], ['unknown' => 'DESC']];
        $cases['non-array orderBy'] = [[], 'studentNum'];

        return $cases;
    }

    /**
     * @dataProvider validOrderBys
     */
    public function testPreservesValidSortingPaginationAndStatistics($conditions, $orderBy, $expectedOrder, $rows, $expectedRows, $columns)
    {
        list($dao, $connection) = $this->createDao();
        $statement = $this->getMockBuilder(Statement::class)->getMock();
        $statement->method('fetchAll')->willReturn($rows);
        $connection->expects($this->once())->method('executeQuery')
            ->with($this->callback(function ($sql) use ($expectedOrder, $columns) {
                if ('' === $expectedOrder) {
                    $this->assertNotContains('ORDER BY', $sql);
                } else {
                    $this->assertContains('ORDER BY '.$expectedOrder.' LIMIT 9 OFFSET 9', $sql);
                }
                $this->assertContains('LIMIT 9 OFFSET 9', $sql);
                if ($columns) {
                    $this->assertStringStartsWith('SELECT id, title FROM classroom', $sql);
                }

                return true;
            }))
            ->willReturn($statement);

        $this->assertSame($expectedRows, $dao->search($conditions, $orderBy, 9, 9, $columns));
    }

    public function validOrderBys()
    {
        $cases = [];
        foreach (['ASC', 'DESC', 'asc', 'desc'] as $direction) {
            $normalized = strtoupper($direction);
            foreach ([1, 7] as $days) {
                $cases["students/{$days}/{$direction}"] = [
                    ['lastDays' => $days], ['studentNum' => $direction], 'classroom_member.studentNumCount '.$normalized,
                    [['id' => 1, 'studentNumCount' => 3], ['id' => 2, 'studentNumCount' => null]],
                    [['id' => 1, 'studentNumCount' => 3, 'studentNum' => 3], ['id' => 2, 'studentNumCount' => null, 'studentNum' => 0]], [],
                ];
                $cases["rating/{$days}/{$direction}"] = [
                    ['lastDays' => $days], ['rating' => $direction], 'classroom_review.rating_avg '.$normalized,
                    [['id' => 1, 'rating_avg' => '4.5'], ['id' => 2, 'rating_avg' => null]],
                    [['id' => 1, 'rating_avg' => '4.5', 'rating' => '4.5'], ['id' => 2, 'rating_avg' => null, 'rating' => 0]], [],
                ];
            }
            foreach ([[], ['lastDays' => 0], ['lastDays' => -1]] as $index => $conditions) {
                $cases["ordinary/{$index}/{$direction}"] = [$conditions, ['studentNum' => $direction], 'studentNum '.$normalized, [], [], []];
            }
        }
        $cases['empty sorting'] = [[], [], '', [], [], []];
        $cases['columns'] = [[], ['createdTime' => 'DESC'], 'createdTime DESC', [['id' => 3, 'title' => 'A']], [['id' => 3, 'title' => 'A']], ['id', 'title']];
        $cases['recommended multiple fields'] = [[], ['recommendedSeq' => 'ASC', 'recommendedTime' => 'DESC', 'createdTime' => 'DESC'], 'recommendedSeq ASC, recommendedTime DESC, createdTime DESC', [], [], []];
        $cases['hot multiple fields'] = [[], ['hotSeq' => 'DESC', 'studentNum' => 'DESC', 'id' => 'DESC'], 'hotSeq DESC, studentNum DESC, id DESC', [], [], []];
        $cases['hot time-range priority'] = [['lastDays' => 7], ['hotSeq' => 'DESC', 'studentNum' => 'DESC', 'id' => 'DESC'], 'classroom_member.studentNumCount DESC', [], [], []];
        $cases['student priority over rating'] = [['lastDays' => 7], ['rating' => 'ASC', 'studentNum' => 'DESC'], 'classroom_member.studentNumCount DESC', [], [], []];

        return $cases;
    }

    private function createDao()
    {
        // Keep the real query builder; intercept only database I/O and fail closed on connections.
        $connection = $this->getMockBuilder(Connection::class)
            ->setConstructorArgs([['platform' => new MySqlPlatform()], new Driver()])
            ->setMethods(['connect', 'executeQuery'])
            ->getMock();
        $connection->method('connect')->will($this->throwException(new \LogicException('Database connections are forbidden in this test.')));
        $biz = new Biz();
        $biz['db'] = $connection;
        $dao = $this->getMockBuilder(ClassroomDaoImpl::class)
            ->setConstructorArgs([$biz])
            ->setMethods(['getClassroomMemberDao', 'getClassroomReviewDao'])
            ->getMock();
        $dao->method('getClassroomMemberDao')->willReturn(new ClassroomMemberDaoImpl($biz));
        $reviewDao = $this->getMockBuilder(GeneralDaoInterface::class)->getMock();
        $reviewDao->method('table')->willReturn('classroom_review');
        $dao->method('getClassroomReviewDao')->willReturn($reviewDao);

        return [$dao, $connection];
    }
}

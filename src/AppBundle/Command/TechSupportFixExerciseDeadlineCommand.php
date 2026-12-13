<?php

namespace AppBundle\Command;

use Biz\Classroom\Service\ClassroomService;
use Biz\ItemBankExercise\Service\ExerciseMemberService;
use Biz\ItemBankExercise\Service\ExerciseService;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TechSupportFixExerciseDeadlineCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;

    protected function configure()
    {
        $this->setName('tech-support:fix-exercise-deadline')
            ->setDescription('修复题库练习 bind_join 学员 deadline 为 0 的历史数据')
            ->addArgument('exerciseId', InputArgument::REQUIRED, '题库练习ID')
            ->addOption('real', null, InputOption::VALUE_NONE, '真正执行修复；不加则只做预检查')
            ->setHelp(<<<'HELP'
修复题库练习 bind_join 学员 deadline 为 0 的历史数据。

命令会逐条查找通过班级加入且 deadline 异常的题库练习学员，将学员 deadline 修复为该用户在题库绑定班级中的最长有效期，并输出每条处理日志和进度。

命令示例：
* 预检查：app/console tech-support:fix-exercise-deadline 123 --env=prod
* 真正修复：app/console tech-support:fix-exercise-deadline 123 --real --env=prod
HELP
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $exerciseId = $this->parsePositiveInteger($input->getArgument('exerciseId'), 'exerciseId');

        $this->log("开始修复题库练习 #{$exerciseId} bind_join 学员的 deadline");

        $total = $this->countCandidateMembers($exerciseId);
        if (0 === $total) {
            $this->log("题库练习 #{$exerciseId} 没有需要修复的学员");

            return 0;
        }

        $real = $input->getOption('real');
        $handledMemberIds = [];
        $processedCount = 0;
        $fixedCount = 0;
        $this->log("题库练习 #{$exerciseId} 找到 {$total} 条待检查的学员记录");

        while ($processedCount < $total) {
            $members = $this->findNextCandidateMembers($exerciseId, $handledMemberIds);
            if (empty($members)) {
                break;
            }
            foreach ($members as $member) {
                $handledMemberIds[] = (int) $member['id'];
                ++$processedCount;

                $this->log("处理进度: {$processedCount}/{$total}");
                $classroomMemberDeadline = $this->findMaxClassroomMemberDeadline($member);
                if (empty($classroomMemberDeadline)) {
                    $this->log(sprintf(
                        '跳过学员: member_id=%d, user_id=%d, exercise_id=%d，未找到对应的班级成员有效期',
                        $member['id'],
                        $member['userId'],
                        $member['exerciseId']
                    ), 'warning', $member);

                    continue;
                }

                $newDeadline = (int) $classroomMemberDeadline['deadline'];
                $classroom = $this->getClassroomService()->getClassroom($classroomMemberDeadline['classroomId']);
                $classroomTitle = empty($classroom) ? '' : $classroom['title'];
                $this->log(sprintf(
                    '待修复学员: member_id=%d, user_id=%d, exercise_id=%d, classroom_id=%d (%s), old_deadline=%d, new_deadline=%d',
                    $member['id'],
                    $member['userId'],
                    $member['exerciseId'],
                    $classroomMemberDeadline['classroomId'],
                    $classroomTitle,
                    $member['deadline'],
                    $newDeadline
                ), 'info', ['member' => $member, 'classroomMember' => $classroomMemberDeadline, 'classroom' => $classroom, 'newDeadline' => $newDeadline]);

                if (!$real) {
                    $this->log("member_id={$member['id']} 预检查通过，未执行更新", 'warning', ['member' => $member, 'newDeadline' => $newDeadline]);

                    continue;
                }

                $updatedMember = $this->fixMemberDeadline($member, $newDeadline);
                if (!empty($updatedMember) && (int) $updatedMember['deadline'] === $newDeadline) {
                    ++$fixedCount;
                    $this->log("member_id={$member['id']} 修复成功", 'info', ['before' => $member, 'after' => $updatedMember]);
                } else {
                    $this->log("member_id={$member['id']} 未更新，可能已被其他进程处理", 'warning', ['before' => $member, 'after' => $updatedMember]);
                }
            }
        }

        if (!$real) {
            $this->log('当前未加 --real，不会真正修复 deadline。', 'warning');

            return 0;
        }

        $this->log("修复完成，共处理 {$processedCount}/{$total} 条记录，成功更新 {$fixedCount} 条记录");

        return 0;
    }

    private function countCandidateMembers($exerciseId)
    {
        return $this->getExerciseMemberService()->count($this->getCandidateConditions($exerciseId));
    }

    private function findNextCandidateMembers($exerciseId, array $handledMemberIds)
    {
        $conditions = $this->getCandidateConditions($exerciseId);
        if (!empty($handledMemberIds)) {
            $conditions['excludeIds'] = $handledMemberIds;
        }

        return $this->getExerciseMemberService()->search($conditions, ['createdTime' => 'ASC'], 0, 1000);
    }

    private function getCandidateConditions($exerciseId)
    {
        return [
            'exerciseId' => $exerciseId,
            'deadlineLessThen' => 0,
            'joinedChannel' => 'bind_join',
        ];
    }

    private function parsePositiveInteger($value, $name)
    {
        $value = trim((string) $value);
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new \InvalidArgumentException("{$name} 必须是正整数");
        }

        return (int) $value;
    }

    private function findMaxClassroomMemberDeadline($member)
    {
        $exerciseBinds = $this->getExerciseService()->findExerciseBindByExerciseId($member['exerciseId']);
        $classroomIds = [];
        foreach ($exerciseBinds as $exerciseBind) {
            if ('classroom' === $exerciseBind['bindType']) {
                $classroomIds[] = $exerciseBind['bindId'];
            }
        }

        if (empty($classroomIds)) {
            return null;
        }

        $classroomMembers = $this->getClassroomService()->findMembersByUserIdAndClassroomIds($member['userId'], array_values(array_unique($classroomIds)));
        if (empty($classroomMembers)) {
            return null;
        }

        $maxDeadlineMember = null;
        foreach ($classroomMembers as $classroomMember) {
            if ($this->isGreaterDeadline((int) $classroomMember['deadline'], empty($maxDeadlineMember) ? null : (int) $maxDeadlineMember['deadline'])) {
                $maxDeadlineMember = $classroomMember;
            }
        }

        return $maxDeadlineMember;
    }

    private function isGreaterDeadline($candidateDeadline, $currentDeadline)
    {
        if (null === $currentDeadline) {
            return true;
        }

        if (0 === $currentDeadline) {
            return false;
        }

        if (0 === $candidateDeadline) {
            return true;
        }

        return $candidateDeadline > $currentDeadline;
    }

    private function fixMemberDeadline($member, $deadline)
    {
        $this->getExerciseMemberService()->batchUpdateMembers([
            $member['id'] => ['deadline' => $deadline],
        ]);

        $members = $this->getExerciseMemberService()->search(['id' => $member['id']], [], 0, 1);

        return empty($members) ? null : $members[0];
    }

    private function log($message, $level = 'info', $data = null)
    {
        $this->getLogger()->$level($message, empty($data) ? [] : ['data' => $data]);
    }

    protected function getLogger()
    {
        if (empty($this->logger)) {
            $biz = $this->getBiz();
            $this->logger = new Logger('>');
            $this->logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
            $this->logger->pushHandler(new StreamHandler("{$biz['log_directory']}/fix-exercise-deadline.log", Logger::DEBUG));
        }

        return $this->logger;
    }

    /**
     * @return ExerciseMemberService
     */
    protected function getExerciseMemberService()
    {
        return $this->createService('ItemBankExercise:ExerciseMemberService');
    }

    /**
     * @return ExerciseService
     */
    protected function getExerciseService()
    {
        return $this->createService('ItemBankExercise:ExerciseService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

}

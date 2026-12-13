<?php

namespace AppBundle\Command;

use Biz\Classroom\Dao\ClassroomMemberDao;
use Biz\Common\HTMLHelper;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\DiscoveryColumn\Service\Impl\DiscoveryColumnServiceImpl;
use Biz\ExportRecord\Service\ExportRecordService;
use Biz\Question\Service\QuestionService;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use Biz\User\Service\UserService;
use Biz\UserWorkRecord\Service\UserWorkRecordService;
use Biz\UserWorkRecord\Strategy\AbstractStrategy;
use Codeages\Biz\Framework\Dao\Connection;
use Codeages\Biz\Framework\Event\Event;
use Codeages\Biz\Framework\Queue\Service\QueueService;
use Codeages\Biz\Framework\Scheduler\Service\SchedulerService;
use CorporateTrainingBundle\Biz\Classroom\Service\ClassroomService;
use CorporateTrainingBundle\Biz\NotificationCenter\ResourceNotification\ProjectPlan;
use CorporateTrainingBundle\Biz\ProjectPlan\Service\ItemResultService;
use CorporateTrainingBundle\Biz\ProjectPlan\Service\ProjectPlanDataStatisticsService;
use CorporateTrainingBundle\Biz\ProjectPlan\Service\ProjectPlanItemNotificationService;
use CorporateTrainingBundle\Biz\ProjectPlan\Service\ProjectPlanService;
use CreditPlugin\Biz\Credit\Service\CreditAccountFlowService;
use CreditPlugin\Biz\Credit\Service\CreditService;
use ExamPlugin\Biz\Exam\Service\ExamResultPDFExportService;
use ExamPlugin\Biz\Exam\Service\Impl\ExamServiceImpl;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Topxia\Service\Common\ServiceKernel;

class RunJobCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('job:run-job')
            ->setDescription('run job');
    }

    public function execute(InputInterface $input, OutputInterface $output)
    {
//        $AppKey = 'g5HkBdFJOPouf3eT';
//        $SecretKey = 'sQ2iwIJoVqNkErKpj6n6XbTkLe9tVFAi';
//        $options = ['identifyValue' => 'admin', 'identifyType' => 'username'];
//        echo \Firebase\JWT\JWT::encode($options, $SecretKey, 'HS256', $AppKey).PHP_EOL;
//
//        return 1;
        include __DIR__.'/../../../scripts/upgrade-25.2.8.php';
        $job = new \EduSohoUpgrade($this->getBiz());

        try {
            $job->refreshUserRole();
        } catch (\Throwable $e) {
            $output->writeln("<error> {$e->getMessage()} </error>");
            $output->writeln("<error> {$e->getTraceAsString()} </error>");
        }

        return 1;
    }

}

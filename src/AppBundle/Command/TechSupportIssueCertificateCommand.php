<?php

namespace AppBundle\Command;

use Biz\Certificate\Service\CertificateService;
use Biz\Certificate\Service\RecordService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TechSupportIssueCertificateCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('tech-support:issue-certificate')
            ->setDescription('补发符合课程完成条件的证书记录')
            ->addArgument('certificateId', InputArgument::REQUIRED, '证书ID')
            ->addArgument('userIds', InputArgument::REQUIRED, '用户ID，多个用英文逗号分隔')
            ->addOption('real', null, InputOption::VALUE_NONE, '真正执行补发；不加则只做预检查')
            ->setHelp(<<<'HELP'
补发课程证书记录，命令会先校验证书和课程完成条件，再调用证书发放服务。

命令示例：
* 预检查：app/console tech-support:issue-certificate 84 81024 --env=prod
* 真正补发：app/console tech-support:issue-certificate 84 81024 --real --env=prod
* 多用户补发：app/console tech-support:issue-certificate 84 81024,81025 --real --env=prod

注意：该命令不直接写 certificate_record 表，而是调用 Certificate:RecordService::autoIssueCertificates。
HELP
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $certificateId = $this->parsePositiveInteger($input->getArgument('certificateId'), 'certificateId');
        $userIds = $this->parseUserIds($input->getArgument('userIds'));
        $real = $input->getOption('real');

        $certificate = $this->getCertificateService()->get($certificateId);
        if (empty($certificate)) {
            throw new \InvalidArgumentException("证书不存在，certificateId: {$certificateId}");
        }

        if ('published' !== $certificate['status']) {
            throw new \InvalidArgumentException("证书未发布，certificateId: {$certificateId}");
        }

        if ('course' !== $certificate['targetType']) {
            throw new \InvalidArgumentException("该命令只处理课程证书，当前 targetType: {$certificate['targetType']}");
        }

        $course = $this->getCourseService()->getCourse($certificate['targetId']);
        if (empty($course)) {
            throw new \InvalidArgumentException("证书绑定的课程不存在，courseId: {$certificate['targetId']}");
        }

        $output->writeln("<info>证书 #{$certificateId} 绑定课程 #{$course['id']}，开始校验用户完成条件。</info>");

        $eligibleUserIds = [];
        foreach ($userIds as $userId) {
            list($eligible, $message) = $this->checkUserCanIssue($course, $userId);
            if ($eligible) {
                $eligibleUserIds[] = $userId;
                $output->writeln("<info>用户 #{$userId}: {$message}</info>");
            } else {
                $output->writeln("<comment>用户 #{$userId}: {$message}</comment>");
            }
        }

        if (empty($eligibleUserIds)) {
            $output->writeln('<comment>没有符合补发条件的用户，未调用证书发放服务。</comment>');

            return 0;
        }

        $userIdsText = implode(',', $eligibleUserIds);
        if (!$real) {
            $output->writeln("<comment>预检查通过，符合补发条件的用户ID: {$userIdsText}</comment>");
            $output->writeln('<comment>当前未加 --real，不会真正发放证书。</comment>');

            return 0;
        }

        $this->getRecordService()->autoIssueCertificates($certificateId, $eligibleUserIds);
        $output->writeln("<info>已调用证书发放服务，certificateId: {$certificateId}, userIds: {$userIdsText}</info>");

        return 0;
    }

    private function parseUserIds($userIdsText)
    {
        $userIds = [];
        foreach (explode(',', $userIdsText) as $userIdText) {
            $userIdText = trim($userIdText);
            if ('' === $userIdText) {
                continue;
            }

            $userIds[] = $this->parsePositiveInteger($userIdText, 'userId');
        }

        $userIds = array_values(array_unique($userIds));
        if (empty($userIds)) {
            throw new \InvalidArgumentException('userIds 不能为空');
        }

        return $userIds;
    }

    private function parsePositiveInteger($value, $name)
    {
        $value = trim((string) $value);
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new \InvalidArgumentException("{$name} 必须是正整数");
        }

        return (int) $value;
    }

    private function checkUserCanIssue($course, $userId)
    {
        $member = $this->getCourseMemberService()->getCourseMember($course['id'], $userId);
        if (empty($member)) {
            return [false, '不是该课程学员'];
        }

        if ('student' !== $member['role']) {
            return [false, "课程成员角色不是 student，当前 role: {$member['role']}"];
        }

        if (empty($member['finishedTime'])) {
            return [false, '课程完成时间为空'];
        }

        $learnedCompulsoryTaskNum = (int) $member['learnedCompulsoryTaskNum'];
        $compulsoryTaskNum = (int) $course['compulsoryTaskNum'];
        if ($learnedCompulsoryTaskNum < $compulsoryTaskNum) {
            return [false, "必修任务未完成：{$learnedCompulsoryTaskNum}/{$compulsoryTaskNum}"];
        }

        return [true, "符合补发条件：必修任务 {$learnedCompulsoryTaskNum}/{$compulsoryTaskNum}，finishedTime: {$member['finishedTime']}"];
    }

    /**
     * @return CertificateService
     */
    protected function getCertificateService()
    {
        return $this->createService('Certificate:CertificateService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }

    /**
     * @return RecordService
     */
    protected function getRecordService()
    {
        return $this->createService('Certificate:RecordService');
    }
}

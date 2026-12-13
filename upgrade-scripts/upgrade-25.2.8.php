<?php

use Biz\Activity\Service\ActivityService;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MaterialService;
use Biz\File\Service\UploadFileService;
use AppBundle\Common\ArrayToolkit;

class EduSohoUpgrade extends AbstractUpdater
{
    public function __construct($biz)
    {
        parent::__construct($biz);
    }

    public function update($index = 0)
    {
        $this->getConnection()->beginTransaction();
        try {
            $result = $this->updateScheme((int)$index);
            $this->getConnection()->commit();
            if (!empty($result)) {
                return $result;
            } else {
                $this->logger('info', '执行升级脚本结束');
            }
        } catch (\Exception $e) {
            $this->getConnection()->rollback();
            $this->logger('error', $e->getTraceAsString());
            throw $e;
        }

        $developerSetting = $this->getSettingService()->get('developer', array());
        $developerSetting['debug'] = 0;
        $this->getSettingService()->set('developer', $developerSetting);
        $this->getSettingService()->set('crontab_next_executed_time', time());
    }

    private function updateScheme($index)
    {
        $definedFuncNames = [
            'rsyncCourseActivityMaterial',
            'rsyncCourseMaterial',
            'refreshCourseActivityMaterialUploadFileUsedCount',
            'refreshTeacherRolePermission',
            'refreshSmsSendJob',
        ];
        $funcNames = array();
        foreach ($definedFuncNames as $key => $funcName) {
            $funcNames[$key + 1] = $funcName;
        }
        if (0 == $index) {
            $this->logger('info', '开始执行升级脚本');

            return array(
                'index' => $this->generateIndex(1, 1),
                'message' => '升级数据...',
                'progress' => 0,
            );
        }

        list($step, $page) = $this->getStepAndPage($index);
        $method = $funcNames[$step];

        $page = $this->$method($page);
        if (1 == $page) {
            ++$step;
        }
        if ($step <= count($funcNames)) {
            return array(
                'index' => $this->generateIndex($step, $page),
                'message' => '升级数据...',
                'progress' => 0,
            );
        }
    }

    public function refreshCourseActivityMaterialUploadFileUsedCount($page)
    {
        $limit = 500;
        $start = ($page - 1) * $limit;
        $files = $this->getUploadFileService()->searchUploadFiles(['targetType' => 'course-activity'], ['id' => 'ASC'], $start, $limit);
        if (empty($files)) {
            return 1;
        }
        foreach ($files as $file) {
            $this->getUploadFileService()->updateUsedCount($file['id']);
        }
        return $page + 1;
    }

    public function rsyncCourseActivityMaterial($page)
    {
        $limit = 500;
        $start = ($page - 1) * $limit;
        $materials = $this->getMaterialService()->searchMaterials(['type' => 'course', 'source' => 'courseactivity', 'copyId' => 0], ['id' => 'ASC'], $start, $limit);
        if (empty($materials)) {
            return 1;
        }
        $copyMaterials = $this->getMaterialService()->searchMaterials(['copyIds' => array_column($materials, 'id')], ['id' => 'ASC'], 0, PHP_INT_MAX);
        $copyMaterialsGroup = ArrayToolkit::group($copyMaterials, 'copyId');
        $copyActivities = $this->getActivityService()->search(['copyIds' => array_column($materials, 'lessonId')], ['createdTime' => 'ASC'], 0, PHP_INT_MAX);
        if (empty($copyActivities)) {
            return $page + 1;
        }
        $courseSets = $this->getCourseSetService()->searchCourseSets(['ids' => array_column($copyActivities, 'fromCourseSetId'), 'locked' => 1], [], 0, PHP_INT_MAX);
        $courseSets = ArrayToolkit::index($courseSets, 'id');
        $copyActivitiesGroup = ArrayToolkit::group($copyActivities, 'copyId');
        $newMaterials = [];
        foreach ($materials as $material) {
            $needCopyActivities = $copyActivitiesGroup[$material['lessonId']] ?? [];
            if (empty($needCopyActivities)) {
                continue;
            }
            $existCopyMaterials = $copyMaterialsGroup[$material['id']] ?? [];
            $existCopyMaterialByLessonIdMap = ArrayToolkit::index($existCopyMaterials, 'lessonId');

            foreach ($needCopyActivities as $activity) {
                if (isset($existCopyMaterialByLessonIdMap[$activity['id']])) {
                    continue;
                }
                if (!isset($courseSets[$activity['fromCourseSetId']])) {
                    continue;
                }
                $newMaterial = ArrayToolkit::parts($material, ['title', 'description', 'link', 'fileId', 'fileUri', 'fileMime', 'fileSize', 'source', 'userId', 'type']);
                $newMaterial['courseId'] = $activity['fromCourseId'];
                $newMaterial['lessonId'] = $activity['id'];
                $newMaterial['copyId'] = $material['id'];
                $newMaterial['courseSetId'] = $activity['fromCourseSetId'];

                $newMaterials[] = $newMaterial;
            }
        }
        $this->getCourseMaterialService()->batchCreateMaterials($newMaterials);

        return $page + 1;
    }

    public function rsyncCourseMaterial($page)
    {
        $limit = 500;
        $start = ($page - 1) * $limit;
        $materials = $this->getMaterialService()->searchMaterials(['type' => 'course', 'source' => 'coursematerial', 'copyId' => 0], ['id' => 'ASC'], $start, $limit);
        if (empty($materials)) {
            return 1;
        }
        $copyMaterials = $this->getMaterialService()->searchMaterials(['copyIds' => array_column($materials, 'id')], ['id' => 'ASC'], 0, PHP_INT_MAX);
        $copyMaterialsGroup = ArrayToolkit::group($copyMaterials, 'copyId');
        $courseSets = $this->getCourseSetService()->searchCourseSets(['parentIds' => array_column($materials, 'courseSetId'), 'locked' => 1], ['createdTime' => 'ASC'], 0, PHP_INT_MAX);
        $courseSetsGroup = ArrayToolkit::group($courseSets, 'parentId');
        $newMaterials = [];
        foreach ($materials as $material) {
            $courseSets = $courseSetsGroup[$material['courseSetId']] ?? [];
            if (empty($courseSets)) {
                continue;
            }
            $existCopyMaterials = $copyMaterialsGroup[$material['id']] ?? [];
            $existCopyMaterialByCourseSetIdMap = ArrayToolkit::index($existCopyMaterials, 'courseSetId');

            foreach ($courseSets as $courseSet) {
                if (isset($existCopyMaterialByCourseSetIdMap[$courseSet['id']])) {
                    continue;
                }
                $newMaterial = ArrayToolkit::parts($material, ['title', 'description', 'link', 'fileId', 'fileUri', 'fileMime', 'fileSize', 'source', 'userId', 'type']);
                $newMaterial['lessonId'] = 0;
                $newMaterial['courseId'] = 0;
                $newMaterial['courseSetId'] = $courseSet['id'];
                $newMaterial['copyId'] = $material['id'];

                $newMaterials[] = $newMaterial;
            }

        }
        $this->getCourseMaterialService()->batchCreateMaterials($newMaterials);

        return $page + 1;
    }

    public function refreshSmsSendJob()
    {
        $smsSendOneDayJobs = $this->getSchedulerService()->searchJobs(['class' => 'SmsSendOneDayJob'], [], 0, PHP_INT_MAX);
        foreach ($smsSendOneDayJobs as $job) {
            $this->getSchedulerService()->deleteJob($job['id']);
            $newJob = ArrayToolkit::parts($job, ['name', 'pool', 'source', 'expression', 'args', 'priority', 'pre_fire_time', 'next_fire_time', 'misfire_threshold', 'misfire_policy', 'enabled', 'creator_id']);
            $newJob['expression'] = $newJob['expression'] ?: (int)$newJob['next_fire_time'];
            $newJob['args']['smsType'] = 'sms_live_play_one_day';
            $newJob['class'] = 'Biz\Sms\Job\SmsSendJob';
            $this->getSchedulerService()->register($newJob);
        }
        $smsSendOneHourJobs = $this->getSchedulerService()->searchJobs(['class' => 'SmsSendOneHourJob'], [], 0, PHP_INT_MAX);
        foreach ($smsSendOneHourJobs as $job) {
            $this->getSchedulerService()->deleteJob($job['id']);
            $newJob = ArrayToolkit::parts($job, ['name', 'pool', 'source', 'expression', 'args', 'priority', 'pre_fire_time', 'next_fire_time', 'misfire_threshold', 'misfire_policy', 'enabled', 'creator_id']);
            $newJob['expression'] = $newJob['expression'] ?: (int)$newJob['next_fire_time'];
            $newJob['args']['smsType'] = 'sms_live_play_one_hour';
            $newJob['class'] = 'Biz\Sms\Job\SmsSendJob';
            $this->getSchedulerService()->register($newJob);
        }
        return 1;
    }

    public function refreshTeacherRolePermission()
    {
        $this->getRoleService()->refreshRoles();
        return 1;
    }

    protected function generateIndex($step, $page)
    {
        return $step * 1000000 + $page;
    }

    protected function getStepAndPage($index)
    {
        $step = intval($index / 1000000);
        $page = $index % 1000000;

        return array($step, $page);
    }

    protected function isTableExist($table)
    {
        $sql = "SHOW TABLES LIKE '{$table}'";
        $result = $this->getConnection()->fetchAssoc($sql);
        return !empty($result);
    }

    protected function isFieldExist($table, $filedName)
    {
        $sql = "DESCRIBE `{$table}` `{$filedName}`;";
        $result = $this->getConnection()->fetchAssoc($sql);

        return !empty($result);
    }

    protected function isIndexExist($table, $indexName)
    {
        $sql = "show index from `{$table}` where key_name='{$indexName}';";
        $result = $this->getConnection()->fetchAssoc($sql);
        return !empty($result);
    }

    protected function getAIService()
    {
        return $this->createService('AI:AIService');
    }

    /**
     * @return \Codeages\Biz\Framework\Scheduler\Service\SchedulerService
     */
    protected function getSchedulerService()
    {
        return $this->createService('Scheduler:SchedulerService');
    }

    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return MaterialService
     */
    protected function getMaterialService()
    {
        return $this->createService('Course:MaterialService');
    }

    /**
     * @return \Biz\User\Service\UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return \Biz\Role\Service\RoleService
     */
    protected function getRoleService()
    {
        return $this->createService('Role:RoleService');
    }

    /**
     * @return \Biz\Role\Dao\RoleDao
     */
    private function getRoleDao()
    {
        return $this->createDao('Role:RoleDao');
    }

    /**
     * @return UploadFileService
     */
    protected function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    /**
     * @return ActivityService
     */
    protected function getActivityService()
    {
        return $this->createService('Activity:ActivityService');
    }

    /**
     * @return MaterialService
     */
    protected function getCourseMaterialService()
    {
        return $this->createService('Course:MaterialService');
    }

    /**
     * @return CourseSetService
     */
    protected function getCourseSetService()
    {
        return $this->createService('Course:CourseSetService');
    }
}

abstract class AbstractUpdater
{
    protected $biz;

    public function __construct($biz)
    {
        $this->biz = $biz;
    }

    public function getConnection()
    {
        return $this->biz['db'];
    }

    protected function createService($name)
    {
        return $this->biz->service($name);
    }

    protected function createDao($name)
    {
        return $this->biz->dao($name);
    }

    abstract public function update();

    protected function logger($level, $message)
    {
        $version = \AppBundle\System::VERSION;
        $data = date('Y-m-d H:i:s') . " [{$level}] {$version} " . $message . PHP_EOL;
        if (!file_exists($this->getLoggerFile())) {
            touch($this->getLoggerFile());
        }
        file_put_contents($this->getLoggerFile(), $data, FILE_APPEND);
    }

    private function getLoggerFile()
    {
        return $this->biz['kernel.root_dir'] . '/../app/logs/upgrade.log';
    }

    protected function getAppLogDao()
    {
        return $this->createDao('CloudPlatform:CloudAppLogDao');
    }
}
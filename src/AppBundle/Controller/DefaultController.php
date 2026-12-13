<?php

namespace AppBundle\Controller;

use AppBundle\Common\ArrayToolkit;
use AppBundle\System;
use Biz\Classroom\Service\ClassroomService;
use Biz\CloudPlatform\CloudAPIFactory;
use Biz\CloudPlatform\Service\AppService;
use Biz\Content\Service\BlockService;
use Biz\Content\Service\NavigationService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\CourseSetService;
use Biz\Review\Service\ReviewService;
use Biz\System\Service\SettingService;
use Biz\Task\Service\TaskService;
use Biz\Taxonomy\Service\CategoryService;
use Biz\Theme\Service\ThemeService;
use Biz\User\Service\BatchNotificationService;
use Firebase\JWT\JWT;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class DefaultController extends BaseController
{
    public function indexAction(Request $request)
    {
        $user = $this->getCurrentUser();

        $balance = 0;
        if (!empty($user['id'])) {
            $this->getBatchNotificationService()->checkoutBatchNotification($user['id']);
            $account = $this->getAccountService()->getAccountByUserId($user['id']);
            if (!empty($account)) {
                $balance = $account['balance'];
            }
        }

        $custom = $this->isCustom();
        $friendlyLinks = $this->getNavigationService()->getOpenedNavigationsTreeByType('friendlyLink');
        $level = $this->getLevel();

        return $this->render('default/index.html.twig', ['friendlyLinks' => $friendlyLinks, 'custom' => $custom, 'level' => $level, 'balance' => $balance]);
    }

    public function appDownloadAction()
    {
        $meCount = $this->getMeCount();
        $mobileCode = (empty($meCount['mobileCode']) ? 'zhixiang' : $meCount['mobileCode']);

        if ($this->getWebExtension()->isMicroMessenger() && 'zhixiang' == $mobileCode) {
            $url = 'http://a.app.qq.com/o/simple.jsp?pkgname=com.edusoho.zhixiang';
        } else {
            $url = $this->generateUrl('mobile_download', ['from' => 'qrcode', 'code' => $mobileCode], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->render('mobile/app-download.html.twig', [
            'url' => $url,
        ]);
    }

    public function promotedTeacherBlockAction()
    {
        $teacher = $this->getUserService()->findLatestPromotedTeacher(0, 1);

        if ($teacher) {
            $teacher = $teacher[0];
            $teacher = array_merge(
                $teacher,
                $this->getUserService()->getUserProfile($teacher['id'])
            );
        }

        if (isset($teacher['locked']) && '0' !== $teacher['locked']) {
            $teacher = null;
        }

        return $this->render('default/promoted-teacher-block.html.twig', [
            'teacher' => $teacher,
        ]);
    }

    public function latestReviewsBlockAction($number)
    {
        $reviews = $this->getReviewService()->searchReviews(['targetType' => 'goods', 'parentId' => 0], ['createdTime' => 'DESC'], 0, $number);
        $users = $this->getUserService()->findUsersByIds(ArrayToolkit::column($reviews, 'userId'));
        $goodsIds = ArrayToolkit::column($reviews, 'targetId');
        $goods = ArrayToolkit::index($this->getGoodsService()->findGoodsByIds($goodsIds), 'id');

        foreach ($reviews as &$review) {
            if (!empty($users[$review['userId']])) {
                $reviewUser = $users[$review['userId']];
                unset($reviewUser['password']);
                unset($reviewUser['salt']);
                $review['user'] = $reviewUser;
            }

            if (!empty($goods[$review['targetId']])) {
                $review['goods'] = $goods[$review['targetId']];
            }
        }

        return $this->render('default/latest-reviews-block.html.twig', [
            'reviews' => $reviews,
        ]);
    }

    public function topNavigationAction($siteNav = null, $isMobile = false)
    {
        $navigations = $this->getNavigationService()->getOpenedNavigationsTreeByType('top');

        return $this->render('default/top-navigation.html.twig', [
            'navigations' => $navigations,
            'siteNav' => $siteNav,
            'isMobile' => $isMobile,
        ]);
    }

    public function footNavigationAction()
    {
        $navigations = $this->getNavigationService()->findNavigationsByType('foot', 0, 100);

        return $this->render('default/foot-navigation.html.twig', [
            'navigations' => $navigations,
        ]);
    }

    public function friendlyLinkAction()
    {
        $friendlyLinks = $this->getNavigationService()->getOpenedNavigationsTreeByType('friendlyLink');

        return $this->render('default/friend-link.html.twig', [
            'friendlyLinks' => $friendlyLinks,
        ]);
    }

    public function customerServiceAction()
    {
        $customerServiceSetting = $this->getSettingService()->get('customerService', []);

        return $this->render('default/customer-service-online.html.twig', [
            'customerServiceSetting' => $customerServiceSetting,
        ]);
    }

    public function jumpAction(Request $request)
    {
        $courseId = (int) ($request->query->get('id'));

        if ($this->getCourseMemberService()->isCourseTeacher($courseId, $this->getCurrentUser()->id)) {
            $url = $this->generateUrl('live_course_manage_replay', ['id' => $courseId]);
        } else {
            $url = $this->generateUrl('course_show', ['id' => $courseId]);
        }

        $jumpScript = "<script type=\"text/javascript\"> if (top.location !== self.location) {top.location = \"{$url}\";}</script>";

        return new Response($jumpScript);
    }

    public function coursesCategoryAction(Request $request)
    {
        $conditions = $request->query->all();
        $conditions['status'] = 'published';
        $conditions['parentId'] = 0;
        $categoryId = isset($conditions['categoryId']) ? $conditions['categoryId'] : 0;
        $orderBy = $conditions['orderBy'];
        $courseType = isset($conditions['courseType']) ? $conditions['courseType'] : 'course';

        $config = $this->getThemeService()->getCurrentThemeConfig();

        if (!empty($config['confirmConfig'])) {
            $config = $config['confirmConfig']['blocks']['left'];

            foreach ($config as $template) {
                if (('course-grid-with-condition-index' == $template['code'] && 'course' == $courseType)
                    || ('open-course' == $template['code'] && 'open-course' == $courseType)) {
                    $config = $template;
                }
            }

            $config['orderBy'] = $orderBy;
            $config['categoryId'] = $categoryId;

            return $this->render('default/'.$config['code'].'.html.twig', [
                'config' => $config,
            ]);
        } else {
            return $this->render('default/course-grid-with-condition-index.html.twig', [
                'categoryId' => $categoryId,
                'orderBy' => $orderBy,
            ]);
        }
    }

    public function translateAction(Request $request)
    {
        $locale = $request->query->get('language');
        $targetPath = $request->query->get('_target_path');
        if (!in_array($locale, explode('|', $this->getParameter('app.locales')), true)) {
            $locale = $this->getParameter('locale');
        }

        // 验证 language 参数：只允许字母、数字、下划线和连字符
        if (!empty($locale) && !preg_match('/^[a-zA-Z0-9_-]+$/', $locale)) {
            $locale = 'zh_CN'; // 默认语言
        }

        // 如果 locale 为空，使用默认值
        if (empty($locale)) {
            $locale = $request->getSession()->get('_locale', 'zh_CN');
        }

        $request->getSession()->set('_locale', $locale);

        $currentUser = $this->getCurrentUser();

        if ($currentUser->isLogin()) {
            $this->getUserService()->updateUserLocale($currentUser['id'], $locale);
        }

        return $this->redirectSafely($targetPath);
    }

    public function clientTimeCheckAction(Request $request)
    {
        $clientTime = $request->request->get('clientTime');
        $clientTime = strtotime($clientTime);

        if ($clientTime < time()) {
            return $this->createJsonResponse(false);
        }

        return $this->createJsonResponse(true);
    }

    private function getMeCount()
    {
        $meCount = $this->setting('meCount', false);
        if (false === $meCount) {
            //判断是否是定制用户
            $result = CloudAPIFactory::create('leaf')->get('/me');
            $this->getSettingService()->set('meCount', $result);
        }
        $meCount = $this->setting('meCount');

        return $meCount;
    }

    private function isCustom()
    {
        $result = $this->getMeCount();

        return isset($result['hasMobile']) ? $result['hasMobile'] : 0;
    }

    public function feedbackAction(Request $request)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return $this->redirect($this->generateUrl('login', ['goto' => $this->generateUrl('feedback', $request->query->all())]));
        }

        if (!$this->getWebExtension()->isShowFeedback() || (!$user->isAdmin() && !$user->isTeacher())) {
            throw $this->createNotFoundException();
        }

        return $this->render('default/feedback.html.twig', ['token' => $this->makeToken()]);
    }

    protected function makeToken()
    {
        $user = $this->getUserService()->getUserProfile($this->getUser()->getId());
        $site = $this->getSettingService()->get('site', []);
        $payload = [
            'userId' => (int) $user['id'],
            'userName' => $user['truename'],
            'schoolName' => $site['name'],
            'isAdmin' => $this->getUser()->isSuperAdmin() ? 1 : 0,
            'version' => System::VERSION,
        ];
        $storage = $this->getSettingService()->get('storage', []);

        return JWT::encode($payload, $storage['cloud_secret_key'], 'HS256', $storage['cloud_access_key']);
    }

    protected function getLevel()
    {
        $level = '';
        if ($this->isPluginInstalled('Vip')) {
            if ($this->getCurrentUser()->isLogin()) {
                $user = $this->getCurrentUser();
                $member = $this->get('biz')->service('VipPlugin:Vip:VipService')->getMemberByUserId($user['id']);
                $level = $this->container->get('biz')->service('VipPlugin:Vip:LevelService')->getLevel($member['levelId'])['name'];
            }
        }

        return $level;
    }

    /**
     * @return GoodsService
     */
    protected function getGoodsService()
    {
        return $this->getBiz()->service('Goods:GoodsService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }

    /**
     * @return NavigationService
     */
    protected function getNavigationService()
    {
        return $this->getBiz()->service('Content:NavigationService');
    }

    /**
     * @return BlockService
     */
    protected function getBlockService()
    {
        return $this->getBiz()->service('Content:BlockService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->getBiz()->service('Course:CourseService');
    }

    /**
     * @return ReviewService
     */
    protected function getReviewService()
    {
        return $this->getBiz()->service('Review:ReviewService');
    }

    /**
     * @return CategoryService
     */
    protected function getCategoryService()
    {
        return $this->getBiz()->service('Taxonomy:CategoryService');
    }

    /**
     * @return AppService
     */
    protected function getAppService()
    {
        return $this->getBiz()->service('CloudPlatform:AppService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->getBiz()->service('Classroom:ClassroomService');
    }

    /**
     * @return BatchNotificationService
     */
    protected function getBatchNotificationService()
    {
        return $this->getBiz()->service('User:BatchNotificationService');
    }

    /**
     * @return ThemeService
     */
    protected function getThemeService()
    {
        return $this->getBiz()->service('Theme:ThemeService');
    }

    /**
     * @return CourseSetService
     */
    protected function getCourseSetService()
    {
        return $this->getBiz()->service('Course:CourseSetService');
    }

    protected function getCourseMemberService()
    {
        return $this->getBiz()->service('Course:MemberService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->getBiz()->service('Task:TaskService');
    }

    /**
     * @return \Biz\RewardPoint\Service\AccountService
     */
    protected function getAccountService()
    {
        return $this->createService('RewardPoint:AccountService');
    }
}

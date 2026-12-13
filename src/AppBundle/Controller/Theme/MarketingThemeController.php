<?php

namespace AppBundle\Controller\Theme;

use AppBundle\Controller\BaseController;
use Biz\Theme\Service\ThemeService;
use Biz\Theme\ThemeConst;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class MarketingThemeController extends BaseController
{


    public function coursesAction(Request $request)
    {
        return $this->renderRow($request, 'course');
    }

    public function classroomsAction(Request $request)
    {
        return $this->renderRow($request, 'classroom');
    }

    public function openCoursesAction(Request $request)
    {
        return $this->renderRow($request, 'openCourse');
    }

    public function itemBankExerciseAction(Request $request)
    {
        return $this->renderRow($request, 'itemBankExercise');
    }

    public function renderRow(Request $request, $type)
    {
        $themeEditing = $request->query->get('themeEditing', false);
        $currentCategoryId = $request->query->get('categoryId', 0);
        $index = $request->query->get('index', 0);
        $config = $this->getThemeService()->getThemeConfigByName(ThemeConst::MARKETING_NAME);
        if (!$config) {
            return new Response('');
        }
        $config = $themeEditing ? $config['config'] : $config['confirmConfig'];
        if (empty($config) || empty($config['content'])) {
            return new Response('');
        }

        if (empty($config['content'][$index])) {
            return new Response('');
        }
        $config = $config['content'][$index];
        if ($config['type'] != $type) {
            return new Response('');
        }

        if (empty($config['data'])) {
            return new Response('');
        }

        return $this->render("default/parts/{$type}.html.twig", [
            'config' => $config['data'],
            'currentCategoryId' => $currentCategoryId,
            'index' => $index,
        ]);
    }

    /**
     * @return ThemeService
     */
    protected function getThemeService()
    {
        return $this->getBiz()->service('Theme:ThemeService');
    }
}
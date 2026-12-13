<?php

namespace Tests\Unit\AppBundle\Controller;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

class ApprovalAgreementTemplateTest extends TestCase
{
    /** @dataProvider locales */
    public function testAgreementIsTranslatedEscapedAndInitiallyUnchecked($locale, $readText, $closeText, $requiredText)
    {
        $html = $this->renderApproval($locale, 'unapprove', 1);
        $this->assertContains($readText, $html);
        $this->assertContains($closeText, $html);
        $this->assertContains($requiredText, $html);
        $this->assertContains('《&lt;b&gt;Custom&lt;/b&gt;》', $html);
        $this->assertContains('<p>Agreement content</p>', $html);
        $this->assertRegExp('/name="agreementAccepted" value="1"/', $html);
        $this->assertNotRegExp('/<input[^>]*name="agreementAccepted"[^>]*checked/', $html);
    }

    public function locales()
    {
        return [
            ['zh_CN', '我已阅读并同意', '关闭', '请阅读并同意'],
            ['en', 'I have read and agree to', 'Close', 'Please read and agree to'],
        ];
    }

    public function testDisabledAndNonSubmittableStatesDoNotShowConsent()
    {
        foreach ([['unapprove', 0], ['approving', 1], ['approved', 1]] as $case) {
            $html = $this->renderApproval('en', $case[0], $case[1]);
            $this->assertNotContains('name="agreementAccepted"', $html);
            $this->assertNotContains('id="real-name-agreement-modal"', $html);
        }
        $this->assertContains('name="agreementAccepted"', $this->renderApproval('en', 'approve_fail', 1));
    }

    private function renderApproval($locale, $status, $enabled)
    {
        $root = dirname(__DIR__, 4);
        $loader = new \Twig_Loader_Array([
            'settings/approval.html.twig' => file_get_contents($root.'/app/Resources/views/settings/approval.html.twig'),
            'v2/layout.html.twig' => '{% block main_body %}{% endblock %}',
        ]);
        $twig = new \Twig_Environment($loader, ['autoescape' => 'html']);
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', $root.'/app/Resources/translations/messages.'.$locale.'.yml', $locale);
        $twig->addExtension(new TranslationExtension($translator));
        foreach (['script', 'csrf_token', 'blur_user_name', 'blur_idcard_number'] as $name) {
            $twig->addFunction(new \Twig_SimpleFunction($name, function () { return ''; }));
        }

        return $twig->render('settings/approval.html.twig', [
            'app' => ['user' => ['approvalStatus' => $status]],
            'profile' => ['truename' => 'Test', 'idcard' => 'test'],
            'approval' => ['truename' => 'Test', 'idcard' => 'test'],
            'realNameAgreement' => ['enabled' => $enabled, 'title' => '<b>Custom</b>', 'content' => '<p>Agreement content</p>'],
        ]);
    }
}

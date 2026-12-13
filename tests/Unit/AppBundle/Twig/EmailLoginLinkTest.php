<?php

namespace Tests\Unit\AppBundle\Twig;

use AppBundle\Controller\RegisterController;
use AppBundle\Twig\WebExtension;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

class EmailLoginLinkTest extends TestCase
{
    /**
     * @dataProvider emailAddresses
     */
    public function testOnlyKnownProvidersHaveAnInboxLink($email, $expectedUrl)
    {
        $extension = new WebExtension(null, new Biz(), new RequestStack());
        $url = $extension->getLoginEmailAddress($email);
        self::assertSame($expectedUrl, $url);
        self::assertSame($expectedUrl, (new RegisterController())->getEmailLoginUrl($email));

        $twig = new Environment(new FilesystemLoader(__DIR__.'/../../../../app/Resources/views'));
        $twig->addFilter(new TwigFilter('trans', function ($key) {
            return $key;
        }));
        $html = $twig->render('common/email-login-link.html.twig', [
            'url' => $url,
            'label' => 'user.register.receive_email_btn',
        ]);

        if (null === $expectedUrl) {
            self::assertNotContains('href=', $html);
            self::assertContains('user.email.check_inbox_manually', $html);
        } else {
            self::assertContains('href="'.$expectedUrl.'"', $html);
            self::assertContains('user.register.receive_email_btn', $html);
        }
    }

    public function emailAddresses()
    {
        return [
            ['learner+school@QQ.COM', 'https://mail.qq.com'],
            ['learner@foxmail.com', 'https://mail.qq.com'],
            ['learner@163.com', 'https://mail.163.com'],
            ['learner@vip.163.com', 'https://vip.163.com'],
            ['learner@gmail.com', 'https://mail.google.com'],
            ['learner@hotmail.com', 'https://outlook.live.com'],
            ['learner@training.example', null],
            ['learner@team.qq.com', null],
            ['learner@qq.com.example', null],
            ['learner@@qq.com', null],
            ['', null],
            [null, null],
        ];
    }
}

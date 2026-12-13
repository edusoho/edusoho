<?php

namespace Tests\Unit\Certificate\Strategy;

use Biz\BaseTestCase;
use Biz\Certificate\Certificate;
use Biz\Certificate\ImgBuilder\HorizontalImgBuilder;
use Biz\Certificate\ImgBuilder\ImgBuilder;
use Biz\Certificate\Strategy\CertificateStrategyContext;

class CertificateContentTest extends BaseTestCase
{
    /**
     * @dataProvider companyProvider
     */
    public function testRendersTheRecipientsCompanyInTheCertificateBody($targetType, $targetService, $targetMethod, $target, $company, $expected, $status = 'valid', $showUnissuedCompany = false)
    {
        $this->mockBiz($targetService, [
            ['functionName' => $targetMethod, 'withParams' => [42], 'returnValue' => $target],
        ]);
        $builder = $this->createMock(ImgBuilder::class);
        $builder->method('getCertificateImgByBase64')->willReturnCallback(function (Certificate $certificate) {
            return [$certificate->getCertificateRecipient(), $certificate->getCertificateContent()];
        });

        $templateContent = '$name$完成$'.$targetType.'Name$。<br><small>公司：$company$</small>';
        $content = $this->renderCertificate($targetType, $company, $templateContent, $builder, $status, $showUnissuedCompany);

        $this->assertSame(['张三（recipient） $company$', $expected], $content);
    }

    /**
     * @dataProvider companyInAngleBracketsProvider
     */
    public function testDrawsCompanyInsideAngleBracketsAsText($templateContent, $expected)
    {
        if (!function_exists('imagettfbbox')) {
            $this->markTestSkipped('Certificate rendering requires GD with FreeType support.');
        }

        $builder = new class($this->getBiz()) extends HorizontalImgBuilder {
            private $text = [];

            public function getCertificateImgByBase64(Certificate $certificate, $percent = 1)
            {
                $this->setCertificateContent($certificate);

                return $this->text;
            }

            protected function imageTtfText($setting)
            {
                $this->text[] = [$setting['txt'], $setting['fontSize']];
            }
        };

        $this->assertSame($expected, $this->renderCertificate('course', 'BR', $templateContent, $builder));
    }

    public function companyInAngleBracketsProvider()
    {
        return [
            'plain template' => [
                '公司：<$company$>，完成培训。',
                [['        公司：<BR>，完成培训。', 80.0]],
            ],
            'template with explicit layout' => [
                '正文<medium>公司：<$company$></medium><br>结尾',
                [['        正文', 80.0], ['公司：<BR>', 64.0], ['结尾', 80.0]],
            ],
        ];
    }

    private function renderCertificate($targetType, $company, $templateContent, ImgBuilder $builder, $status = 'valid', $showUnissuedCompany = false)
    {
        $userService = $this->createService('User:UserService');
        $user = $userService->register(['email' => 'recipient@example.com', 'nickname' => 'recipient', 'password' => 'Recipient123!']);
        $userService->updateUserProfile($user['id'], ['truename' => '张三', 'company' => $company]);

        $template = $this->createService('Certificate:TemplateService')->create([
            'name' => '培训结业',
            'targetType' => $targetType,
            'styleType' => 'horizontal',
            'certificateName' => '培训结业证书',
            'recipientContent' => '$name$（$username$） $company$',
            'certificateContent' => $templateContent,
            'qrCodeSet' => 0,
        ]);
        $certificate = $this->createDao('Certificate:CertificateDao')->create([
            'name' => '培训结业',
            'targetType' => $targetType,
            'targetId' => 42,
            'templateId' => $template['id'],
            'code' => 'TRAINING',
        ]);

        $this->getBiz()['certificate.img_builder.horizontal'] = $builder;

        $strategy = (new CertificateStrategyContext($this->getBiz()))->createStrategy($targetType);

        return $strategy->getCertificateImg([
            'certificateId' => $certificate['id'],
            'userId' => $user['id'],
            'targetId' => 42,
            'certificateCode' => 'TRAINING0001',
            'issueTime' => 1760000000,
            'status' => $status,
        ], $showUnissuedCompany);
    }

    public function companyProvider()
    {
        return [
            'course certificate' => ['course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'], '北辰物流 A & B', '张三完成安全课程。<br><small>公司：北辰物流 A & B</small>'],
            'expired classroom certificate' => ['classroom', 'Classroom:ClassroomService', 'getClassroom', ['title' => '安全班级'], '北辰物流', '张三完成安全班级。<br><small>公司：北辰物流</small>', 'expired'],
            'empty company' => ['course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'], '', '张三完成安全课程。<br><small>公司：</small>'],
            'company is plain text' => ['course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'], '北辰物流<br> $courseName$', '张三完成安全课程。<br><small>公司：北辰物流 $courseName$</small>'],
            'company keeps literal brackets and strips multiline formatting' => [
                'course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'],
                "北辰<中国>物流<\r\nmedium><b<small>r>", '张三完成安全课程。<br><small>公司：北辰<中国>物流</small>',
            ],
            'public preview of pending certificate' => [
                'course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'],
                '北辰物流', '张三完成安全课程。<br><small>公司：</small>', 'none',
            ],
            'public preview of rejected certificate' => [
                'course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'],
                '北辰物流', '张三完成安全课程。<br><small>公司：</small>', 'reject',
            ],
            'public preview of cancelled certificate' => [
                'course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'],
                '北辰物流', '张三完成安全课程。<br><small>公司：</small>', 'cancelled',
            ],
            'admin preview of cancelled certificate' => [
                'course', 'Course:CourseService', 'getCourse', ['courseSetTitle' => '安全课程'],
                '北辰物流', '张三完成安全课程。<br><small>公司：北辰物流</small>', 'cancelled', true,
            ],
        ];
    }
}

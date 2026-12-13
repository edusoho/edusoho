<?php

namespace Tests\Unit\Certificate\ImgBuilder;

use Biz\Certificate\Certificate;
use Biz\Certificate\ImgBuilder\HorizontalImgBuilder;
use Biz\Certificate\ImgBuilder\VerticalImgBuilder;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

class ImgBuilderTest extends TestCase
{
    private $directory;

    protected function setUp()
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            $this->markTestSkipped('Certificate rendering requires GD with FreeType support.');
        }

        $this->directory = sys_get_temp_dir().'/certificate-img-builder-test-'.uniqid();
    }

    protected function tearDown()
    {
        if ($this->directory) {
            (new Filesystem())->remove($this->directory);
        }
    }

    /**
     * @dataProvider templateProvider
     */
    public function testGeneratesPngAtTheExistingScaleWithAndWithoutQrCode($style, $builderClass, $width, $height, $expiryTime, $withStamp, $content)
    {
        $root = dirname(__DIR__, 4);
        $biz = new Biz([
            'root_directory' => $root,
            'topxia.upload.public_directory' => $this->directory,
        ]);
        $builder = new $builderClass($biz);
        $params = [
            'certificateTitle' => '培训结业证书',
            'certificateQrCodeUrl' => '',
            'certificateRecipient' => '张三（student）同学：',
            'certificateContent' => $content,
            'certificateCode' => 'COURSE2026000001',
            'certificateExpiryTime' => $expiryTime,
            'certificateIssueTime' => '2026-09-28',
            'certificateStamp' => $withStamp ? $root.'/web/static-dist/app/img/admin-v2/stamp.jpg' : '',
            'certificateBasemap' => $root.'/web/static-dist/app/img/admin-v2/'.$style.'_basemap.jpg',
        ];
        $certificate = new Certificate();
        $certificate->setCertificateParams($params);
        $withoutQrCode = $builder->getCertificateImgByBase64($certificate, 0.5);
        $this->assertPngImage($withoutQrCode, $width, $height);

        $params['certificateQrCodeUrl'] = 'https://example.com/certificate_records/358?code=COURSE2026000001';
        $certificate->setCertificateParams($params);
        $withQrCode = $builder->getCertificateImgByBase64($certificate, 0.5);
        $this->assertPngImage($withQrCode, $width, $height);

        $this->assertNotSame($withoutQrCode, $withQrCode, 'Enabling the QR code must change the rendered certificate.');
        $this->assertCount(0, Finder::create()->files()->in($this->directory));
    }

    public function templateProvider()
    {
        return [
            'horizontal with stamp and fixed expiry' => ['horizontal', HorizontalImgBuilder::class, 1754, 1240, '2027-09-28', true, '完成课程学习，特发此证。'],
            'vertical without stamp and perpetual validity' => ['vertical', VerticalImgBuilder::class, 1240, 1754, '长期有效', false, '完成课程学习，特发此证。'],
            'horizontal with formatted notes' => ['horizontal', HorizontalImgBuilder::class, 1754, 1240, '2027-09-28', true, "正文<br><medium>中字说明</medium><br><small>1.第一条说明<br/>\r\n2.第二条说明<br/>3.第三条说明</small>"],
            'vertical with formatted notes' => ['vertical', VerticalImgBuilder::class, 1240, 1754, '长期有效', false, "正文<br><medium>中字说明</medium><br><small>1.第一条说明<br>\n2.第二条说明<br />3.第三条说明</small>"],
        ];
    }

    /**
     * @dataProvider contentProvider
     */
    public function testContentFormatting($content, $length, $expectedText, $expectedScales)
    {
        $builder = $this->createContentBuilder();
        $lines = $builder->layout($content, $length);
        $this->assertSame($expectedText, array_map(function ($line) {
            return implode('', array_column($line, 'text'));
        }, $lines));
        $this->assertSame($expectedScales, array_map(function ($line) {
            return array_column($line, 'scale');
        }, $lines));
    }

    public function contentProvider()
    {
        return [
            'all line break spellings and empty lines' => [
                "正文<br><BR/><br />1.说明<br>\r\n2.说明<br>\r3.说明<br>\n0", 60,
                ['        正文', '', '', '1.说明', '2.说明', '3.说明', '0'],
                [[1], [], [], [1], [1], [1], [1]],
            ],
            'plain textarea newlines never force a line break' => [
                "正文\r\n第一条\n第二条\r第三条", 60,
                ['        正文第一条第二条第三条'], [[1]],
            ],
            'small text also ignores textarea newlines' => [
                "正文<br>\r\n<small>1.说明\n2.说明\r3.说明</small>", 60,
                ['        正文', '1.说明2.说明3.说明'], [[1], [0.6]],
            ],
            'inline small text restores body size and nests without further shrinking' => [
                '正文<SMALL>小字<small>嵌套</small>说明</SMALL>结尾', 60,
                ['        正文小字嵌套说明结尾'], [[1, 0.6, 1]],
            ],
            'inline medium text restores body size and nests without further shrinking' => [
                '正文<MEDIUM>中字<medium>嵌套</medium>说明</MEDIUM>结尾', 60,
                ['        正文中字嵌套说明结尾'], [[1, 0.8, 1]],
            ],
            'medium text wraps using its intermediate width' => [
                '正文<br><medium>'.str_repeat('字', 38).'</medium><br>结尾', 60,
                ['        正文', str_repeat('字', 37), '字', '结尾'], [[1], [0.8], [0.8], [1]],
            ],
            'vertical medium text still wraps' => [
                '正文<br><medium>'.str_repeat('字', 26).'</medium>', 40,
                ['        正文', str_repeat('字', 25), '字'], [[1], [0.8], [0.8]],
            ],
            'small text inside medium restores medium size across line breaks' => [
                '<medium>中字<small>小字</small><br>中字</medium>正文', 60,
                ['        中字小字', '中字正文'], [[1, 0.8, 0.6], [0.8, 1]],
            ],
            'medium inside small keeps small size' => [
                '<small>小字<medium>仍是小字</medium>小字</small>正文', 60,
                ['        小字仍是小字小字正文'], [[1, 0.6, 1]],
            ],
            'medium attributes stay literal and unmatched closing tags keep body size' => [
                '</medium><medium size="80">正文</medium>', 200,
                ['        <medium size="80">正文'], [[1]],
            ],
            'each numbered note is one smaller line' => [
                '正文<br><small>1.本证书仅证明持证人完成本次商事调解员专项培训学习，不作为执业资格凭证。<br>2.证书编号可在【XX平台】查询核验。<br>3.证书涂改、伪造无效，遗失不补。</small>', 60,
                ['        正文', '1.本证书仅证明持证人完成本次商事调解员专项培训学习，不作为执业资格凭证。', '2.证书编号可在【XX平台】查询核验。', '3.证书涂改、伪造无效，遗失不补。'],
                [[1], [0.6], [0.6], [0.6]],
            ],
            'small text wraps using its smaller width' => [
                '正文<br><small>'.str_repeat('字', 51).'</small><br>结尾', 60,
                ['        正文', str_repeat('字', 50), '字', '结尾'], [[1], [0.6], [0.6], [1]],
            ],
            'vertical small text still wraps' => [
                '正文<br><small>'.str_repeat('字', 34).'</small>', 40,
                ['        正文', str_repeat('字', 33), '字'], [[1], [0.6], [0.6]],
            ],
            'unsupported tags and attributes stay literal' => [
                '<small>x</small><b>y</b><br x><script>z</script>', 200,
                ['        x<b>y</b><br x><script>z</script>'], [[1, 0.6, 1]],
            ],
            'unmatched closing tag never enables small text' => [
                '</small>正文<br>结尾', 60, ['        正文', '结尾'], [[1], [1]],
            ],
        ];
    }

    public function testPlainContentKeepsExistingSegmentation()
    {
        $builder = $this->createContentBuilder();
        $content = str_repeat('完成课程学习，特发此证。English 123 ', 4);
        foreach ([40, 60] as $length) {
            $lines = $builder->layout($content, $length);
            $this->assertSame($builder->processContentSegmentation($content, $length), array_map(function ($line) {
                return $line[0]['text'];
            }, $lines));
        }
    }

    /**
     * @dataProvider orientationProvider
     */
    public function testDrawsMediumAndSmallNotesOnSeparateLinesAndRestoresBodySize($builderClass, $x, $y)
    {
        $settings = [];
        $builder = $this->getMockBuilder($builderClass)
            ->setConstructorArgs([new Biz([
                'root_directory' => dirname(__DIR__, 4),
                'topxia.upload.public_directory' => $this->directory,
            ])])
            ->setMethods(['imageTtfText'])
            ->getMock();
        $builder->method('imageTtfText')->willReturnCallback(function ($setting) use (&$settings) {
            $settings[] = $setting;
        });
        $certificate = new Certificate();
        $property = new \ReflectionProperty(Certificate::class, 'certificateContent');
        $property->setAccessible(true);
        $property->setValue($certificate, "正\r\n文<br><medium>中字<br>说明</medium><br>\r\n<small>1.说\n明<br>2.说\r明<br>3.说明</small><br>结尾");
        $method = new \ReflectionMethod($builderClass, 'setCertificateContent');
        $method->setAccessible(true);
        $method->invoke($builder, $certificate);

        $this->assertSame(['        正文', '中字', '说明', '1.说明', '2.说明', '3.说明', '结尾'], array_column($settings, 'txt'));
        $this->assertEquals([80, 64, 64, 48, 48, 48, 80], array_column($settings, 'fontSize'));
        $this->assertEquals([$x, $x, $x, $x, $x, $x, $x], array_column($settings, 'x'));
        $this->assertEquals([$y, $y + 112, $y + 201.6, $y + 291.2, $y + 358.4, $y + 425.6, $y + 537.6], array_column($settings, 'y'), '', 0.001);
    }

    public function orientationProvider()
    {
        return [
            [HorizontalImgBuilder::class, 542, 1113],
            [VerticalImgBuilder::class, 454, 1156],
        ];
    }

    private function createContentBuilder()
    {
        $biz = new Biz([
            'root_directory' => dirname(__DIR__, 4),
            'topxia.upload.public_directory' => $this->directory,
        ]);

        return new class($biz) extends HorizontalImgBuilder {
            public function layout($content, $length)
            {
                return $this->getCertificateContentLines($content, $length);
            }
        };
    }

    private function assertPngImage($base64, $width, $height)
    {
        $binary = base64_decode($base64, true);
        $this->assertNotFalse($binary);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($binary, 0, 8));

        $size = getimagesizefromstring($binary);
        $this->assertSame($width, $size[0]);
        $this->assertSame($height, $size[1]);
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
        $this->assertSame('image/png', $size['mime']);

        $image = imagecreatefromstring($binary);
        $this->assertNotFalse($image);
        imagedestroy($image);
    }
}

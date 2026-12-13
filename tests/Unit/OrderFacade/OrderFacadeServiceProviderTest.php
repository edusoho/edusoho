<?php

namespace Tests\Unit\OrderFacade;

use Biz\BaseTestCase;
use Biz\OrderFacade\OrderFacadeServiceProvider;
use Biz\OrderFacade\Product\ClassroomProduct;
use Biz\OrderFacade\Product\CourseProduct;

class OrderFacadeServiceProviderTest extends BaseTestCase
{
    public function testRegister()
    {
        $biz = $this->getBiz();

        $biz->register(new OrderFacadeServiceProvider());

        $product1 = $biz['order.product.'.CourseProduct::TYPE];
        $product2 = $biz['order.product.'.CourseProduct::TYPE];

        $this->assertNotSame($product1, $product2);
        $this->assertInstanceOf('Biz\OrderFacade\Product\CourseProduct', $biz['order.product.'.CourseProduct::TYPE]);
        $this->assertInstanceOf('Biz\OrderFacade\Product\ClassroomProduct', $biz['order.product.'.ClassroomProduct::TYPE]);

        $this->assertInstanceOf('Biz\OrderFacade\Command\Deduct\PickedDeductWrapper', $biz['order.product.picked_deduct_wrapper']);
        $this->assertInstanceOf('Biz\OrderFacade\Command\Deduct\AvailableDeductWrapper', $biz['order.product.available_deduct_wrapper']);
    }

    public function testWechatAppPaymentDefaultsToFormalEnvWhenSettingMissing()
    {
        $biz = $this->getBiz();
        $this->createService('System:SettingService')->set('wechat_app', [
            'enabled' => 1,
            'appid' => 'wx-appid',
            'secret' => 'wx-secret',
            'offerId' => '145001',
            'virtualPayEnv' => 1,
            'virtualPayAppKey' => 'formal-key',
            'virtualPaySandboxAppKey' => 'sandbox-key',
        ]);

        $biz->register(new OrderFacadeServiceProvider());

        $paymentOptions = $biz['payment.platforms.options'];
        $this->assertEquals(0, $paymentOptions['wechat_app']['env']);
        $this->assertEquals('', $paymentOptions['wechat_app']['sandboxAppKey']);
    }
}

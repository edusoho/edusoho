import Coin from './coin';
import PaySDK from './pay/sdk';
import notify from 'common/notify';

class CashierForm {
  constructor(props) {
    this.$form = $(props.element);
    this.$priceList = this.$form.find('#order-center-price-list');

    this.validator = this.$form.validate();

    this.initEvent();
    this.initCoin();

    this.paySdk = new PaySDK();

    this.paySdk.checkOrderStatus();
  }

  initCoin() {
    let $coin = $('#coin-use-section');
    if ($coin.length > 0) {
      this.coin = new Coin({
        $coinContainer: $coin,
        cashierForm: this,
        $form: this.$form
      });
    }
  }

  initEvent() {
    let $form = this.$form;

    $form.on('click', '.js-pay-type', event => this.switchPayType(event));
    $form.on('click', '.js-pay-btn', event => this.payOrder(event));
    $form.on('addPriceItem', (event, id, title, price) => this.addPriceItem(event, id, title, price));
    $form.on('removePriceItem', (event, id) => this.removePriceItem(event, id));
    $form.on('changeCoinPrice', (event, price) => this.changeCoinPrice(event, price));

  }

  payOrder(event) {
    let $form = this.$form;
    let params = this.formDataToObject($form);
    const alipayHandoffUrl = $form.data('alipayHandoffUrl');
    if ($form.valid()) {
      let $btn = $(event.currentTarget);
      if (params.payment === 'alipay' && alipayHandoffUrl) {
        if (this.preparingAlipay) return;
        this.preparingAlipay = true;
        $btn.button('loading');
        Promise.resolve($.ajax({
          url: alipayHandoffUrl,
          type: 'POST',
          dataType: 'json',
          headers: {
            Accept: 'application/vnd.edusoho.v2+json',
            'X-CSRF-Token': $('meta[name=csrf-token]').attr('content'),
          },
          data: {
            handoff: 'web',
            coinAmount: params.coinAmount || 0,
            payPassword: params.payPassword ? window.XXTEA.encryptToBase64(params.payPassword, 'EduSoho') : '',
          },
        })).then(payment => {
          if (payment.handoffUrl) {
            window.location.href = payment.handoffUrl;
          } else if (payment.status === 'paid') {
            window.location.reload();
          } else {
            throw new Error('订单当前无法付款，请返回订单列表查看。');
          }
        }).catch(error => {
          this.preparingAlipay = false;
          $btn.button('reset');
          const apiError = error.responseJSON && error.responseJSON.error;
          notify('danger', apiError ? apiError.message : error.message || Translator.trans('cashier.pay.error_message'));
        });
        return;
      }
      $btn.button('loading');

      params.payAmount = $form.find('.js-pay-price').text();
      this.paySdk.cancelCheckOrder();
      this.paySdk.pay(params);
      $btn.button('reset');
    }
  }

  switchPayType(event) {
    let $this = $(event.currentTarget);
    if (!$this.hasClass('active')) {
      $this.addClass('active').siblings().removeClass('active');
      $('input[name=\'payment\']').val($this.attr('id'));
    }
  }

  calcPayPrice(coinAmount) {
    $.post(this.$form.data('priceUrl'), {
      coinAmount
    }).done((res) => {
      this.$form.find('.js-pay-price').text(res.data);

      if (!$('.js-no-payment').length) {
        return null;
      }

      if (res.data == '￥0.00') {
        $('.js-no-payment').removeAttr('disabled');
        $('.js-no-payment').removeClass('cd-btn-default');
        $('.js-no-payment').addClass('cd-btn-primary');
      }
    });
  }

  formDataToObject($form) {
    let params = {},
      formArr = $form.serializeArray();
    for (let index in formArr) {
      params[formArr[index].name] = formArr[index].value;
    }

    return params;
  }

  hasPriceItem(event, id) {
    let $priceItem = $(`#${id}`);
    if ($priceItem.length) {
      return true;
    }

    return false;
  }

  addPriceItem(event, id, title, price) {
    let $priceItem = $(`#${id}`);

    if (this.hasPriceItem(event, id)) {
      $priceItem.remove();
    }

    let html = `
      <div class="order-center-price" id="${id}">
        <div class="order-center-price__title">${title}</div>
        <div class="order-center-price__content">-${price}</div>
      </div>
    `;

    this.$priceList.append(html);
  }

  removePriceItem(event, id) {
    let $priceItem = $(`#${id}`);

    if (this.hasPriceItem(event, id)) {
      $priceItem.remove();
    }
  }

  changeCoinPrice(event, price) {
    let $payCoin = this.$form.find('.js-pay-coin');
    $payCoin.text(price);
  }
}


export default CashierForm;

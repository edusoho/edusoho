<template>
  <div class="payPage">
    <e-loading v-if="isLoading">
      <e-loading-state
        :status="paymentFeedbackStage === 'error' ? 'error' : 'pending'"
        :label="paymentFeedbackText"
        :error-text="$t('loading.readFailed')"
      />
    </e-loading>
    <div class="payPage__order">
      <div class="order__head order--line">
        支付方式
      </div>
      <div class="order__infomation">
        <div class="title">{{ detail.title }}</div>
        <div class="sum">
          <span>待支付</span>
          <span class="sum__price"
            >¥ <span class="num">{{ detail.pay_amount | toMoney }}</span></span
          >
        </div>
        <div class="payWay">
          <div
              v-show="paySettings.alipayEnabled"
            :class="[
              'payWay__item',
              { 'payWay__item--selected': payWay === 'Alipay_LegacyH5' },
            ]"
            @click="
              payWay = 'Alipay_LegacyH5';
              selected = true;
            "
          >
            <img class="correct" src="static/images/correct.png" />
            <div class="right" />
            <img src="static/images/zfb.png" />
          </div>
          <div
            v-show="paySettings.wxpayEnabled"
            :class="[
              'payWay__item',
              { 'payWay__item--selected': payWay === 'WechatPay_H5' },
            ]"
            @click="
              payWay = 'WechatPay_H5';
              selected = false;
            "
          >
            <img class="correct" src="static/images/correct.png" />
            <div class="right" />
            <img src="static/images/wx.png" />
          </div>
        </div>
      </div>
    </div>
    <div
      :class="['payPage__payBtn', { disabled: !validPayWay }]"
      @click="handlePay"
    >
      <span v-if="paymentFeedbackText && !isLoading" role="status">{{ paymentFeedbackText }}</span>
      <template v-else>{{ validPayWay ? '立即支付' : '无可用支付方式' }}</template>
    </div>
  </div>
</template>

<script>
import Api from '@/api';
import { startWechatAlipayPayment } from '@/utils/wechat-alipay-payment';
import { mapState } from 'vuex';
import { Toast } from 'vant';
import checkoutFeedback from '@/mixins/checkoutFeedback';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';

export default {
  components: { ELoadingState },
  mixins: [checkoutFeedback],
  data() {
    return {
      detail: {},
      // WechatPay_JsH5--微信内支付 WechatPay_H5--微信wap支付
      payWay: '',
      selected: true,
      paySettings: {},
      inWechat: this.isWeixinBrowser(),
      preparingAlipay: false,
      targetType: this.$route.query.targetType,
      timeoutId: -1,
      isLoading: true,
      paymentFeedbackStage: 'reading',
    };
  },
  computed: {
    ...mapState(['wechatSwitch']),
    validPayWay() {
      return this.payWay === 'Alipay_LegacyH5'
        ? this.paySettings.alipayEnabled
        : this.payWay === 'WechatPay_H5' && this.paySettings.wxpayEnabled;
    },
  },
  async created() {
    this.isLoading = true;
    try {
      this.paySettings = await Api.getSettings({
        query: {
          type: 'payment',
        },
      });
    } catch (err) {
      this.paymentFeedbackStage = 'error';
      Toast.fail(err.message);
      return;
    }
    if (this.paySettings.alipayEnabled && (!this.inWechat || !this.paySettings.wxpayEnabled)) {
      this.payWay = 'Alipay_LegacyH5';
    } else if (this.paySettings.wxpayEnabled) {
      this.payWay = 'WechatPay_H5';
    }
    const { sn, targetId } = this.$route.query;
    // 从我的订单入口进入
    Api.getOrderDetail({
      query: {
        sn,
      },
    })
      .then(res => {
        if (res.status === 'success' && targetId) {
          this.paymentFeedbackStage = 'returning';
          // 如果未关注公众号，挑战公众号页面
          if (this.wechatSwitch) {
            this.$router.replace({
              path: '/pay_success',
              query: {
                targetType: this.targetType,
                targetId: targetId,
              },
            });
            return;
          }

          if (this.targetType === 'vip') {
            this.$router.replace({
              path: `/${this.targetType}`,
              query: {
                backUrl: '/my/orders',
              },
            });
          } else {
            this.$router.replace({
              path: `/${this.targetType}/${this.targetId}`,
            });
          }
        }
        this.detail = Object.assign({}, res);
        this.isLoading = false;
        if (this.paymentFeedbackStage === 'reading') this.paymentFeedbackStage = null;
      })
      .catch(err => {
        this.paymentFeedbackStage = 'error';
        Toast.fail(err.message);
      });
  },
  beforeRouteLeave(to, from, next) {
    clearTimeout(this.timeoutId);
    next();
  },
  methods: {
    handlePay() {
      if (!this.validPayWay || !this.detail.sn) return;
      if (this.inWechat && this.payWay === 'Alipay_LegacyH5') {
        if (this.preparingAlipay) return;
        this.preparingAlipay = true;
        this.paymentFeedbackStage = 'preparing';
        return startWechatAlipayPayment(this.detail.sn)
          .catch(error => {
            this.paymentFeedbackStage = null;
            return Toast.fail(error.message);
          })
          .finally(() => {
            this.preparingAlipay = false;
            if (this.paymentFeedbackStage === 'preparing') this.paymentFeedbackStage = 'returning';
          });
      }
      const isWxPay = this.payWay === 'WechatPay_H5' && this.inWechat;
      if (isWxPay) {
        this.paymentFeedbackStage = 'returning';
        window.location.href =
          `${window.location.origin}/pay/center/wxpay_h5?pay_amount=` +
          `${this.detail.pay_amount}&title=${this.detail.title}&sn=${this.detail.sn}&targetType=${this.targetType}&targetId=${this.targetId}`;
        return;
      }
      const returnUrl =
        window.location.origin +
        window.location.pathname +
        `#/pay_center?targetType=${this.targetType}&targetId=${this.targetId}`;
      this.paymentFeedbackStage = 'preparing';
      Api.createTrade({
        data: {
          gateway: this.payWay,
          type: 'purchase',
          orderSn: this.detail.sn,
          app_pay: 'Y',
          success_url: returnUrl,
        },
      })
        .then(res => {
          if (this.payWay === 'WechatPay_H5') {
            this.getTradeInfo(res.tradeSn).then(() => {
              this.paymentFeedbackStage = 'returning';
              window.location.href = res.mwebUrl;
            });
            return;
          }
          this.paymentFeedbackStage = 'returning';
          window.location.href = res.payUrl;
        })
        .catch(err => {
          this.paymentFeedbackStage = null;
          Toast.fail(err.message);
        });
    },
    isWeixinBrowser() {
      return /micromessenger/.test(navigator.userAgent.toLowerCase());
    },
    getTradeInfo(tradeSn) {
      // 轮询问检测微信外支付是否支付成功
      this.paymentFeedbackStage = 'processing';
      return Api.getTrade({
        query: {
          tradesSn: tradeSn,
        },
      })
        .then(res => {
          if (res.isPaid) {
            // if (this.wechatSwitch) {
            //   this.$router.replace({
            //     path: '/pay_success',
            //     query: {
            //       paidUrl: window.location.origin + res.paidSuccessUrlH5,
            //     },
            //   });
            //   return;
            // }
            this.paymentFeedbackStage = 'returning';
            window.location.href = res.paidSuccessUrlH5;
            return;
          }
          this.timeoutId = setTimeout(() => {
            this.getTradeInfo(tradeSn);
          }, 2000);
        })
        .catch(err => {
          this.paymentFeedbackStage = null;
          Toast.fail(err.message);
        });
    },
  },
};
</script>

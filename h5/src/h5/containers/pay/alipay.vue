<template>
  <main class="alipay-checkout">
    <h1>支付宝付款</h1>
    <e-loading v-if="screen === 'loading'">
      <e-loading-state :label="paymentFeedbackText || $t('checkoutLoading.readingOrder')" />
    </e-loading>
    <template v-else-if="screen === 'login'">
      <p>请使用下单时的网校账号登录，继续支付原订单。</p>
      <van-button type="info" @click="login">登录</van-button>
    </template>
    <template v-else-if="screen === 'denied'">
      <p>当前账号无法查看或支付此订单，请使用下单账号登录。</p>
      <van-button type="info" @click="switchAccount">切换账号</van-button>
    </template>
    <template v-else-if="screen === 'bind_mobile'">
      <p>请先给当前网校账号绑定手机号，再在浏览器中用短信验证码登录付款。</p>
      <van-button type="info" @click="bindMobile">绑定手机号</van-button>
    </template>
    <p v-else-if="screen === 'no_login_method'">当前网校账号无法在浏览器中登录，暂时无法继续支付宝支付。</p>
    <template v-else-if="screen === 'payment'">
      <p>{{ order.title }}</p>
      <p>订单号 {{ order.sn }}</p>
      <p>应付金额 ¥{{ order.payAmount | toMoney }}</p>
      <van-button
        v-if="order.status === 'pending'"
        type="info"
        :loading="submitting"
        :loading-text="$t('checkoutLoading.preparingPayment')"
        @click="pay"
      >使用支付宝付款</van-button>
      <p v-else>{{ statusMessage }}</p>
    </template>
    <template v-else>
      <p>暂时无法加载订单，请重试。</p>
      <van-button type="info" @click="loadOrder">重试</van-button>
    </template>
  </main>
</template>

<script>
import Api from '@/api';
import { Toast } from 'vant';
import * as types from '@/store/mutation-types';
import { isAlipayOrderReference } from '@/utils/alipay-checkout';
import { startWechatAlipayPayment } from '@/utils/wechat-alipay-payment';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import checkoutFeedback from '@/mixins/checkoutFeedback';

export default {
  components: { ELoadingState },
  mixins: [checkoutFeedback],
  data() {
    return {
      order: null,
      screen: 'loading',
      submitting: false,
      inWechat: /micromessenger/i.test(navigator.userAgent),
    };
  },
  computed: {
    sn() {
      return this.$route.query.sn;
    },
    statusMessage() {
      return {
        paid: '订单已支付',
        closed: '订单已关闭',
        expired: '订单已过期',
        unavailable: '当前站点暂未开放支付宝支付',
      }[this.order.status];
    },
  },
  watch: {
    sn: 'loadOrder',
  },
  created() {
    this.loadOrder();
  },
  methods: {
    async loadOrder() {
      const sn = this.sn;
      this.order = null;
      if (!isAlipayOrderReference(sn)) {
        this.screen = 'denied';
        return;
      }
      if (!this.$store.state.token) {
        this.screen = 'login';
        return;
      }

      this.screen = 'loading';
      this.paymentFeedbackStage = null;
      try {
        const order = await Api.getAlipayOrder({ query: { sn } });
        if (sn !== this.sn) return;
        if (this.inWechat && order.status === 'pending') {
          if (order.loginMethod === 'bind_mobile') {
            this.screen = 'bind_mobile';
          } else if (order.loginMethod === 'unavailable') {
            this.screen = 'no_login_method';
          } else {
            this.paymentFeedbackStage = 'preparing';
            await startWechatAlipayPayment(sn);
          }
          return;
        }
        this.order = order;
        this.screen = 'payment';
      } catch (error) {
        if (sn === this.sn && !this.handleAuthError(error)) this.screen = 'error';
      }
    },
    login() {
      if (isAlipayOrderReference(this.sn)) {
        this.$router.push({ name: 'login', query: { alipayOrder: this.sn } });
      }
    },
    bindMobile() {
      this.$router.push({ name: 'binding', query: { alipayOrder: this.sn } });
    },
    switchAccount() {
      this.$store.commit(types.USER_LOGOUT);
      this.$store.commit(types.SET_MOBILE_BIND, { is_bind_mobile: false, mobile_bind_mode: 'closed' });
      this.login();
    },
    handleAuthError(error) {
      if (error.code === 4030902) {
        this.order = null;
        this.screen = 'denied';
        return true;
      }
      if ([5, 11, 4040117].includes(error.code)) {
        this.$store.commit(types.USER_LOGOUT);
        this.order = null;
        this.screen = 'login';
        return true;
      }
      return false;
    },
    async pay() {
      if (this.inWechat || this.submitting || this.screen !== 'payment' || this.order.status !== 'pending') return;
      const sn = this.sn;
      this.submitting = true;
      try {
        const payment = await Api.startAlipayPayment({ query: { sn } });
        if (sn !== this.sn) return;
        if (payment.status === 'pending' && payment.payUrl) {
          window.location.href = payment.payUrl;
        } else {
          this.order.status = payment.status;
        }
      } catch (error) {
        if (sn === this.sn && !this.handleAuthError(error)) {
          Toast.fail(error.message || '暂时无法发起付款，请重试。');
        }
      } finally {
        this.submitting = false;
      }
    },
  },
};
</script>

<style scoped>
.alipay-checkout {
  margin: 24px auto;
  max-width: 480px;
  padding: 16px;
}

.alipay-checkout h1 {
  font-size: 20px;
  margin-bottom: 16px;
}

.alipay-checkout p {
  margin-bottom: 12px;
  overflow-wrap: anywhere;
}
</style>

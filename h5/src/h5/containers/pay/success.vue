<template>
  <div class="pay-success-container">
    <div class="pay-success-text">
      <i class="h5-icon h5-icon-check" />
      <span class="text-18 success-text">支付成功！</span>
      <div class="mt5 text-14 color-red">
        为享受更好的教学服务，建议您开启课程通知。
      </div>
    </div>
    <div v-if="wechatSettings" class="qrcode-img-container">
      <img :src="wechatSettings.official_qrcode" alt="" />
    </div>
    <div class="press-img-container">
      <img src="static/images/wechat_press.png" alt="" />
      <div class="press-text text-14">请长按二维码开启课程通知</div>
    </div>
    <van-button type="primary" class="btn-back-course" @click="backToCourse">
      <span v-if="paymentFeedbackText" role="status">{{ paymentFeedbackText }}</span>
      <template v-else>返回课程</template>
    </van-button>
  </div>
</template>

<script>
import { mapState } from 'vuex';
import checkoutFeedback from '@/mixins/checkoutFeedback';

export default {
  mixins: [checkoutFeedback],
  data() {
    return {
      targetId: this.$route.query.targetId || '',
      targetType: this.$route.query.targetType || '',
      paidUrl: this.$route.query.paidUrl,
    };
  },
  computed: {
    ...mapState(['wechatSwitch', 'wechatSettings']),
  },
  created() {
    if (!this.wechatSwitch) {
      this.$router.replace({
        path: '/',
      });
    }
  },
  methods: {
    backToCourse() {
      this.paymentFeedbackStage = 'returning';
      if (this.paidUrl) {
        window.location.href = this.paidUrl;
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
    },
  },
};
</script>

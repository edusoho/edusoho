<template>
  <div class="register mobile-binding">
    <e-loading v-if="isLoading" :transparent="submitLoading || sendSmsLoading || loginTransitionState === 'pending'" />
    <span class="register-title">绑定手机</span>

    <van-field
      v-model="bindingInfo.mobile"
      :border="false"
      :error-message="errorMessage.mobile"
      placeholder="请输入手机号"
      max-length="11"
      @blur="validateMobileOrPsw('mobile')"
      @keyup="validatedChecker()"
    />

    <e-drag
      v-if="dragEnable"
      ref="dragComponent"
      :key="dragKey"
      @success="handleSmsSuccess"
    />

    <van-field
      v-model="bindingInfo.smsCode"
      :border="false"
      type="text"
      center
      clearable
      max-length="6"
      placeholder="请输入验证码"
    >
      <van-button
        slot="button"
        :disabled="count.codeBtnDisable || !validated.mobile"
        :loading="sendSmsLoading"
        :loading-text="$t('loading.sendingCode')"
        size="small"
        type="primary"
        @click="clickSmsBtn"
      >
        发送验证码
        <span v-show="count.showCount">({{ count.num }})</span>
      </van-button>
    </van-field>

    <div class="binding-btn w-full">
      <van-button
      :disabled="btnDisable"
      type="primary"
      class="primary-btn mb32 w-full"
      :loading="submitLoading"
      :loading-text="$t('loading.bindingMobile')"
      @click="handleSubmit"
      >确认绑定</van-button
    >
    </div>
    <e-loading-state
      :status="loginTransitionState === 'idle' ? 'ready' : loginTransitionState"
      :rows="0"
      :label="$t('loading.returning')"
      :error-text="$t('loading.readFailed')"
    />
    

    <div
      v-if="mobileBind.mobile_bind_mode === 'option' && !$route.query.alipayOrder"
      class="mobile-bindding__skipping"
    >
      <span @click="mobileBindSkip">跳过</span>
    </div>

    <div class="binding-tip">绑定手机号的三大理由</div>

    <div class="binding-reasons">
      <div class="binding-reasons__item">
        1、网信办规定，互联网注册用户要提供基于移动电话号码等真实身份。
      </div>
      <div class="binding-reasons__item">
        2、第三方登录出现故障是，仍能用手机号顺利登录，课程学习不受影响。
      </div>
      <div class="binding-reasons__item">
        3、即使您忘记了第三方账号的密码，仍能使用绑定的手机号和密码登录。
      </div>
    </div>
  </div>
</template>
<script>
import activityMixin from '@/mixins/activity';
import redirectMixin from '@/mixins/saveRedirect';
import { mapActions, mapState, mapMutations } from 'vuex';
import EDrag from '&/components/e-drag';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import * as types from '@/store/mutation-types';
// eslint-disable-next-line no-unused-vars
import '@/utils/xxtea.js';
import { Toast, Dialog } from 'vant';
import rulesConfig from '@/utils/rule-config.js';

export default {
  mixins: [activityMixin, redirectMixin],
  components: {
    EDrag,
    ELoadingState,
  },
  data() {
    return {
      bindingInfo: {
        mobile: '',
        smsToken: '',
        dragCaptchaToken: undefined,
        type: this.$route.query.alipayOrder ? 'smsBind' : 'register',
      },
      dragEnable: false,
      dragKey: 0,
      errorMessage: {
        mobile: '',
      },
      validated: {
        mobile: false,
      },
      count: {
        showCount: false,
        num: 120,
        codeBtnDisable: false,
      },
      submitLoading: false,
      sendSmsLoading: false,
      isShowDialog: false,
    };
  },
  computed: {
    ...mapState({
      isLoading: state => state.isLoading,
      mobileBind: state => state.mobile_bind,
    }),
    btnDisable() {
      return !this.bindingInfo.mobile || !this.bindingInfo.smsCode;
    },
  },
  methods: {
    ...mapActions(['addUser', 'setMobile', 'sendSmsCenter', 'userLogin']),
    ...mapMutations([types.SET_MOBILE_BIND]),
    validateMobileOrPsw(type = 'mobile') {
      const ele = this.bindingInfo[type];
      const rule = rulesConfig[type];

      if (ele.length == 0) {
        this.errorMessage[type] = '';
        return false;
      }

      if (type === 'encrypt_password' && ele.length > 20) {
        this.errorMessage[type] = '最大输入20个字符';
        return false;
      }

      this.errorMessage[type] = !rule.validator(ele) ? rule.message : '';
    },
    validatedChecker() {
      const mobile = this.bindingInfo.mobile;
      const rule = rulesConfig.mobile;

      this.validated.mobile = rule.validator(mobile);
    },
    showDialog() {
      Dialog.alert({
        title: '手机号已绑定，请更换手机号',
        confirmButtonText: '我知道了',
        confirmButtonColor: '#03C777',
        messageAlign: 'left',
        message: `手机号已被绑定，如何处理？\n\n1、PC端登录原有手机号修改绑定手机号。\n2、原有手机号注销。\n3、如以上均不能处理，可联系网校管理员。`,
      });
    },
    handleSmsSuccess(token) {
      this.bindingInfo.dragCaptchaToken = token;
      this.handleSendSms();
    },
    handleSubmit() {
      const { mobile, smsCode, smsToken } = this.bindingInfo;

      this.submitLoading = true;
      this.setMobile({
        query: {
          mobile,
        },
        data: {
          smsCode,
          smsToken,
        },
      })
        .then(res => {
          Toast.success({
            duration: 2000,
            message: '绑定成功',
          });
          this[types.SET_MOBILE_BIND]({
            is_bind_mobile: true,
          });
          this.afterLogin();
        })
        .catch(err => {
          Toast.fail(err.message);
        })
        .finally(() => {
          this.submitLoading = false;
        });
    },
    clickSmsBtn() {
      if (!this.dragEnable) {
        this.handleSendSms();
        return;
      }

      // 验证码组件更新数据
      if (!this.$refs.dragComponent.dragToEnd) {
        Toast(this.$t('toast.pleaseCompleteThePuzzleVerification'));
        return;
      }

      this.$refs.dragComponent.initDragCaptcha();
    },
    handleSendSms() {
      this.sendSmsLoading = true;
      this.sendSmsCenter(this.bindingInfo)
        .then(res => {
          this.bindingInfo.smsToken = res.smsToken;
          this.countDown();
        })
        .catch(err => {
          switch (err.code) {
            case 4030301:
            case 4030302:
              this.dragKey++;
              this.bindingInfo.dragCaptchaToken = '';
              this.bindingInfo.smsToken = '';
              Toast.fail(err.message);
              break;
            case 4030107:
              this.showDialog();
              break;
            case 4030303:
              if (this.dragEnable) {
                Toast.fail(err.message);
              } else {
                this.dragEnable = true;
              }
              break;
            default:
              Toast.fail(err.message);
              break;
          }
        })
        .finally(() => {
          this.sendSmsLoading = false;
        });
    },
    // 倒计时
    countDown() {
      this.count.showCount = true;
      this.count.codeBtnDisable = true;
      this.count.num = 120;

      const timer = setInterval(() => {
        if (this.count.num <= 0) {
          this.count.codeBtnDisable = false;
          this.count.showCount = false;
          clearInterval(timer);
          return;
        }
        this.count.num--;
      }, 1000);
    },
    mobileBindSkip() {
      window.localStorage.setItem('mobile_bind_skip', '1');
      this.loginTransitionState = 'pending';
      this.jumpAction();
    },
  },
};
</script>

<style scoped>

.binding-btn {
  /* 小于 600px 的分辨率 */
@media (max-width: 600px) {
  .van-button {
    height: 44px !important;
  }
}

/* 大于等于 600px 的分辨率 */
@media (min-width: 600px) {
  .van-button {
    height: 4rem !important;
  }
}
}



.mobile-binding {
  position: relative;
  z-index: 1002;
}

.binding-tip {
  width: 100%;
  margin-bottom: 16px;
  font-size: 18px;
  color: #333;
  font-weight: bold;
}

.binding-reasons {
  padding: 16px;
  background-color: #eaf1fb;
  border-radius: 8px;
}

.binding-reasons .binding-reasons__item:not(:last-child) {
  margin-bottom: 24px;
}

.binding-reasons__item {
  font-size: 14px;
  color: #666;
}

.mobile-bindding__skipping {
  width: 100%;
  margin-top: -4vw;
  margin-bottom: 6vw;
  text-align: center;
  font-size: 16px;
  color: #666;
}
</style>

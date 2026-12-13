<template>
  <e-loading-state
    :status="oauthFeedbackState"
    :rows="0"
    :label="$t(loginTransitionState === 'pending' ? 'loading.returning' : oauthFeedbackLabel)"
    :error-text="$t('loading.readFailed')"
  />
</template>

<script>
import activityMixin from '@/mixins/activity';
import redirectMixin, { observeLoginNavigation } from '@/mixins/saveRedirect';
import * as types from '@/store/mutation-types';
import Api from '@/api';
import { Toast } from 'vant';
import { mapMutations, mapState } from 'vuex';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';

export default {
  name: 'SocialWx',
  components: { ELoadingState },
  mixins: [activityMixin, redirectMixin],
  data() {
    return { oauthFeedbackLabel: 'loading.authorizing' };
  },
  async created() {
    if (this.$store.state.token) {
      // 判断非首次登陆后的跳转
      const firstDirect = localStorage.getItem('first_direct');
      if (firstDirect == 1) {
        this.oauthFeedbackLabel = '';
        this.loginTransitionState = 'pending';
        this.jumpAction();
        return;
      }

      // 判断首次登陆后的跳转
      Toast.loading({
        message: '请稍后',
      });
      this.oauthFeedbackLabel = '';
      this.afterLogin();
      localStorage.setItem('first_direct', 1);
      return;
    }
    // 获取微信绑定状态
    const socialBinded_wx = localStorage.getItem('socialBinded_wx')
      ? JSON.parse(localStorage.getItem('socialBinded_wx'))
      : this.socialBinded.wx;

    this.setSocialStatus({ key: 'wx', status: socialBinded_wx });

    let code = location.search.match(/\?code.*&/g);

    if (!code) {
      localStorage.setItem('first_direct', 0);
      this.wxLogin();
      return;
    }
    Toast.loading({
      message: '正在登录',
    });
    this.oauthFeedbackLabel = 'loading.signingIn';
    code = code[0].slice(6, -1);
    await Api.login({
      params: {
        code: code,
        type: 'weixinmob',
      },
    })
      .then(res => {
        this.userLogin(res);
        Toast.clear();
        Toast.success({
          duration: 2000,
          message: '登录成功',
        });
        if (this.$route.query.alipayOrder) {
          this.oauthFeedbackLabel = '';
          this.afterLogin();
          return;
        }
        let routerDepth = this.socialBinded.wx ? -2 : -7;
        if (this.$route.query.callbackType) {
          routerDepth = routerDepth + 1;
        }
        localStorage.setItem('socialBinded_wx', true);
        this.oauthFeedbackLabel = 'loading.returning';
        this.$router.go(routerDepth);
      })
      .catch(err => {
        this.oauthFeedbackLabel = 'loading.returning';
        if (err.code === 4030115) {
          Toast.fail({ duration: 2000, message: err.message });
          this.redirectLogin();
          return;
        }
        // 更新微信绑定状态
        const socialBinded_wx = false;
        localStorage.setItem('socialBinded_wx', socialBinded_wx);

        window.location.href =
          '/login/bind/weixinmob?os=h5&_target_path=' +
          encodeURIComponent(location.pathname + location.hash);
      });
  },
  computed: {
    ...mapState(['socialBinded']),
    oauthFeedbackState() {
      if (this.loginTransitionState !== 'idle') return this.loginTransitionState;
      return this.oauthFeedbackLabel ? 'pending' : 'ready';
    },
  },
  methods: {
    ...mapMutations({
      setSocialStatus: types.SET_SOCIAL_STATUS,
      userLogin: types.USER_LOGIN,
    }),
    wxLogin() {
      Toast.loading({
        message: '请稍后',
      });
      const redirectUrl = encodeURIComponent(
        location.origin + location.pathname + location.hash,
      );
      window.location.href =
        'https://open.weixin.qq.com/connect/oauth2/authorize?appid=' +
        this.$route.query.weixinmob_key +
        '&redirect_uri=' +
        redirectUrl +
        '&response_type=code&scope=snsapi_base&state=123&connect_redirect=1#wechat_redirect';
    },
    redirectLogin() {
      this.oauthFeedbackLabel = '';
      this.loginTransitionState = 'pending';
      setTimeout(() => {
        observeLoginNavigation(this, this.$router.replace({
          name: 'login',
          query: {
            ...this.$route.query,
            forbidWxLogin: true,
          },
        }));
      }, 2000);
    },
  },
};
</script>

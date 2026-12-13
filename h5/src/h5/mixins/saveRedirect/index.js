import activityHandle from '@/mixins/activity/request';
import Api from '@/api';
import * as types from '@/store/mutation-types';
import { mapState, mapMutations } from 'vuex';
import { isAlipayOrderReference } from '@/utils/alipay-checkout';

export function observeLoginNavigation(vm, navigation) {
  if (vm.loginTransitionState !== 'pending' || !navigation || typeof navigation.catch !== 'function') {
    return;
  }

  vm.loginTransitionNavigation = navigation;
  navigation.catch(error => {
    // Vue Router 3.3.4 rejects the original navigation if a guard hands off to another route.
    const redirected = error && error._isRouter && error.type === 1;
    if (vm.loginTransitionNavigation === navigation && !redirected) {
      vm.loginTransitionState = error && error._isRouter ? 'idle' : 'error';
    }
    // The original caller did not handle router rejections.
    throw error;
  });
}

/* 需要到登录权限的页面／组件，跳转前把当前路由记录下来 */
export default {
  data() {
    return {
      redirect: '',
      loginTransitionState: 'idle',
      loginTransitionNavigation: null,
    };
  },
  computed: {
    ...mapState({
      user: state => state.user,
    }),
  },
  created() {
    this.redirect = decodeURIComponent(this.$route.fullPath);
  },
  methods: {
    ...mapMutations([types.SET_MOBILE_BIND]),
    afterLogin() {
      const binding = this.checkMobileBind();
      this.loginTransitionState = 'pending';
      this.loginTransitionNavigation = null;
      binding
        .then(({ is_bind_mobile, mobile_bind_mode }) => {
          // res.mobile_bind_mode: constraint：强制绑定，option：非强制绑定，closed：不绑定
          this[types.SET_MOBILE_BIND]({ is_bind_mobile, mobile_bind_mode });

          const { alipayOrder } = this.$route.query;
          const alipayCheckout = isAlipayOrderReference(alipayOrder);
          if (!is_bind_mobile && (mobile_bind_mode === 'constraint' || (mobile_bind_mode === 'option' && !alipayCheckout))) {
            observeLoginNavigation(this, this.$router.replace({
              name: 'binding',
              query: alipayCheckout ? { alipayOrder } : {
                redirect: this.$route.query.redirect || this.$route.query.goto,
              },
            }));

            return;
          }

          setTimeout(this.jumpAction, 1000);
        }).catch(() => {
          setTimeout(this.jumpAction, 1000);
        })
    },
    jumpAction() {
      /* eslint handle-callback-err: 0 */
      const { alipayOrder } = this.$route.query;
      if (isAlipayOrderReference(alipayOrder)) {
        observeLoginNavigation(this, this.$router.replace({ name: 'alipay_continue', query: { sn: alipayOrder } }));
        return;
      }
      const rawRedirect = this.$route.query.redirect || this.$route.query.goto;
      // Vue Router 已解码 query；仅兼容仍整体编码的旧返回地址，保留页面参数的编码。
      const redirect = rawRedirect
        ? (rawRedirect.startsWith('/') ? rawRedirect : decodeURIComponent(rawRedirect))
        : '/';
      const backUrl = this.$route.query.skipUrl
        ? decodeURIComponent(this.$route.query.skipUrl)
        : '';

      const callbackType = this.$route.query.callbackType; // 不能用type, 和人脸识别种的type 冲突。。。
      const activityId = this.$route.query.activityId;
      const callback = decodeURIComponent(this.$route.query.callback);

      if (callbackType) {
        switch (callbackType) {
          case 'marketing':
            activityHandle(activityId, callback);
            break;
          default:
            break;
        }
        this.loginTransitionState = 'idle';
        return;
      }

      if (/^\/(app|portal|console)(\/|$|\?)/.test(redirect)) {
        window.location.replace(redirect);
        return;
      }

      if (backUrl) {
        observeLoginNavigation(this, this.$router.replace({
          path: redirect,
          query: { backUrl },
        }));
        return;
      }

      observeLoginNavigation(this, this.$router.replace({ path: redirect }));
    },
    checkMobileBind() {
      return Api.mobileBindCheck({
        query: { userId: this.user.id },
      });
    },
    upgradePassword() {
      observeLoginNavigation(this, this.$router.replace({
        name: 'password_reset',
        query: {
          upgradePassword: 1,
        }
      }));
    },
  },
};

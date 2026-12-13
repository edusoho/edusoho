import axios from 'axios';
import store from '@/store';
import router from '@/router';
import * as types from '@/store/mutation-types';
import { isAlipayOrderReference } from '@/utils/alipay-checkout';

const axiosH5Instance = axios.create({});

// 状态码
const statusCode = {
  EXPIRED_CREDENTIAL: 5,
  TOKEN_NOT_EXIST: 4040117,
};

axiosH5Instance.interceptors.request.use(
  config => {
    if (config.interceptor === 'end') {
      return config;
    }
    if (config.name.indexOf('Live') === -1) {
      config.headers.Accept = 'application/vnd.edusoho.v2+json';
    }

    if (["/api/pages/h5/settings"].includes(config.url) === false) {
      // config.headers.SessionIgnore = 1;
    }

    if (store.state.token) {
      // config.headers['X-CSRF-Token'] = store.state.token;
      config.headers['X-Auth-Token'] = store.state.token;
    }
    // 自定义配置显示 loading 动画
    if (config.disableLoading) {
      return config;
    }

    if (!config.hideLoading) {
      store.commit('UPDATE_LOADING_STATUS', true);
    }

    return config;
  },
  error => Promise.reject(error),
);

axiosH5Instance.interceptors.response.use(
  res => {
    store.commit('UPDATE_LOADING_STATUS', false);

    if (!res.data || res.data.hash) {
      return res;
    }

    return res.data;
  },
  error => {
    store.commit('UPDATE_LOADING_STATUS', false);

    let code = '';
    switch (error.response.status) {
      case 401:
      case 404:
        code = error.response.data.error.code;
        // 待解决：错误码没有统一，这种判断方式需要之后接口错误码统一之后才可用
        // token过期的情况
        if (!(error.config && error.config.skipLoginRedirect) && (
          code === statusCode.EXPIRED_CREDENTIAL ||
          code === statusCode.TOKEN_NOT_EXIST
        )) {
          store.commit(types.USER_LOGOUT);
          const route = router.currentRoute;
          const alipayOrder = route.name === 'alipay_continue' ? route.query.sn : route.query.alipayOrder;
          if (isAlipayOrderReference(alipayOrder)) {
            if (route.name !== 'login') {
              router.replace({ name: 'login', query: { alipayOrder } }, () => {});
            }
            break;
          }
          router.replace(
            {
              // 待解决：replace 会导致返回按钮的功能有问题
              name: 'login',
              query: { redirect: router.currentRoute.fullPath },
            },
            () => {
              window.location.reload(); // redirect 为 '/' 时，需要刷新才能进入对应页面的问题
            },
          );
        }
        break;
      default:
        break;
    }

    console.error(error.response.data.error.message)

    return Promise.reject(error.response.data.error);
  },
);

export default axiosH5Instance;

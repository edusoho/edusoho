/* eslint-env jest */
import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Api from '@/api';
import PasswordLogin from '@/containers/login/index.vue';
import SmsLogin from '@/containers/login/fastlogin.vue';
import Register from '@/containers/register/index.vue';
import Social from '@/containers/login/social/index.vue';
import Binding from '@/containers/binding/index.vue';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import * as types from '@/store/mutation-types';

jest.mock('@/api', () => ({}));
jest.mock('@/mixins/activity/request', () => jest.fn());
jest.mock('&/components/e-drag', () => ({}));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/dialog', () => ({}));
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), {
  loading: jest.fn(), success: jest.fn(), clear: jest.fn(), fail: jest.fn(),
}));

const localVue = createLocalVue();
localVue.use(Vuex);

function deferred() {
  let resolve;
  let reject;
  const promise = new Promise((resolveRequest, rejectRequest) => {
    resolve = resolveRequest;
    reject = rejectRequest;
  });
  return { promise, resolve, reject };
}

const flush = async wrapper => {
  for (let turn = 0; turn < 8; turn++) await Promise.resolve();
  await wrapper.vm.$nextTick();
};

const target = '/goods/4/show?targetId=19';
let wrapper;

function mountAuth(component, actions = {}, query = {}) {
  const route = {
    fullPath: '/login', params: {}, query: { redirect: target, ...query },
  };
  const router = { replace: jest.fn(), push: jest.fn(), go: jest.fn() };
  const store = new Vuex.Store({
    state: {
      token: '', user: { id: 7 }, socialBinded: {}, isLoading: false,
      mobile_bind: { mobile_bind_mode: 'option' },
    },
    actions,
    mutations: {
      [types.SET_MOBILE_BIND]: jest.fn(),
      [types.SET_SOCIAL_STATUS]: jest.fn(),
    },
  });
  wrapper = shallowMount(component, {
    localVue,
    store,
    stubs: { 'e-loading-state': ELoadingState, 'e-loading': true },
    mocks: { $route: route, $router: router, $t: key => key },
  });
  return router;
}

beforeEach(() => {
  jest.useFakeTimers();
  localStorage.clear();
  Api.getSettings = jest.fn().mockResolvedValue({ mode: 'email', auth: {} });
  Api.settingsCloud = jest.fn().mockResolvedValue({ sms_enabled: true });
  Api.settingsFace = jest.fn().mockResolvedValue({ login: { enabled: 0 } });
  Api.loginConfig = jest.fn().mockResolvedValue({ weixinmob_enabled: 0 });
  Api.mobileBindCheck = jest.fn();
});

afterEach(() => {
  if (wrapper) wrapper.destroy();
  jest.useRealTimers();
});

test('keeps password fields and original button reachability while handling a failed login', async () => {
  const request = deferred();
  const userLogin = jest.fn(() => request.promise);
  mountAuth(PasswordLogin, { userLogin });
  await flush(wrapper);
  wrapper.setData({ username: 'sample', password: 'password', privacyPolicy: false, userTerms: false });
  wrapper.vm.onSubmit();
  await flush(wrapper);

  expect(wrapper.text()).toContain('loading.signingIn');
  expect(wrapper.vm.btnDisable).toBe(false);
  expect(wrapper.vm.username).toBe('sample');
  expect(wrapper.vm.password).toBe('password');
  expect(userLogin).toHaveBeenCalledTimes(1);
  expect(userLogin.mock.calls[0][1]).toEqual({ username: 'sample', password: 'password' });

  request.reject({ message: 'Sign-in failed' });
  await flush(wrapper);
  expect(wrapper.text()).not.toContain('loading.signingIn');
  expect(wrapper.text()).toContain('Sign-in failed');
  expect(Api.mobileBindCheck).not.toHaveBeenCalled();
});

test('hands off password feedback through a failed mobile check and the original one-second return', async () => {
  const binding = deferred();
  Api.mobileBindCheck.mockReturnValue(binding.promise);
  const router = mountAuth(PasswordLogin, { userLogin: jest.fn().mockResolvedValue({}) });
  await flush(wrapper);
  wrapper.setData({ username: 'sample', password: 'password' });
  wrapper.vm.onSubmit();
  await flush(wrapper);

  expect(Api.mobileBindCheck).toHaveBeenCalledWith({ query: { userId: 7 } });
  expect(wrapper.text()).toContain('loading.returning');
  expect(wrapper.text()).not.toContain('loading.signingIn');
  binding.reject({ message: 'Mobile status unavailable' });
  await flush(wrapper);
  jest.advanceTimersByTime(999);
  expect(wrapper.text()).toContain('loading.returning');
  expect(router.replace).not.toHaveBeenCalled();
  jest.advanceTimersByTime(1);
  expect(router.replace).toHaveBeenCalledWith({ path: target });
});

test('a rejected return clears pending feedback without swallowing the original navigation error', async () => {
  Api.mobileBindCheck.mockResolvedValue({ is_bind_mobile: true });
  const router = mountAuth(PasswordLogin, { userLogin: jest.fn().mockResolvedValue({}) });
  const navigation = deferred();
  const reportUnhandled = jest.fn();
  router.replace.mockReturnValue({
    catch: onFailure => navigation.promise.catch(onFailure).catch(reportUnhandled),
  });
  await flush(wrapper);
  wrapper.setData({ username: 'sample', password: 'password' });
  wrapper.vm.onSubmit();
  await flush(wrapper);
  jest.advanceTimersByTime(1000);
  expect(wrapper.text()).toContain('loading.returning');

  const failure = new Error('target chunk failed');
  navigation.reject(failure);
  await flush(wrapper);
  expect(wrapper.text()).not.toContain('loading.returning');
  expect(wrapper.text()).toContain('loading.readFailed');
  expect(reportUnhandled).toHaveBeenCalledWith(failure);
  expect(router.replace).toHaveBeenCalledTimes(1);
});

test('a guard redirect keeps the return feedback and a later cancelled navigation clears it', async () => {
  const router = mountAuth(PasswordLogin);
  await flush(wrapper);
  wrapper.vm.loginTransitionState = 'pending';
  const internalError = type => Object.assign(new Error('navigation stopped'), { _isRouter: true, type });
  const runRejectedNavigation = async error => {
    const nav = deferred();
    const reportUnhandled = jest.fn();
    router.replace.mockReturnValueOnce({ catch: fn => nav.promise.catch(fn).catch(reportUnhandled) });
    expect(wrapper.vm.jumpAction()).toBeUndefined();
    nav.reject(error);
    await flush(wrapper);
    expect(reportUnhandled).toHaveBeenCalledWith(error);
  };

  // Vue Router 3.3.4 sends a redirected rejection for the original navigation.
  await runRejectedNavigation(internalError(1));
  expect(wrapper.text()).toContain('loading.returning');
  await runRejectedNavigation(internalError(3));
  expect(wrapper.text()).not.toContain('loading.returning');
  expect(wrapper.text()).not.toContain('loading.readFailed');
  expect(router.replace).toHaveBeenCalledTimes(2);
});

test('a superseded password failure keeps the current login request in its pending state', async () => {
  const first = deferred();
  const second = deferred();
  const userLogin = jest.fn().mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);
  mountAuth(PasswordLogin, { userLogin });
  wrapper.setData({ username: 'sample', password: 'password' });
  wrapper.vm.onSubmit();
  wrapper.vm.onSubmit();
  first.reject({ message: 'Earlier failure' });
  await flush(wrapper);

  expect(userLogin).toHaveBeenCalledTimes(2);
  expect(wrapper.text()).toContain('loading.signingIn');
  expect(wrapper.text()).not.toContain('Earlier failure');
  second.reject({ message: 'Current failure' });
  await flush(wrapper);
  expect(wrapper.text()).toContain('Current failure');
});

test('SMS feedback keeps the original Alipay restriction and redirects to required binding', async () => {
  const sms = deferred();
  const fastLogin = jest.fn(() => sms.promise);
  Api.mobileBindCheck.mockResolvedValue({ is_bind_mobile: false, mobile_bind_mode: 'constraint' });
  const router = mountAuth(SmsLogin, { fastLogin }, { alipayOrder: '202607101234567890' });
  await flush(wrapper);
  wrapper.vm.userinfo.mobile = '13800000001';
  wrapper.vm.userinfo.smsCode = '123456';
  wrapper.vm.userinfo.smsToken = 'sms-ticket';
  wrapper.vm.handleSubmit(wrapper.vm.handleSubmitSuccess);
  await flush(wrapper);

  expect(wrapper.text()).toContain('loading.signingIn');
  expect(wrapper.vm.btnDisable).toBe(false);
  expect(fastLogin).toHaveBeenCalledTimes(1);
  expect(fastLogin.mock.calls[0][1]).toEqual({
    mobile: '13800000001', smsToken: 'sms-ticket', smsCode: '123456',
    loginType: 'sms', client: 'h5', allowNotExistMobile: 0,
  });

  sms.resolve({});
  await flush(wrapper);
  expect(wrapper.text()).toContain('loading.returning');
  expect(router.replace).toHaveBeenCalledWith({
    name: 'binding', query: { alipayOrder: '202607101234567890' },
  });
});

test('registration feedback keeps mobile check ahead of the existing automatic login', async () => {
  const created = deferred();
  const steps = [];
  const addUser = jest.fn(() => { steps.push('register'); return created.promise; });
  const userLogin = jest.fn(() => { steps.push('login'); return Promise.resolve({}); });
  Api.mobileBindCheck.mockImplementation(() => {
    steps.push('mobile check');
    return Promise.resolve({ is_bind_mobile: true });
  });
  mountAuth(Register, { addUser, userLogin });
  await flush(wrapper);
  wrapper.vm.registerInfo.email = 'sample@example.test';
  wrapper.vm.registerInfo.encrypt_password = 'password';
  wrapper.vm.handleSubmit();
  await flush(wrapper);
  expect(steps).toEqual(['register']);
  expect(wrapper.text()).toContain('loading.registering');
  created.resolve({});
  await flush(wrapper);
  expect(steps).toEqual(['register', 'mobile check', 'login']);
  expect(wrapper.text()).toContain('loading.returning');
  expect(userLogin.mock.calls[0][1]).toEqual({ username: 'sample@example.test', password: 'password' });
});

test('binding keeps its original submit flag and global mask while handing off to return', async () => {
  const request = deferred();
  const status = deferred();
  const setMobile = jest.fn(() => request.promise);
  Api.mobileBindCheck.mockReturnValue(status.promise);
  const router = mountAuth(Binding, { setMobile });
  wrapper.vm.$store.state.isLoading = true;
  wrapper.vm.bindingInfo.mobile = '13800000001';
  wrapper.vm.bindingInfo.smsCode = '123456';
  wrapper.vm.bindingInfo.smsToken = 'sms-ticket';
  wrapper.vm.handleSubmit();
  await flush(wrapper);
  expect(wrapper.find('e-loading-stub').exists()).toBe(true);
  expect(wrapper.vm.submitLoading).toBe(true);
  expect(setMobile.mock.calls[0][1]).toEqual({
    query: { mobile: '13800000001' }, data: { smsCode: '123456', smsToken: 'sms-ticket' },
  });
  request.resolve({});
  await flush(wrapper);
  expect(wrapper.vm.submitLoading).toBe(false);
  expect(wrapper.text()).toContain('loading.returning');
  expect(router.replace).not.toHaveBeenCalled();
  status.resolve({ is_bind_mobile: true });
  await flush(wrapper);
  jest.advanceTimersByTime(1000);
  expect(router.replace).toHaveBeenCalledWith({ path: target });
});

test('WeChat callback uses the original deferred password fallback without a terminal error state', async () => {
  window.history.replaceState({}, '', '/h5/index.html?code=example&state=1');
  const callback = deferred();
  Api.login = jest.fn(() => callback.promise);
  try {
    const router = mountAuth(Social);
    expect(wrapper.text()).toContain('loading.signingIn');
    expect(Api.login).toHaveBeenCalledWith({ params: { code: 'example', type: 'weixinmob' } });
    callback.reject({ code: 4030115, message: 'Use password login' });
    await flush(wrapper);
    expect(wrapper.text()).toContain('loading.returning');
    jest.advanceTimersByTime(1999);
    expect(router.replace).not.toHaveBeenCalled();
    jest.advanceTimersByTime(1);
    expect(router.replace).toHaveBeenCalledWith({
      name: 'login', query: { redirect: target, forbidWxLogin: true },
    });
  } finally {
    window.history.replaceState({}, '', '/');
  }
});

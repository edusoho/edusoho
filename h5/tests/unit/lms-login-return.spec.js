/* eslint-env jest */
import redirectMixin from '@/mixins/saveRedirect';
import passwordLogin from '@/containers/login/index.vue';
import smsLogin from '@/containers/login/fastlogin.vue';
import socialLogin from '@/containers/login/social/index.vue';
import binding from '@/containers/binding/index.vue';
import * as types from '@/store/mutation-types';

jest.mock('@/api', () => ({}));
jest.mock('@/mixins/activity/request', () => jest.fn());
jest.mock('@/mixins/fastLoginWithDrag', () => ({}));
jest.mock('&/components/e-drag', () => ({}));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/toast', () => ({ loading: jest.fn(), success: jest.fn(), clear: jest.fn(), fail: jest.fn() }));
jest.mock('vant/es/dialog', () => ({}));

const originalLocation = window.location;
const replace = jest.fn();

beforeAll(() => {
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: { replace, origin: 'http://localhost', pathname: '/h5/index.html', hash: '', search: '' },
  });
});

beforeEach(() => {
  jest.useFakeTimers();
  jest.clearAllMocks();
  localStorage.clear();
  window.location.hash = '';
});

afterEach(() => jest.useRealTimers());

afterAll(() => {
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: originalLocation,
  });
});

it('returns token login to LMS with the auth source and learning page intact', () => {
  const target = '/app/pages/phone/portal/index?lesson=3&authSource=token';
  const routerReplace = jest.fn();
  redirectMixin.methods.jumpAction.call({
    $route: { query: { goto: encodeURIComponent(target) } },
    $router: { replace: routerReplace },
  });
  expect(replace).toHaveBeenCalledWith(target);
  expect(routerReplace).not.toHaveBeenCalled();
});

it('keeps ordinary H5 login returns inside the H5 router', () => {
  const routerReplace = jest.fn();
  redirectMixin.methods.jumpAction.call({
    $route: { query: { redirect: '/my' } },
    $router: { replace: routerReplace },
  });
  expect(routerReplace).toHaveBeenCalledWith({ path: '/my' });
  expect(replace).not.toHaveBeenCalled();
});

const target = '/app/pages/phone/portal/index?lesson=3&authSource=token';

function context(query = { redirect: target }) {
  const vm = {
    $route: { query },
    $router: { push: jest.fn(), replace: jest.fn() },
    checkMobileBind: jest.fn().mockResolvedValue({ is_bind_mobile: true, mobile_bind_mode: 'option' }),
    [types.SET_MOBILE_BIND]: jest.fn(),
  };
  vm.jumpAction = redirectMixin.methods.jumpAction.bind(vm);
  vm.afterLogin = redirectMixin.methods.afterLogin.bind(vm);
  return vm;
}

async function finishLogin(vm) {
  vm.afterLogin();
  await Promise.resolve();
  await Promise.resolve();
  jest.runOnlyPendingTimers();
}

it('preserves the learning return through password to SMS and back', () => {
  const vm = context();
  passwordLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'fastlogin', query: { redirect: target } });
  vm.$route.query = vm.$router.push.mock.calls[0][0].query;
  smsLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'login', query: { redirect: target } });
  vm.$route.query = vm.$router.push.mock.calls[1][0].query;
  vm.jumpAction();
  expect(replace).toHaveBeenCalledWith(target);
});

it('returns SMS login success to the original learning page', async () => {
  const vm = context();
  smsLogin.methods.handleSubmitSuccess.call(vm);
  await Promise.resolve();
  await Promise.resolve();
  jest.runOnlyPendingTimers();
  expect(replace).toHaveBeenCalledWith(target);
});

it('preserves the learning return through registration and WeChat OAuth', () => {
  const vm = context();
  vm.registerSettings = { mode: 'email' };
  passwordLogin.methods.jumpRegister.call(vm);
  expect(vm.$router.push).toHaveBeenCalledWith({ name: 'register', query: { redirect: target } });
  vm.loginConfig = { weixinmob_key: 'test-app-id' };
  passwordLogin.methods.wxLogin.call(vm);
  const route = vm.$router.replace.mock.calls[0][0];
  expect(route.query.redirect).toBe(target);
  vm.$route.query = route.query;
  window.location.hash = '#/auth/social?redirect=' + encodeURIComponent(target);
  socialLogin.methods.wxLogin.call(vm);
  const oauth = new URL(window.location.href);
  expect(oauth.searchParams.get('redirect_uri')).toBe('http://localhost/h5/index.html' + window.location.hash);
});

it('uses the LMS return adapter when revisiting an authenticated WeChat callback', async () => {
  localStorage.setItem('first_direct', '1');
  const vm = context();
  vm.$store = { state: { token: 'logged-in-token' } };
  await socialLogin.created.call(vm);
  expect(replace).toHaveBeenCalledWith(target);
  expect(vm.$router.replace).not.toHaveBeenCalled();
});

it('preserves the learning return when WeChat requests password login', () => {
  const vm = context();
  socialLogin.methods.redirectLogin.call(vm);
  jest.runOnlyPendingTimers();
  expect(vm.$router.replace).toHaveBeenCalledWith({ name: 'login', query: { redirect: target, forbidWxLogin: true } });
});

it('keeps the learning return while requesting mobile binding and when skipping it', async () => {
  const vm = context();
  vm.checkMobileBind.mockResolvedValue({ is_bind_mobile: false, mobile_bind_mode: 'option' });
  await finishLogin(vm);
  expect(vm.$router.replace).toHaveBeenCalledWith({ name: 'binding', query: { redirect: target } });
  vm.$route.query = vm.$router.replace.mock.calls[0][0].query;
  binding.methods.mobileBindSkip.call(vm);
  expect(replace).toHaveBeenCalledWith(target);
});

it('returns successful mobile binding to the same learning page', async () => {
  const vm = context();
  vm.bindingInfo = { mobile: '13800000000', smsCode: '1234', smsToken: 'test' };
  vm.setMobile = jest.fn().mockResolvedValue({});
  binding.methods.handleSubmit.call(vm);
  await Promise.resolve();
  await Promise.resolve();
  await Promise.resolve();
  jest.runOnlyPendingTimers();
  expect(replace).toHaveBeenCalledWith(target);
});

it('keeps ordinary password and SMS switches inside H5 without a return query', () => {
  const vm = context({});
  passwordLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'fastlogin', query: {} });
  smsLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'login', query: {} });
  vm.jumpAction();
  expect(vm.$router.replace).toHaveBeenCalledWith({ path: '/' });
  expect(replace).not.toHaveBeenCalled();
});


it('preserves encoded learning parameters after Vue Router has decoded the return query', () => {
  const learningPath = '/app/pages/phone/course/learn?lesson=a%26b&title=%E4%B8%AD%E6%96%87&authSource=token';
  const vm = context({ redirect: learningPath });
  vm.jumpAction();
  expect(replace).toHaveBeenCalledWith(learningPath);
  const url = new URL(replace.mock.calls[0][0], 'http://localhost');
  expect(url.searchParams.get('lesson')).toBe('a&b');
  expect(url.searchParams.get('title')).toBe('中文');
  expect(url.searchParams.get('authSource')).toBe('token');
});


it('keeps WeChat fallback and callback flags while switching login methods', () => {
  const query = { redirect: target, forbidWxLogin: true, callbackType: 'marketing', activityId: '123' };
  const vm = context(query);
  passwordLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'fastlogin', query });
  vm.$route.query = vm.$router.push.mock.calls[0][0].query;
  smsLogin.methods.changeLogin.call(vm);
  expect(vm.$router.push).toHaveBeenLastCalledWith({ name: 'login', query });
});

/* eslint-env jest */
import Api from '@/api';
import redirectMixin from '@/mixins/saveRedirect';
import alipay from '@/containers/pay/alipay.vue';
import pendingPayment from '@/containers/pay/index.vue';
import newOrder from '@/containers/order/index.vue';

jest.mock('@/api', () => ({
  getAlipayOrder: jest.fn(),
  startAlipayPayment: jest.fn(),
}));
jest.mock('@/mixins/activity/request', () => jest.fn());
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/toast', () => ({ fail: jest.fn() }));

function context(overrides = {}) {
  const vm = {
    sn: 'O123',
    inWechat: false,
    order: null,
    screen: 'loading',
    submitting: false,
    $store: { state: { token: 'local-test' }, commit: jest.fn() },
    $router: { replace: jest.fn(), push: jest.fn() },
    ...overrides,
  };
  Object.keys(alipay.methods).forEach(name => {
    vm[name] = alipay.methods[name].bind(vm);
  });
  return vm;
}

beforeEach(() => jest.clearAllMocks());

it('prepares the Alipay trade before opening the WeChat guide', async () => {
  const originalLocation = window.location;
  Object.defineProperty(window, 'location', { configurable: true, value: { href: '' } });
  try {
    Api.startAlipayPayment.mockResolvedValue({ status: 'pending', handoffUrl: '/pay/center/alipay/continue/local-token' });
    const router = { push: jest.fn() };
    await pendingPayment.methods.handlePay.call({
      validPayWay: true,
      inWechat: true,
      payWay: 'Alipay_LegacyH5',
      detail: { sn: 'O123' },
      $router: router,
    });

    expect(Api.startAlipayPayment).toHaveBeenCalledWith({ query: { sn: 'O123' }, data: { handoff: 'h5' } });
    expect(window.location.href).toBe('/pay/center/alipay/continue/local-token');
    expect(router.push).not.toHaveBeenCalled();
  } finally {
    Object.defineProperty(window, 'location', { configurable: true, value: originalLocation });
  }
});

it('asks an anonymous browser to log in before reading the order', async () => {
  const vm = context({ $store: { state: { token: null } } });
  await vm.loadOrder();
  expect(vm.screen).toBe('login');
  expect(Api.getAlipayOrder).not.toHaveBeenCalled();
  vm.login();
  expect(vm.$router.push).toHaveBeenCalledWith({ name: 'login', query: { alipayOrder: 'O123' } });
});

it('returns a newly created order to its pending payment page if the handoff request fails', async () => {
  Api.startAlipayPayment.mockRejectedValue(new Error('network timeout'));
  const $router = { replace: jest.fn() };
  await newOrder.methods.handlePay.call({
    validPayWay: true,
    inWechat: true,
    payWay: 'Alipay_LegacyH5',
    detail: { sn: 'O123' },
    targetType: 'course',
    targetId: 34,
    $router,
  });

  expect($router.replace).toHaveBeenCalledWith({ name: 'pay', query: { sn: 'O123', targetType: 'course', targetId: 34 } });
});

it('uses the fixed checkout route with the same order after login', () => {
  const $router = { replace: jest.fn() };
  redirectMixin.methods.jumpAction.call({
    $route: { query: { alipayOrder: 'O123', redirect: '/app/something-else' } },
    $router,
  });
  expect($router.replace).toHaveBeenCalledWith({ name: 'alipay_continue', query: { sn: 'O123' } });
});

it('returns from binding a mobile in WeChat to the same order', async () => {
  Api.getAlipayOrder.mockResolvedValue({ sn: 'O123', status: 'pending', loginMethod: 'bind_mobile' });
  const vm = context({ inWechat: true });
  await vm.loadOrder();
  expect(vm.screen).toBe('bind_mobile');
  vm.bindMobile();
  expect(vm.$router.push).toHaveBeenCalledWith({ name: 'binding', query: { alipayOrder: 'O123' } });
});

it('does not show order details to a signed-in non-buyer', async () => {
  Api.getAlipayOrder.mockRejectedValue({ code: 4030902 });
  const vm = context();
  await vm.loadOrder();
  expect(vm.screen).toBe('denied');
  expect(vm.order).toBeNull();
  await vm.pay();
  expect(Api.startAlipayPayment).not.toHaveBeenCalled();
});

it('rechecks one original order and prevents duplicate clicks', async () => {
  const vm = context({ screen: 'payment', order: { sn: 'O123', status: 'pending' } });
  let finishPayment;
  Api.startAlipayPayment.mockReturnValue(new Promise(resolve => { finishPayment = resolve; }));
  const pending = vm.pay();
  await vm.pay();
  expect(Api.startAlipayPayment).toHaveBeenCalledTimes(1);
  expect(Api.startAlipayPayment).toHaveBeenCalledWith({ query: { sn: 'O123' } });
  finishPayment({ status: 'paid' });
  await pending;
  expect(vm.order.status).toBe('paid');
  await vm.pay();
  expect(Api.startAlipayPayment).toHaveBeenCalledTimes(1);
});

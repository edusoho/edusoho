/* eslint-env jest */
import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Order from '@/containers/order/index.vue';
import Api from '@/api';
import Loading from '@/components/loading.vue';

jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), { fail: jest.fn(), loading: jest.fn(), clear: jest.fn() }));

jest.mock('@/api', () => ({
  confirmOrder: jest.fn(),
  getPurchaseAgreement: jest.fn(),
  getSettings: jest.fn(),
  getBindItemBank: jest.fn(),
  getInfoCollectionEvent: jest.fn(),
  getInfoCollectionForm: jest.fn(),
  createOrder: jest.fn(),
  createTrade: jest.fn(),
}));

const localVue = createLocalVue();
localVue.use(Vuex);
const flush = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
  let resolve;
  let reject;
  const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
  return { promise, resolve, reject };
}

function mountOrder(targetType = 'item_bank_exercise', params = {}) {
  return shallowMount(Order, {
    localVue,
    store: new Vuex.Store({ state: { wechatSwitch: false, couponSwitch: true, isLoading: true } }),
    mocks: {
      $t: key => key,
      $route: { query: { targetType }, params: { id: '8', ...params } },
      $router: { replace: jest.fn(), go: jest.fn() },
      $toast: jest.fn(),
      $version: 'test',
    },
    stubs: {
      'e-loading': Loading,
      'van-popup': true,
      'van-nav-bar': true,
      'van-checkbox': true,
      'van-dialog': true,
      'van-icon': true,
      'van-button': true,
      'van-field': true,
    },
  });
}

beforeEach(() => {
  jest.clearAllMocks();
  Api.getInfoCollectionEvent.mockResolvedValue({});
});

it('reveals the confirmed amount and keeps the original mask while optional sections load', async () => {
  const confirmation = deferred();
  const gifts = deferred();
  const payment = deferred();
  const agreement = deferred();
  Api.confirmOrder.mockReturnValue(confirmation.promise);
  Api.getBindItemBank.mockReturnValue(gifts.promise);
  Api.getSettings.mockReturnValue(payment.promise);
  Api.getPurchaseAgreement.mockReturnValue(agreement.promise);
  const wrapper = mountOrder();

  expect(wrapper.findAll('.loading-mask').length).toBe(1);
  expect(wrapper.find('.price').isVisible()).toBe(false);
  expect(wrapper.text()).not.toContain('checkoutLoading.noGiftBanks');

  // A separate response can already have cleared the legacy global mask.
  wrapper.vm.$store.state.isLoading = false;
  await wrapper.vm.$nextTick();
  expect(wrapper.find('.coupon-column').isVisible()).toBe(true);
  await wrapper.find('.coupon-column').trigger('click');
  expect(wrapper.vm.showList).toBe(true);
  wrapper.vm.$store.state.isLoading = true;

  confirmation.resolve({ availableCoupons: [], totalPrice: 12, priceType: 'RMB' });
  await flush();
  expect(wrapper.find('.price').isVisible()).toBe(true);
  expect(wrapper.find('.price').text()).toBe('¥ 12.00');
  expect(wrapper.find('.loading-mask').exists()).toBe(true);

  payment.resolve({ alipayEnabled: true, wxpayEnabled: true });
  await flush();
  wrapper.vm.payWay = 'WechatPay_H5';
  gifts.resolve([]);
  agreement.resolve({ enabled: 0 });
  await flush();
  expect(wrapper.vm.payWay).toBe('WechatPay_H5');
  expect(wrapper.find('.order__agreement').exists()).toBe(false);
  expect(wrapper.vm.orderReadStates.boundBank).toBe('empty');
  expect(Api.createOrder).not.toHaveBeenCalled();
  wrapper.vm.$store.state.isLoading = false;
  await wrapper.vm.$nextTick();
  expect(wrapper.find('.loading-mask').exists()).toBe(false);
  wrapper.destroy();
});

it('displays a payment settings failure without hiding the confirmed summary or consuming a new read', async () => {
  Api.confirmOrder.mockResolvedValue({ availableCoupons: [], totalPrice: 24, priceType: 'RMB' });
  Api.getBindItemBank.mockResolvedValue([]);
  Api.getSettings.mockRejectedValue(new Error('Settings unavailable'));
  Api.getPurchaseAgreement.mockResolvedValue({ enabled: 0 });
  const wrapper = mountOrder();
  await flush();

  expect(wrapper.find('.price').text()).toBe('¥ 24.00');
  const failure = wrapper.findAll('e-loading-state-stub').wrappers.find(
    state => state.attributes('label') === 'checkoutLoading.readingPayment',
  );
  expect(failure.attributes('status')).toBe('error');
  expect(Api.getSettings).toHaveBeenCalledTimes(1);
  expect(wrapper.vm.validPayWay).toBe(false);
  wrapper.destroy();
});

it.each([
  ['升级', undefined, undefined],
  ['续费', 'month', '3'],
])('preserves VIP %s order parameters and the existing submission guard', async (type, unit, num) => {
  Api.confirmOrder.mockResolvedValue({ availableCoupons: [], totalPrice: 12, priceType: 'RMB' });
  Api.getBindItemBank.mockResolvedValue([]);
  Api.getSettings.mockResolvedValue({ alipayEnabled: true });
  Api.getPurchaseAgreement.mockResolvedValue({ enabled: 0 });
  const order = deferred();
  Api.createOrder.mockReturnValue(order.promise);
  const wrapper = mountOrder('vip', { type, unit: 'month', num: '3' });
  await flush();

  expect(Api.confirmOrder).toHaveBeenCalledWith({ data: {
    targetType: 'vip', targetId: '8', num, unit, platform: 'h5', platform_version: 'test',
  } });
  wrapper.vm.handlePay = jest.fn();
  wrapper.vm.createOrder('pay');
  wrapper.vm.createOrder('pay');
  expect(Api.createOrder).toHaveBeenCalledTimes(1);
  expect(Api.createOrder).toHaveBeenCalledWith({ data: {
    targetType: 'vip', targetId: '8', isOrderCreate: 1, couponCode: '',
    num, unit, platform: 'h5', platform_version: 'test',
  } });
  order.resolve({ sn: 'O1' });
  await flush();
  expect(wrapper.vm.handlePay).toHaveBeenCalledTimes(1);
  expect(wrapper.vm.creatingOrder).toBe(false);
  wrapper.destroy();
});

it('preserves collection, agreement and coupon in the existing paid course path', async () => {
  Api.confirmOrder.mockResolvedValue({ availableCoupons: [{ type: 'minus', rate: 5, code: 'SAVE5' }], totalPrice: 12, priceType: 'RMB' });
  Api.getBindItemBank.mockResolvedValue([]);
  Api.getSettings.mockResolvedValue({ alipayEnabled: true });
  Api.getPurchaseAgreement.mockResolvedValue({ enabled: 1, title: 'Agreement', open: 0 });
  Api.getInfoCollectionEvent.mockResolvedValue({ id: 3 });
  Api.getInfoCollectionForm.mockResolvedValue({ formTitle: 'Course info' });
  Api.createOrder.mockResolvedValue({ sn: 'O1' });
  const wrapper = mountOrder('course');
  await flush();

  wrapper.vm.shouldCollectUserInfo();
  wrapper.vm.isAgree = true;
  wrapper.vm.shouldCollectUserInfo();
  expect(Api.createOrder).not.toHaveBeenCalled();
  expect(Api.getInfoCollectionEvent).toHaveBeenCalledWith({
    query: { action: 'buy_before' }, params: { targetType: 'course', targetId: '8' },
  });
  expect(Api.getInfoCollectionForm).toHaveBeenCalledWith({ query: { eventId: 3 } });

  wrapper.vm.handlePay = jest.fn();
  wrapper.vm.submitForm();
  wrapper.vm.shouldCollectUserInfo();
  await flush();
  expect(Api.createOrder).toHaveBeenCalledWith({ data: {
    targetType: 'course', targetId: '8', isOrderCreate: 1, couponCode: 'SAVE5',
    unit: undefined, num: undefined, platform: 'h5', platform_version: 'test',
  } });
  expect(wrapper.vm.handlePay).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

it.each(['classroom', 'item_bank_exercise'])('keeps the zero-price %s target without starting a trade', async targetType => {
  Api.confirmOrder.mockResolvedValue({ availableCoupons: [], totalPrice: '0.00' });
  Api.getBindItemBank.mockResolvedValue([]);
  Api.getSettings.mockResolvedValue({});
  Api.getPurchaseAgreement.mockResolvedValue({ enabled: 0 });
  Api.createOrder.mockResolvedValue({ sn: 'O1' });
  const wrapper = mountOrder(targetType);
  await flush();

  wrapper.vm.shouldCollectUserInfo();
  await flush();
  expect(Api.createOrder).toHaveBeenCalledTimes(1);
  expect(Api.createTrade).not.toHaveBeenCalled();
  expect(wrapper.vm.$router.replace).toHaveBeenCalledWith({ path: '/' + targetType + '/8' }, expect.any(Function));
  wrapper.destroy();
});

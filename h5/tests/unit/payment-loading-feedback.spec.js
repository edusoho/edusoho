/* eslint-env jest */
import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Pay from '@/containers/pay/index.vue';
import PayCenter from '@/containers/pay/center.vue';
import Api from '@/api';

jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), { fail: jest.fn(), loading: jest.fn(), clear: jest.fn() }));

jest.mock('@/api', () => ({
  createTrade: jest.fn(),
  getSettings: jest.fn(),
  getOrderDetail: jest.fn(),
  getInfoCollectionEvent: jest.fn(),
  getTrade: jest.fn(),
}));

const localVue = createLocalVue();
localVue.use(Vuex);
const flush = () => new Promise(resolve => setImmediate(resolve));

function mount(page, query) {
  return shallowMount(page, {
    localVue,
    store: new Vuex.Store({ state: { wechatSwitch: false } }),
    mocks: { $t: key => key, $route: { query }, $router: { replace: jest.fn() } },
    filters: { toMoney: value => value },
    stubs: ['e-loading'],
  });
}

beforeEach(() => jest.clearAllMocks());

it('shows neutral loading while retaining settings before order detail and the VIP destination', async () => {
  let finishSettings;
  Api.getSettings.mockReturnValue(new Promise(resolve => { finishSettings = resolve; }));
  Api.getOrderDetail.mockResolvedValue({ status: 'success' });
  const wrapper = mount(Pay, { sn: 'O1', targetId: '8', targetType: 'vip' });

  expect(wrapper.find('e-loading-state-stub').attributes('label')).toBe('checkoutLoading.readingOrder');
  expect(Api.getOrderDetail).not.toHaveBeenCalled();
  finishSettings({ alipayEnabled: true });
  await flush();
  expect(Api.getOrderDetail).toHaveBeenCalledWith({ query: { sn: 'O1' } });
  expect(wrapper.vm.$router.replace).toHaveBeenCalledWith({ path: '/vip', query: { backUrl: '/my/orders' } });
  wrapper.destroy();
});

it('clears only stale checkout feedback when an external payment returns from the page cache', async () => {
  Api.getSettings.mockResolvedValue({ alipayEnabled: true });
  Api.getOrderDetail.mockResolvedValue({ sn: 'O1', status: 'pending' });
  const wrapper = mount(Pay, { sn: 'O1', targetId: '8', targetType: 'course' });
  await flush();
  const showPage = persisted => {
    const event = new window.Event('pageshow');
    Object.defineProperty(event, 'persisted', { value: persisted });
    window.dispatchEvent(event);
  };

  wrapper.vm.preparingAlipay = true;
  wrapper.vm.paymentFeedbackStage = 'returning';
  await wrapper.vm.$nextTick();
  expect(wrapper.find('.payPage__payBtn').text()).toBe('checkoutLoading.returning');
  showPage(false);
  expect(wrapper.vm.paymentFeedbackStage).toBe('returning');

  showPage(true);
  await wrapper.vm.$nextTick();
  expect(wrapper.find('.payPage__payBtn').text()).toBe('立即支付');
  expect(wrapper.vm.preparingAlipay).toBe(true);
  expect(Api.getOrderDetail).toHaveBeenCalledTimes(1);
  expect(Api.createTrade).not.toHaveBeenCalled();
  expect(Api.getTrade).not.toHaveBeenCalled();

  const vm = wrapper.vm;
  wrapper.destroy();
  vm.paymentFeedbackStage = 'returning';
  showPage(true);
  expect(vm.paymentFeedbackStage).toBe('returning');
});

it.each([
  ['course', '50', '/course/50'],
  ['classroom', '30', '/classroom/30'],
  ['item_bank_exercise', '9', '/item_bank_exercise/9'],
])('uses the original %s target when no post-purchase form is configured', async (targetType, targetId, path) => {
  Api.getInfoCollectionEvent.mockResolvedValue({});
  const wrapper = mount(PayCenter, { targetType, targetId, payWay: 'WechatPay_H5' });
  expect(wrapper.find('e-loading-state-stub').attributes('label')).toBe('checkoutLoading.returning');
  expect(wrapper.text()).not.toContain('支付成功');
  await flush();
  expect(Api.getInfoCollectionEvent).toHaveBeenCalledWith({ query: { action: 'buy_after' }, params: { targetType, targetId } });
  expect(wrapper.vm.$router.replace).toHaveBeenCalledWith({ path });
  wrapper.destroy();
});

it('retains the existing 2000ms polling and route-leave cleanup', async () => {
  jest.useFakeTimers();
  try {
    const instance = { timeoutId: -1, getTradeInfo: jest.fn() };
    Api.getTrade.mockResolvedValue({ isPaid: false });
    await Pay.methods.getTradeInfo.call(instance, 'T1');
    expect(Api.getTrade).toHaveBeenCalledWith({ query: { tradesSn: 'T1' } });
    jest.advanceTimersByTime(1999);
    expect(instance.getTradeInfo).not.toHaveBeenCalled();
    jest.advanceTimersByTime(1);
    expect(instance.getTradeInfo).toHaveBeenCalledWith('T1');
    await Pay.methods.getTradeInfo.call(instance, 'T2');
    const next = jest.fn();
    Pay.beforeRouteLeave.call(instance, {}, {}, next);
    expect(next).toHaveBeenCalledTimes(1);
    jest.advanceTimersByTime(2000);
    expect(instance.getTradeInfo).toHaveBeenCalledTimes(1);
  } finally {
    jest.useRealTimers();
  }
});

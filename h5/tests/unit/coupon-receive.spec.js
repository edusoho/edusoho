/* eslint-env jest */

import { createLocalVue, mount } from '@vue/test-utils';
import Vuex from 'vuex';
import Coupon from '@/containers/coupon/index.vue';
import Api from '@/api';
import { Toast } from 'vant';

jest.mock('@/api', () => ({
  sitePlugins: jest.fn(),
  settingsCloud: jest.fn(),
}));

jest.mock('vant', () => {
  const toast = jest.fn();
  toast.fail = jest.fn();

  return { Toast: toast };
});

jest.mock('vant/es/toast', () => {
  const toast = jest.fn();
  toast.fail = jest.fn();

  return toast;
});
jest.mock('vant/es/toast/style', () => ({}));

jest.mock('@/containers/coupon/fastReceive.vue', () => ({
  __esModule: true,
  default: {
    name: 'FastReceive',
    render(h) {
      return h('div', { class: 'fast-receive' });
    },
  },
}));

jest.mock('@/containers/coupon/passReceive.vue', () => ({
  __esModule: true,
  default: {
    name: 'PassReceive',
    render(h) {
      return h('div', { class: 'pass-receive' });
    },
  },
}));

const localVue = createLocalVue();
localVue.use(Vuex);
const flush = () => new Promise(resolve => setImmediate(resolve));

function mountCoupon() {
  return mount(Coupon, {
    localVue,
    store: new Vuex.Store({
      state: {
        isLoading: false,
      },
    }),
    stubs: ['e-loading'],
  });
}

describe('coupon receive page', () => {
  beforeEach(() => jest.clearAllMocks());

  test('falls back to the built-in receive flow when no coupon plugin is returned', async () => {
    Api.sitePlugins.mockResolvedValue({});
    Api.settingsCloud.mockResolvedValue({ sms_enabled: true });
    const wrapper = mountCoupon();

    await flush();

    expect(Api.sitePlugins).toHaveBeenCalledWith({ query: { pluginName: 'coupon' } });
    expect(Api.settingsCloud).toHaveBeenCalledTimes(1);
    expect(wrapper.vm.sitePlugins).toBe(2);
    expect(wrapper.vm.cloudSetting).toBe(1);
    expect(wrapper.find('.pass-receive').exists()).toBe(true);
    expect(wrapper.find('.fast-receive').exists()).toBe(false);
    wrapper.destroy();
  });

  test('keeps the fast receive flow for supported plugins with cloud sms enabled', async () => {
    Api.sitePlugins.mockResolvedValue({ version: '2.2.10' });
    Api.settingsCloud.mockResolvedValue({ sms_enabled: true });
    const wrapper = mountCoupon();

    await flush();

    expect(wrapper.vm.sitePlugins).toBe(1);
    expect(wrapper.vm.cloudSetting).toBe(1);
    expect(wrapper.find('.fast-receive').exists()).toBe(true);
    expect(wrapper.find('.pass-receive').exists()).toBe(false);
    wrapper.destroy();
  });

  test('uses the built-in receive flow when cloud sms is disabled', async () => {
    Api.sitePlugins.mockResolvedValue({ version: '2.3.0' });
    Api.settingsCloud.mockResolvedValue({ sms_enabled: false });
    const wrapper = mountCoupon();

    await flush();

    expect(wrapper.vm.sitePlugins).toBe(1);
    expect(wrapper.vm.cloudSetting).toBe(2);
    expect(wrapper.find('.pass-receive').exists()).toBe(true);
    expect(wrapper.find('.fast-receive').exists()).toBe(false);
    wrapper.destroy();
  });

  test('uses the built-in receive flow for plugins older than 2.2.10', async () => {
    Api.sitePlugins.mockResolvedValue({ version: '2.2.9' });
    Api.settingsCloud.mockResolvedValue({ sms_enabled: true });
    const wrapper = mountCoupon();

    await flush();

    expect(wrapper.vm.sitePlugins).toBe(2);
    expect(wrapper.find('.pass-receive').exists()).toBe(true);
    expect(wrapper.find('.fast-receive').exists()).toBe(false);
    wrapper.destroy();
  });

  test('keeps the toast when the plugin request fails', async () => {
    Api.sitePlugins.mockRejectedValue(new Error('network error'));
    const wrapper = mountCoupon();

    await flush();

    expect(Toast.fail).toHaveBeenCalledWith('network error');
    expect(wrapper.vm.sitePlugins).toBe(0);
    expect(Api.settingsCloud).not.toHaveBeenCalled();
    expect(wrapper.find('.pass-receive').exists()).toBe(false);
    expect(wrapper.find('.fast-receive').exists()).toBe(false);
    wrapper.destroy();
  });
});

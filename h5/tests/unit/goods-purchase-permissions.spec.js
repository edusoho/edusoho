/* eslint-env jest */
import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Buy from '@/containers/goods/components/buy.vue';

jest.mock('@/api', () => ({}));
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), {
  fail: jest.fn(), loading: jest.fn(), clear: jest.fn(),
}));
jest.mock('vant/es/toast/style', () => ({}));

const localVue = createLocalVue();
localVue.use(Vuex);
const redirect = '/goods/4/show?targetId=20&type=course_list';

function mountBuy({ token = 'token', type = 'course', code = 'success', price = 100,
  member = false, buyable = 1, status = 'published', vip = false, vipExpired = false,
  actionState = { status: 'ready' }, hideJoinButton = false } = {}) {
  const router = { push: jest.fn() };
  const store = new Vuex.Store({ state: { token, vipSwitch: true } });
  const currentSku = {
    id: 12, targetId: 20, access: { code }, isMember: member, buyable,
    displayPrice: price, usageMode: 'forever',
    vipLevelInfo: { id: 2, seq: 1, name: '会员' },
    ...(vip ? { vipUser: { level: { seq: 2 }, deadline: Math.floor(Date.now() / 1000) + (vipExpired ? -3600 : 3600) } } : {}),
  };
  const wrapper = shallowMount(Buy, {
    localVue, store,
    propsData: {
      goods: { id: 4, type, product: { target: { status } } },
      currentSku, actionState, hideJoinButton,
    },
    mocks: { $router: router, $route: { params: { id: '4' }, fullPath: redirect }, $t: key => key },
    stubs: { 'closed-fixed': true, 'van-action-sheet': true, 'info-collection': true },
  });
  // Stop at the existing information-collection boundary; no membership or order is created.
  const collect = jest.spyOn(wrapper.vm, 'collectUseInfoEvent').mockImplementation(() => {});
  return { wrapper, router, collect };
}

test('身份详情未完成及失败时没有购买入口，成功后沿用原登录回跳', async () => {
  const { wrapper, router, collect } = mountBuy({ token: '', code: 'user.not_login', actionState: { status: 'pending' } });
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.setProps({ actionState: { status: 'error', errorText: '暂时无法加载', retryable: true } });
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.setProps({ actionState: { status: 'ready' } });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(router.push).toHaveBeenCalledWith({ name: 'login', query: { redirect } });
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

test.each(['course', 'classroom'])('%s 收费下单仍使用选中的计划及原订单参数', async type => {
  const { wrapper, router, collect } = mountBuy({ type });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(router.push).toHaveBeenCalledWith({ name: 'order', params: { id: 20 },
    query: { expiryScope: 'goods.longTermEffective', targetType: type } });
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

test.each(['course', 'classroom'])('%s 免费加入仍先走原信息采集流程', async type => {
  const { wrapper, router, collect } = mountBuy({ type, price: 0 });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(collect).toHaveBeenCalledTimes(1);
  expect(router.push).not.toHaveBeenCalled();
  wrapper.destroy();
});

test.each(['course', 'classroom'])('%s 已加入用户仍进入所选计划学习', async type => {
  const { wrapper, router, collect } = mountBuy({ type, code: 'member.member_exist', member: true });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(router.push).toHaveBeenCalledWith({ path: `/${type}/20` });
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

test.each([false, true])('切换教学计划后购买或学习使用新目标（已加入：%s）', async member => {
  const { wrapper, router } = mountBuy();
  await wrapper.setProps({
    currentSku: { ...wrapper.props('currentSku'), targetId: 21, isMember: member,
      access: { code: member ? 'member.member_exist' : 'success' } },
    actionState: { status: 'pending' },
  });
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.setProps({ actionState: { status: 'ready' } });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(router.push).toHaveBeenCalledWith(member ? { path: '/course/21' } : {
    name: 'order', params: { id: 21 },
    query: { expiryScope: 'goods.longTermEffective', targetType: 'course' },
  });
  wrapper.destroy();
});

test.each([
  'user.locked', 'course.closed', 'course.unpublished', 'course.not_buyable',
  'course.buy_expired', 'course.expired', 'classroom.closed', 'classroom.not_buyable',
])('%s 仍不可发起购买或加入', async code => {
  const { wrapper, router, collect } = mountBuy({ code });
  const button = wrapper.find('.info-buy__btn');
  expect(button.classes()).toContain('disabled');
  await button.trigger('click');
  expect(router.push).not.toHaveBeenCalled();
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

test('来源商品控制隐藏购买入口，即使底层规格可购买也不显示', () => {
  const { wrapper, router, collect } = mountBuy({ hideJoinButton: true });
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  expect(router.push).not.toHaveBeenCalled();
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

test('有效 VIP 沿用免费加入，过期 VIP 沿用收费订单', async () => {
  const member = mountBuy({ vip: true });
  await member.wrapper.find('.info-buy__btn').trigger('click');
  expect(member.collect).toHaveBeenCalledTimes(1);
  expect(member.router.push).not.toHaveBeenCalled();
  member.wrapper.destroy();
  const expired = mountBuy({ vip: true, vipExpired: true });
  await expired.wrapper.find('.info-buy__btn').trigger('click');
  expect(expired.collect).not.toHaveBeenCalled();
  expect(expired.router.push.mock.calls[0][0].name).toBe('order');
  expired.wrapper.destroy();
});

test('仅 VIP 可加入的普通用户仍进入原会员页', async () => {
  const { wrapper, router, collect } = mountBuy({ code: 'course.only_vip_join_way' });
  await wrapper.find('.info-buy__btn').trigger('click');
  expect(router.push).toHaveBeenCalledWith({ path: '/vip', query: { id: 2 } });
  expect(collect).not.toHaveBeenCalled();
  wrapper.destroy();
});

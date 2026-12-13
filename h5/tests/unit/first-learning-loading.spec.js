import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Course from '@/containers/course/index.vue';
import Classroom from '@/containers/classroom/index.vue';
import Api from '@/api';

jest.mock('@/api', () => ({ getClassroomDetail: jest.fn() }));
jest.mock('vant/es/dialog', () => ({ confirm: jest.fn() }));
jest.mock('vant/es/toast', () => ({ fail: jest.fn() }));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('@/containers/course/join-after.vue', () => ({ name: 'JoinAfter', render: h => h('div') }));
jest.mock('@/containers/classroom/join-after.vue', () => ({ name: 'JoinAfter', render: h => h('div') }));
jest.mock('@/containers/classroom/join-before.vue', () => ({ name: 'JoinBefore', render: h => h('div') }));

const localVue = createLocalVue();
localVue.use(Vuex);
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(component, getCourseLessons = jest.fn()) {
  const router = { push: jest.fn(), replace: jest.fn() };
  const store = new Vuex.Store({
    state: { isLoading: false },
    modules: {
      course: { namespaced: true, state: { details: {} }, actions: { getCourseLessons } },
    },
  });
  const wrapper = shallowMount(component, {
    localVue,
    store,
    stubs: { ELoading: { render(h) { return h('div', this.$slots.default); } } },
    mocks: {
      $route: { params: { id: '8' }, query: { fromGoodsId: '42' }, meta: {} },
      $router: router,
      $t: key => key,
    },
  });
  return { wrapper, router };
}

test('course keeps the original learning subtree blocked until the access chain completes', async () => {
  let finish;
  const getCourseLessons = jest.fn(() => new Promise(resolve => { finish = resolve; }));
  const { wrapper, router } = mount(Course, getCourseLessons);
  expect(wrapper.find('e-loading-state-stub').props('status')).toBe('pending');
  expect(wrapper.find('join-after-stub').exists()).toBe(false);
  expect(getCourseLessons.mock.calls[0][1]).toEqual({ courseId: '8', fromGoodsId: 42 });
  finish({ member: { isContractSigned: 1 }, contract: { sign: 'no' } });
  await tick();
  expect(wrapper.find('join-after-stub').exists()).toBe(true);
  expect(wrapper.find('e-loading-state-stub').exists()).toBe(false);
  expect(router.push).not.toHaveBeenCalled();
  wrapper.destroy();
});

test('course entry errors end the visual wait without mounting the learning subtree', async () => {
  const { wrapper, router } = mount(Course, () => Promise.reject(new Error('missing course')));
  await tick();
  expect(wrapper.find('e-loading-state-stub').props('status')).toBe('error');
  expect(wrapper.find('join-after-stub').exists()).toBe(false);
  expect(router.push).not.toHaveBeenCalled();
  wrapper.destroy();
});

test('classroom still redirects a nonmember without mounting the member view', async () => {
  let finish;
  Api.getClassroomDetail.mockImplementationOnce(() => new Promise(resolve => { finish = resolve; }));
  const { wrapper, router } = mount(Classroom);
  expect(wrapper.find('e-loading-state-stub').props('status')).toBe('pending');
  finish({ member: false, goodsId: 77 });
  await tick();
  expect(router.push).toHaveBeenCalledWith({ path: '/goods/77/show' });
  expect(wrapper.find('join-after-stub').exists()).toBe(false);
  wrapper.destroy();
});

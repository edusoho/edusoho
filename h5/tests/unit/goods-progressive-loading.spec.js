/* eslint-env jest */
import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import App from '@/App.vue';
import Goods from '@/containers/goods/goods.vue';
import Detail from '@/containers/goods/components/detail.vue';
import Buy from '@/containers/goods/components/buy.vue';
import Directory from '@/containers/goods/components/afterjoin-directory.vue';
import Lesson from '@/containers/goods/components/lesson-directory.vue';
import Reviews from '@/containers/review';
import Specs from '@/containers/goods/components/specs.vue';
import Feedback from '&/components/e-loading-state/e-loading-state.vue';
import ERowClass from '&/components/e-row-class/e-row-class.vue';
import courseListData from '@/utils/filter-course';
import course from '@/store/modules/course';
import * as types from '@/store/mutation-types';
import Api from '@/api';

jest.mock('weixin-js-sdk', () => ({
  config: jest.fn(), ready: jest.fn(), updateAppMessageShareData: jest.fn(), updateTimelineShareData: jest.fn(),
}));
jest.mock('@/api', () => ({}));
jest.mock('@/utils/weiixn-share-sdk', () => jest.fn());
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), { fail: jest.fn() }));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/dialog', () => ({ confirm: jest.fn() }));

const localVue = createLocalVue();
localVue.use(Vuex);
const flush = () => new Promise(resolve => setImmediate(resolve));
function deferred() {
  const pending = {};
  pending.promise = new Promise((resolve, reject) => {
    pending.resolve = resolve;
    pending.reject = reject;
  });
  return pending;
}
function product(id = 4) {
  const specs = [20, 21].map(targetId => ({
    id: targetId, targetId, title: '计划' + targetId, teachers: [], services: [], taskDisplay: 1,
    usageMode: 'forever', displayPrice: 100, displayPriceObj: { currency: 'RMB', amount: 100 },
    access: { code: 'success' },
  }));
  return { id, specs, title: '课程' + id, type: 'course', images: { large: '/banner.jpg' },
    summary: '已可阅读的简介', product: { targetType: 'course', target: { defaultCourseId: 20 } } };
}
function mountGoods({ query = {}, token = '', realDirectory = false, goodsId = '4' } = {}) {
  const requests = {};
  ['meCourseMember', 'meClassroomMember', 'getGoodsCourse', 'getCourseDetail', 'getCourseLessons',
    'getOptimizationCourseLessons', 'getNextStudy', 'getGoodsCourseComponents', 'getBindItemBank',
    'searchReviews', 'coursesActivities'].forEach(method => {
    requests[method] = [];
    Api[method] = jest.fn(() => {
      const pending = deferred();
      requests[method].push(pending);
      return pending.promise;
    });
  });
  const router = { replace: jest.fn(), push: jest.fn(), go: jest.fn() };
  const route = { name: 'goods_show', params: { id: String(goodsId) }, query, fullPath: `/goods/${goodsId}/show` };
  const store = new Vuex.Store({
    state: { token, goods: { show_course_review: 1 }, goodsSettings: {} },
    mutations: { UPDATE_LOADING_STATUS: jest.fn() },
    modules: { course: { ...course, state: { ...course.state, details: { id: 99 },
      OptimizationCourseLessons: [{ id: 'old' }], nextStudy: { nextTask: { id: 77 } } } } },
  });
  const wrapper = shallowMount(Goods, { localVue, store, mocks: {
    $route: route, $router: router, $t: key => key,
  }, stubs: { Detail, Buy, Reviews, Specs, ELoadingState: Feedback, 'e-loading': true,
    ...(realDirectory ? { AfterjoinDirectory: Directory, LessonDirectory: Lesson } : {}),
    'closed-fixed': true, 'van-action-sheet': true, 'info-collection': true, 'van-popup': true } });
  return { wrapper, router, store, requests, route };
}

test('正文和子请求先就绪，详情独立开放操作，同一代目录与后续区域遵循原依赖', async () => {
  const { wrapper, requests } = mountGoods();
  expect(wrapper.find('e-loading-stub').exists()).toBe(false);
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  expect(wrapper.text()).toContain('课程4');
  expect(wrapper.text()).toContain('已可阅读的简介');
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  expect(wrapper.find('.info-buy__collection').exists()).toBe(true);
  expect(Api.coursesActivities).toHaveBeenCalledTimes(1);
  expect(Api.searchReviews).toHaveBeenCalledTimes(1);
  expect(wrapper.find('#evaluate [aria-busy]').exists()).toBe(true);
  expect(wrapper.text()).not.toContain('暂无题库');
  requests.getCourseDetail[0].resolve({ id: 20 });
  await flush();
  expect(wrapper.find('.info-buy__btn').exists()).toBe(true);
  expect(wrapper.find('afterjoin-directory-stub').exists()).toBe(false);
  document.documentElement.scrollTop = 410;
  requests.getOptimizationCourseLessons[0].resolve([{ id: 1 }]);
  await flush();
  expect(wrapper.find('afterjoin-directory-stub').exists()).toBe(true);
  expect(Api.getGoodsCourseComponents).not.toHaveBeenCalled();
  requests.getCourseLessons[0].resolve([]);
  await flush();
  expect(document.documentElement.scrollTop).toBe(410);
  expect(Api.getGoodsCourseComponents).toHaveBeenCalledTimes(1);
  expect(Api.getBindItemBank).not.toHaveBeenCalled();
  requests.getGoodsCourseComponents[0].resolve({ recommendGoods: [] });
  await flush();
  requests.getBindItemBank[0].resolve([]);
  await flush();
  expect(wrapper.text()).toContain('暂无题库');
  wrapper.destroy();
});

test('列表传来的课程不在商品规格中时仍展示商品并读取原课程，不代选默认计划', async () => {
  const listRouter = { push: jest.fn() };
  const listCourse = courseListData({
    id: 8, title: '列表教学计划', courseSetTitle: '课程1', hasCertificate: false,
    price: 100, originPrice: 100, price2: { amount: 100, currency: 'RMB' },
    courseSet: { goodsId: 1, cover: { middle: '/cover.jpg' } },
  }, { type: 'price', typeList: 'course_list' }, 'new', 'h5');
  const card = shallowMount(ERowClass, {
    localVue, store: new Vuex.Store({ state: {} }),
    propsData: { course: listCourse, typeList: 'course_list' },
    directives: { lazy: () => {} },
    mocks: { $route: { name: 'find' }, $router: listRouter, $t: key => key },
  });
  await card.trigger('click');
  const listRoute = listRouter.push.mock.calls[0][0];
  expect(listRoute).toEqual({
    path: '/goods/1/show', query: { type: 'course_list', targetId: 8, hasCertificate: false },
  });
  card.destroy();
  const { wrapper, requests } = mountGoods({
    query: listRoute.query, goodsId: listRoute.path.split('/')[2],
  });
  requests.meCourseMember[0].resolve({});
  await flush();
  const goods = product(1);
  goods.discount = { id: 1 };
  requests.getGoodsCourse[0].resolve(goods);
  await flush();
  expect(wrapper.find('.detail-info__title').text()).toContain('课程1');
  expect(wrapper.text()).toContain('已可阅读的简介');
  expect(wrapper.text()).not.toContain('未找到教学计划');
  expect(wrapper.find('.price').exists()).toBe(false);
  expect(wrapper.find('discount-stub').exists()).toBe(false);
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  expect(Api.coursesActivities).not.toHaveBeenCalled();
  expect(wrapper.vm.goods.specs.every(spec => !spec.active)).toBe(true);
  expect(Api.getCourseDetail).toHaveBeenCalledWith({ query: { courseId: 8 }, params: {} });
  expect(Api.getCourseLessons).toHaveBeenCalledWith({ query: { courseId: 8 } });
  expect(Api.getOptimizationCourseLessons).toHaveBeenCalledWith({ query: { courseId: 8 } });
  requests.getCourseDetail[0].resolve({ id: 8 });
  requests.getCourseLessons[0].resolve([]);
  requests.getOptimizationCourseLessons[0].resolve([]);
  await flush();
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  expect(wrapper.find('.info-buy__collection').exists()).toBe(true);
  expect(wrapper.find(Specs).exists()).toBe(true);
  requests.getGoodsCourseComponents[0].resolve({});
  await flush();
  expect(Api.getBindItemBank).not.toHaveBeenCalled();
  wrapper.find(Specs).vm.onConfirm();
  await flush();
  expect(Api.getCourseDetail).toHaveBeenCalledTimes(1);
  // Only the user's explicit choice may select a different purchasable plan.
  wrapper.find(Specs).vm.handleClick(wrapper.vm.goods.specs[1]);
  wrapper.find(Specs).vm.onConfirm();
  await flush();
  expect(wrapper.vm.currentSku.targetId).toBe(21);
  expect(Api.coursesActivities).toHaveBeenCalledWith({ query: { id: 21 } });
  expect(Api.getCourseDetail).toHaveBeenLastCalledWith({ query: { courseId: 21 }, params: {} });
  wrapper.destroy();
});

test('列表课程的已加入学员仍进入原课程，不依赖商品是否包含该规格', async () => {
  const { wrapper, requests, router } = mountGoods({ query: { type: 'course_list', targetId: '8', hasCertificate: false } });
  requests.meCourseMember[0].resolve({ id: 12 });
  await flush();
  expect(router.replace).toHaveBeenCalledWith({ path: '/course/8', query: { hasCertificate: false } });
  expect(Api.getGoodsCourse).not.toHaveBeenCalled();
  wrapper.destroy();
});

test('来源课程在正确权限到达前后均不可购买，失败目录只重试树', async () => {
  const { wrapper, requests } = mountGoods({ query: { fromGoodsId: 2 } });
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  requests.getCourseLessons[0].resolve([]);
  requests.getCourseDetail[0].resolve({ id: 20, sourceGoods: { id: 2, valid: true } });
  requests.getOptimizationCourseLessons[0].reject(new Error('Network Error'));
  await flush();
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.find('#catalog button').trigger('click');
  expect(Api.getOptimizationCourseLessons).toHaveBeenCalledTimes(2);
  expect(Api.getCourseDetail).toHaveBeenCalledTimes(1);
  expect(Api.getCourseLessons).toHaveBeenCalledTimes(1);
  expect(Api.getGoodsCourse).toHaveBeenCalledTimes(1);
  requests.getOptimizationCourseLessons[1].resolve([]);
  await flush();
  expect(wrapper.find('#catalog button').exists()).toBe(false);
  wrapper.destroy();
});

test('成员跳学习页，过期凭据不启动商品请求', async () => {
  const query = { type: 'course_list', targetId: '20', hasCertificate: 1 };
  const member = mountGoods({ query });
  member.requests.meCourseMember[0].resolve({ id: 8 });
  await flush();
  expect(member.router.replace).toHaveBeenCalledWith({ path: '/course/20', query: { hasCertificate: 1 } });
  expect(Api.getGoodsCourse).not.toHaveBeenCalled();
  member.wrapper.destroy();
  const expired = mountGoods({ query });
  expired.requests.meCourseMember[0].reject({ code: 5, message: 'token expired' });
  await flush();
  expect(Api.getGoodsCourse).not.toHaveBeenCalled();
  expired.wrapper.destroy();
});

test('切换计划及卸载使迟到的 nextStudy 和三项课程结果失效', async () => {
  const { wrapper, store, requests } = mountGoods({ token: 'token' });
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  wrapper.vm.changeSku(21);
  requests.getNextStudy[0].resolve({ nextTask: { id: 8 } });
  await flush();
  expect(store.state.course.nextStudy.nextTask).not.toEqual({ id: 8 });
  expect(Api.getCourseDetail).not.toHaveBeenCalled();
  requests.getNextStudy[1].resolve({ nextTask: { id: 21 } });
  await flush();
  wrapper.destroy();
  requests.getCourseDetail[0].resolve({ id: 21 });
  requests.getOptimizationCourseLessons[0].resolve([{ id: 21 }]);
  requests.getCourseLessons[0].resolve([{ id: 21 }]);
  await flush();
  expect(store.state.course.details.id).toBe(99);
  expect(store.state.course.OptimizationCourseLessons).toEqual([{ id: 'old' }]);
  expect(Api.getGoodsCourseComponents).not.toHaveBeenCalled();
});

test('组件重试与新计划课程聚合重叠，只读一次当前计划题库', async () => {
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  requests.getCourseDetail[0].resolve({ id: 20 });
  requests.getCourseLessons[0].resolve([]);
  requests.getOptimizationCourseLessons[0].resolve([]);
  await flush();
  requests.getGoodsCourseComponents[0].reject(new Error('Network Error'));
  await flush();
  wrapper.vm.changeSku(21);
  await flush();
  await wrapper.find('#bindItemBank button').trigger('click');
  requests.getCourseDetail[1].resolve({ id: 21 });
  requests.getCourseLessons[1].resolve([]);
  requests.getOptimizationCourseLessons[1].resolve([]);
  await flush();
  requests.getGoodsCourseComponents[1].resolve({});
  await flush();
  expect(Api.getBindItemBank.mock.calls).toEqual([[{ params: { bindId: 21, bindType: 'course' } }]]);
  expect(Api.getGoodsCourse).toHaveBeenCalledTimes(1);
  expect(Api.coursesActivities).toHaveBeenCalledTimes(1);
  expect(Api.searchReviews).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

test('访客目录不读取上一个计划的 nextStudy', async () => {
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  requests.getCourseDetail[0].resolve({ id: 20 });
  requests.getOptimizationCourseLessons[0].resolve([]);
  await flush();
  expect(wrapper.find('afterjoin-directory-stub').props().planCourse.nextStudy).toEqual({});
  wrapper.destroy();
});

test('评价网络失败可单独重试，权限拒绝展示业务消息', async () => {
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  requests.searchReviews[0].reject(new Error('Network Error'));
  requests.getCourseDetail[0].reject({ code: 403002, message: '课程已关闭' });
  await flush();
  expect(wrapper.find('.info-buy').text()).toContain('课程已关闭');
  expect(wrapper.find('.info-buy button').exists()).toBe(false);
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.find('#evaluate button').trigger('click');
  expect(Api.searchReviews).toHaveBeenCalledTimes(2);
  expect(Api.getGoodsCourse).toHaveBeenCalledTimes(1);
  requests.searchReviews[1].resolve({ data: [], paging: {} });
  await flush();
  expect(wrapper.find('#evaluate').text()).toContain('goods.noContent');
  wrapper.destroy();
});

test('离开商品时迟到的微信签名及 ready 事件不覆盖下个页面', async () => {
  const share = jest.requireActual('@/utils/weiixn-share-sdk').default;
  const wx = require('weixin-js-sdk');
  Api.wechatJsSdkConfig = jest.fn();
  const pending = deferred();
  Api.wechatJsSdkConfig.mockReturnValueOnce(pending.promise).mockResolvedValueOnce({});
  const stale = { title: '旧商品', link: '/old', isCurrent: () => false };
  share(stale);
  pending.resolve({});
  await flush();
  expect(wx.config).not.toHaveBeenCalled();
  let active = true;
  share({ ...stale, isCurrent: () => active });
  await flush();
  active = false;
  wx.ready.mock.calls[0][0]();
  expect(wx.updateTimelineShareData).not.toHaveBeenCalled();
});

test('路由从商品A到B时丢弃迟到的商品请求并重新运行成员检查', async () => {
  const { wrapper, requests, route } = mountGoods();
  route.params = { id: '5' };
  route.query = { type: 'classroom_list', targetId: 99 };
  wrapper.vm.$options.watch.$route.call(wrapper.vm, route);
  requests.getGoodsCourse[0].resolve(product(4));
  await flush();
  expect(wrapper.find('.detail-info__title').exists()).toBe(false);
  expect(Api.meClassroomMember).toHaveBeenCalledWith({ query: { id: 99 } });
  requests.meClassroomMember[0].resolve({ id: 7 });
  await flush();
  expect(Api.getGoodsCourse).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

test('商品失败可重读商品，缺失或加载失败的封面保留占位并显示正文', async () => {
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].reject(new Error('Network Error'));
  await flush();
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  await wrapper.find('button').trigger('click');
  requests.getGoodsCourse[1].resolve(product());
  await flush();
  const image = wrapper.find('.goods-detail__banner img');
  await image.trigger('load');
  expect(wrapper.find('.goods-cover-placeholder').exists()).toBe(false);
  await image.trigger('error');
  expect(wrapper.find('.goods-cover-placeholder').exists()).toBe(true);
  expect(wrapper.text()).toContain('已可阅读的简介');
  wrapper.destroy();
});

test('未改变选项即确认教学计划，保留当前商品与请求', async () => {
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  wrapper.find(Specs).vm.onConfirm();
  await flush();
  expect(wrapper.text()).toContain('课程4');
  expect(Api.getCourseDetail).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

test('局部补读后等全部课程分区成功，只配置一次当前商品分享', async () => {
  const share = require('@/utils/weiixn-share-sdk');
  share.mockClear();
  const { wrapper, requests } = mountGoods();
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  requests.getCourseDetail[0].resolve({ id: 20 });
  requests.getOptimizationCourseLessons[0].reject(new Error('Network Error'));
  await flush();
  requests.getGoodsCourseComponents[0].resolve({});
  await flush();
  await wrapper.find('#catalog button').trigger('click');
  requests.getOptimizationCourseLessons[1].resolve([]);
  await flush();
  expect(share).not.toHaveBeenCalled();
  requests.getCourseLessons[0].resolve([]);
  await flush();
  expect(share).toHaveBeenCalledTimes(1);
  expect(share.mock.calls[0][0].title).toBe('课程4');
  expect(Api.getGoodsCourseComponents).toHaveBeenCalledTimes(1);
  expect(Api.getBindItemBank).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

test('旧学习页的聚合覆盖 Vuex 后，当前商品仍使用自己的来源、目录、下一任务及学习跳转', async () => {
  const { wrapper, store, requests, router } = mountGoods({
    token: 'token', query: { fromGoodsId: 7 }, realDirectory: true,
  });
  const legacy = store.dispatch('course/getCourse', { courseId: 91, fromGoodsId: 8 });
  const oldNext = store.dispatch('course/getNextStudy', { courseId: 91 });
  requests.getGoodsCourse[0].resolve(product());
  await flush();
  requests.getNextStudy[1].resolve({ nextTask: { id: 201 } });
  await flush();
  requests.getCourseDetail[1].resolve({ id: 20, sourceGoods: { id: 7, valid: true, isMember: true, isLogin: true } });
  await flush();
  requests.getCourseDetail[0].resolve({ id: 91, sourceGoods: { id: 8, valid: true } });
  requests.getOptimizationCourseLessons[0].resolve([]);
  requests.getCourseLessons[0].resolve([]);
  requests.getNextStudy[0].resolve({ nextTask: { id: 910 } });
  await Promise.all([legacy, oldNext]);
  expect(store.state.course.details.id).toBe(91);
  App.methods.backFn.call({ $route: wrapper.vm.$route, $router: router, $store: store,
    $refs: { routeView: wrapper.vm } });
  expect(router.replace).toHaveBeenCalledWith({ path: '/goods/7/show' });
  expect(wrapper.find('.info-buy__btn').exists()).toBe(false);
  const task = { id: 201, type: 'video', status: 'published', activity: {}, number: 1 };
  requests.getOptimizationCourseLessons[1].resolve([{ type: 'chapter', isExist: 0, children: [
    { type: 'unit', isExist: 0, children: [{ type: 'lesson', title: '当前计划课时', isExist: 1, tasks: [task] }] },
  ] }]);
  await flush();
  expect(wrapper.find('#catalog').text()).toContain('当前计划课时');
  expect(wrapper.find(Directory).vm.taskId).toBe(201);
  const lesson = wrapper.find('.lesson-title');
  expect(lesson.attributes('aria-disabled')).toBe('true');
  await lesson.trigger('click');
  expect(router.push).not.toHaveBeenCalled();
  requests.getCourseLessons[1].resolve([task]);
  await flush();
  expect(lesson.attributes('aria-disabled')).toBeUndefined();
  await lesson.trigger('click');
  expect(router.push).toHaveBeenCalledWith({
    name: 'course_task_show', params: { id: 20, taskId: 201 }, query: { fromGoodsId: 7 },
  });
  // A later default learning-page read cannot replace the already rendered tree.
  store.commit(`course/${types.GET_OPTIMIZATION_COURSE_LESSONS}`, []);
  expect(store.state.course.OptimizationCourseLessons).toEqual([]);
  await flush();
  expect(wrapper.find('#catalog').text()).toContain('当前计划课时');
  wrapper.destroy();
});

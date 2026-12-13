/* eslint-env jest */
import { createLocalVue } from '@vue/test-utils';
import Vuex from 'vuex';
import course from '@/store/modules/course';
import Try from '@/containers/course/try.vue';
import Api from '@/api';

jest.mock('@/api', () => ({}));
jest.mock('@/containers/course/detail/directory', () => ({}));
jest.mock('@/containers/course/detail/head', () => ({}));
jest.mock('vant/es/toast', () => jest.fn());
jest.mock('vant/es/toast/style', () => ({}));

const localVue = createLocalVue();
localVue.use(Vuex);
const flush = () => new Promise(resolve => setImmediate(resolve));

test.each([
  [20, 21],
  [21, 21],
  ['21', '21'],
])('课时入口就绪后复用当前批次（旧计划 %p，新计划 %p）', async (cachedPlanId, detailPlanId) => {
  const pending = {};
  ['getCourseLessons', 'getOptimizationCourseLessons', 'getCourseDetail'].forEach(name => {
    pending[name] = [];
    Api[name] = jest.fn(() => new Promise((resolve, reject) => pending[name].push({ resolve, reject })));
  });
  const store = new Vuex.Store({
    state: { token: '' },
    mutations: { UPDATE_LOADING_STATUS: jest.fn() },
    modules: { course: { ...course, state: {
      ...course.state,
      selectedPlanId: cachedPlanId,
      details: { id: cachedPlanId, allowAnonymousPreview: 1 },
      courseLessons: [{ id: 100, type: 'video', isFree: 1 }],
      OptimizationCourseLessons: [{ id: 100, type: 'video', isFree: 1 }],
    } } },
  });
  let current = true;
  const onPart = jest.fn();
  const loading = store.dispatch('course/getCourse', {
    courseId: 21,
    progressive: { requests: {}, isCurrent: () => current, onPart },
  });
  const details = { id: detailPlanId, allowAnonymousPreview: 1 };
  const tasks = [{ id: 200, type: 'video', isFree: 1 }];
  pending.getCourseDetail[0].resolve(details);
  pending.getOptimizationCourseLessons[0].resolve(tasks);
  await flush();
  expect(onPart).toHaveBeenCalledWith('detail', 'ready', details);
  expect(onPart).toHaveBeenCalledWith('tree', 'ready', tasks);

  // A visible tree can precede the atomic cache update.
  expect(store.state.course.courseLessons[0].id).toBe(100);
  pending.getCourseLessons[0].resolve(tasks);
  await loading;
  current = false;
  const preview = {
    ...Try.data(),
    $store: store,
    $route: { query: { courseId: 21, taskId: 200, sourceType: 'video' } },
    $router: { replace: jest.fn() },
    $t: key => key,
  };
  Object.keys(Try.methods).forEach(name => {
    preview[name] = Try.methods[name].bind(preview);
  });
  ['details', 'selectedPlanId', 'taskId', 'courseLessons'].forEach(name => {
    Object.defineProperty(preview, name, { get: () => store.state.course[name] });
  });
  const entering = Try.created.call(preview);
  await flush();
  Object.keys(pending).forEach(name => expect(Api[name]).toHaveBeenCalledTimes(1));
  await entering;

  expect(preview.initialized).toBe(true);
  expect(preview.$router.replace).not.toHaveBeenCalled();
  expect(store.state.course.taskId).toBe(200);
  expect(store.state.course.courseLessons).toEqual(tasks);
  expect(store.state.course.details).toEqual(details);
});

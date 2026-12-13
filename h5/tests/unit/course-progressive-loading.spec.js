/* eslint-env jest */
import course from '@/store/modules/course';
import Api from '@/api';
import * as types from '@/store/mutation-types';

jest.mock('@/api', () => ({}));
const flush = () => new Promise(resolve => setImmediate(resolve));
function setup() {
  const pending = {};
  ['getNextStudy', 'getCourseLessons', 'getOptimizationCourseLessons', 'getCourseDetail'].forEach(name => {
    pending[name] = [];
    Api[name] = jest.fn(() => new Promise((resolve, reject) => pending[name].push({ resolve, reject })));
  });
  const context = { commit: jest.fn() };
  context.dispatch = (name, payload) => course.actions[name](context, payload);
  const progressive = { isCurrent: () => true, requests: {}, onPart: jest.fn() };
  const payload = { courseId: 42, fromGoodsId: 7, progressive };
  return { context, pending, payload };
}

test('登录请求仅一次补读失败项，复用其余成功和仍在途的读取', async () => {
  const { context, pending, payload } = setup();
  const result = context.dispatch('getCourseLessons', payload);
  pending.getNextStudy[0].resolve({});
  await flush();
  pending.getCourseDetail[0].resolve({ id: 42 });
  pending.getCourseLessons[0].reject(new Error('Network Error'));
  await flush();
  expect(Api.getOptimizationCourseLessons).toHaveBeenCalledTimes(1);
  expect(Api.getCourseDetail).toHaveBeenCalledTimes(1);
  expect(Api.getCourseLessons).toHaveBeenCalledTimes(2);
  pending.getOptimizationCourseLessons[0].resolve([]);
  pending.getCourseLessons[1].reject(new Error('Network Error'));
  await expect(result).rejects.toThrow('Network Error');
  expect(Api.getCourseLessons).toHaveBeenCalledTimes(2);
});

test('下一学习任务不存在保留旧的课程回退，过期凭据留给登录重定向', async () => {
  const { context, pending, payload } = setup();
  const result = context.dispatch('getCourseLessons', payload);
  pending.getNextStudy[0].reject({ code: '404.not_found' });
  await flush();
  expect(context.commit).toHaveBeenCalledWith(types.GET_NEXT_STUDY, {});
  expect(Api.getCourseDetail).toHaveBeenCalledWith({ query: { courseId: 42 }, params: { fromGoodsId: 7 } });
  pending.getCourseDetail[0].resolve({ id: 42 });
  pending.getCourseLessons[0].resolve([]);
  pending.getOptimizationCourseLessons[0].resolve([]);
  await expect(result).resolves.toEqual({ id: 42 });
  const next = setup();
  const expired = next.context.dispatch('getCourseLessons', next.payload);
  const error = { code: 5, message: '过期' };
  const rejection = expect(expired).rejects.toEqual(error);
  next.pending.getNextStudy[0].reject(error);
  await flush();
  expect(Api.getCourseDetail).not.toHaveBeenCalled();
  await rejection;
});

test('默认学习页保留原始聚合提交时机及返回顺序', async () => {
  const { context, pending } = setup();
  const result = context.dispatch('getCourse', { courseId: 42 });
  pending.getCourseDetail[0].resolve({ id: 42 });
  await flush();
  expect(context.commit).not.toHaveBeenCalledWith(types.GET_COURSE_DETAIL, { id: 42 });
  pending.getCourseLessons[0].resolve(['flat']);
  pending.getOptimizationCourseLessons[0].resolve(['tree']);
  await expect(result).resolves.toEqual([['flat'], ['tree'], { id: 42 }]);
  expect(context.commit).toHaveBeenCalledWith(types.GET_COURSE_DETAIL, { id: 42 });
});

test('分段内容即时回调，失败项重试成功后才整批提交共享课程缓存', async () => {
  const { context, pending, payload } = setup();
  const result = context.dispatch('getCourse', payload);
  const rejection = expect(result).rejects.toThrow('Network Error');
  pending.getCourseDetail[0].resolve({ id: 42 });
  pending.getOptimizationCourseLessons[0].resolve(['tree']);
  pending.getCourseLessons[0].reject(new Error('Network Error'));
  await rejection;
  expect(payload.progressive.onPart).toHaveBeenCalledWith('detail', 'ready', { id: 42 });
  expect(context.commit).not.toHaveBeenCalled();

  const retry = context.dispatch('getCourse', { ...payload, parts: ['flat'] });
  pending.getCourseLessons[1].resolve(['flat']);
  await expect(retry).resolves.toEqual([['flat']]);
  expect(Api.getCourseDetail).toHaveBeenCalledTimes(1);
  expect(Api.getOptimizationCourseLessons).toHaveBeenCalledTimes(1);
  expect(context.commit.mock.calls).toEqual([
    [types.GET_COURSE_LESSONS, ['flat']],
    [types.GET_OPTIMIZATION_COURSE_LESSONS, ['tree']],
    [types.GET_COURSE_DETAIL, { id: 42 }],
  ]);
});

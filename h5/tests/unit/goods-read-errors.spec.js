/* eslint-env jest */
import Api from '@/api';
import axiosH5Instance from '@/api/interceptors';
import course from '@/store/modules/course';
import store from '@/store';
import router from '@/router';
import { isRetryableRead, readFailure } from '@/utils/goods-loading';
import * as types from '@/store/mutation-types';

jest.mock('@/store', () => ({ state: { token: 'token' }, commit: jest.fn() }));
jest.mock('@/router', () => ({
  currentRoute: { name: 'goods_show', query: {}, fullPath: '/goods/4/show' },
  replace: jest.fn(),
}));

const originalAdapter = axiosH5Instance.defaults.adapter;
let consoleError;

beforeEach(() => {
  jest.clearAllMocks();
  consoleError = jest.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  axiosH5Instance.defaults.adapter = originalAdapter;
  consoleError.mockRestore();
});

function rejectResponse(config, status, code, message = '接口暂时不可用') {
  return Promise.reject(Object.assign(new Error(message), {
    config,
    response: { status, data: { error: { code, message } }, config, headers: {} },
  }));
}

test.each([[500, 7], [503, 8], [429, 3]])(
  'HTTP %i 经真实拦截器后仍提供局部重试（API code %i）',
  async (status, code) => {
    axiosH5Instance.defaults.adapter = config => rejectResponse(config, status, code);
    const error = await Api.getGoodsCourse({ query: { id: 4 } }).catch(reason => reason);

    expect(error).toEqual({ code, message: '接口暂时不可用' });
    expect(readFailure(error)).toEqual({ status: 'error', retryable: true, errorText: '加载失败' });
    expect(router.replace).not.toHaveBeenCalled();
  },
);

test.each([[403, 403002], [404, 10]])(
  'HTTP %i 业务拒绝保留消息且不提供重试',
  async (status, code) => {
    axiosH5Instance.defaults.adapter = config => rejectResponse(config, status, code, '课程不可访问');
    const error = await Api.getGoodsCourse({ query: { id: 4 } }).catch(reason => reason);

    expect(readFailure(error)).toEqual({ status: 'error', retryable: false, errorText: '课程不可访问' });
    expect(router.replace).not.toHaveBeenCalled();
  },
);

test.each([[401, 5], [404, 4040117]])(
  '凭据失效 HTTP %i / code %i 保留登录跳转且不提供重试',
  async (status, code) => {
    axiosH5Instance.defaults.adapter = config => rejectResponse(config, status, code, '登录已过期');
    const error = await Api.getGoodsCourse({ query: { id: 4 } }).catch(reason => reason);

    expect(readFailure(error).retryable).toBe(false);
    expect(store.commit).toHaveBeenCalledWith(types.USER_LOGOUT);
    expect(router.replace).toHaveBeenCalledWith(
      { name: 'login', query: { redirect: '/goods/4/show' } }, expect.any(Function),
    );
  },
);

function loadCourseWithDetailFailure(status, code, recovers) {
  const attempts = {};
  axiosH5Instance.defaults.adapter = config => {
    const name = config.name;
    attempts[name] = (attempts[name] || 0) + 1;
    if (name === 'getCourseDetail' && (!recovers || attempts[name] === 1)) {
      return rejectResponse(config, status, code);
    }
    const data = name === 'getCourseDetail' ? { id: 42 } : name === 'getNextStudy' ? {} : [];
    return Promise.resolve({ data, config, status: 200, headers: {} });
  };
  const context = { commit: jest.fn() };
  context.dispatch = (name, payload) => course.actions[name](context, payload);
  const result = context.dispatch('getCourseLessons', {
    courseId: 42,
    progressive: { requests: {}, isCurrent: () => true, onPart() {} },
  });
  return { result, attempts };
}

test('课程详情一次 HTTP 500 后恢复时，保留原有一次回退并复用成功目录', async () => {
  const { result, attempts } = loadCourseWithDetailFailure(500, 7, true);

  await expect(result).resolves.toEqual({ id: 42 });
  expect(attempts).toEqual({ getNextStudy: 1, getCourseLessons: 1, getOptimizationCourseLessons: 1, getCourseDetail: 2 });
});

test('持续 HTTP 500 只自动回退一次，随后仍允许用户局部重试', async () => {
  const { result, attempts } = loadCourseWithDetailFailure(500, 7, false);
  const error = await result.catch(reason => reason);

  expect(attempts.getCourseDetail).toBe(2);
  expect(readFailure(error).retryable).toBe(true);
});

test('课程详情 HTTP 403 业务拒绝不会触发自动回退', async () => {
  const { result, attempts } = loadCourseWithDetailFailure(403, 403002, false);

  await expect(result).rejects.toEqual({ code: 403002, message: '接口暂时不可用' });
  expect(attempts.getCourseDetail).toBe(1);
});

test('错误保留 HTTP 状态时仍优先按状态判断', () => {
  expect(isRetryableRead({ response: { status: 403 }, code: 7 })).toBe(false);
  expect(isRetryableRead({ response: { status: 503 }, code: 'upstream_unavailable' })).toBe(true);
});

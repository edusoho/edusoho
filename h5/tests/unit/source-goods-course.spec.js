/* eslint-env jest */

import {
  buildSourceCourseGoodsRoute,
  buildSourceCoursePreviewRoute,
  buildSourceGoodsRoute,
  decideSourceCourseAccess,
  getExternalSourceGoodsId,
  getSourceGoodsBackAction,
  getSourceGoodsFlowId,
  getSourceGoodsQuery,
  isSourceGoodsUserLoggedIn,
  markSourceGoodsHistoryEntry,
  shouldReturnToSourceGoods,
} from '@/utils/source-goods-course';

describe('source goods course navigation', () => {
  const validSourceGoods = {
    id: 2,
    valid: true,
    isMember: false,
  };

  test('uses the authenticated API state when the local token is missing', () => {
    expect(
      isSourceGoodsUserLoggedIn({ isLogin: true }, false),
    ).toBe(true);
  });

  test('uses the anonymous API state when a stale local token remains', () => {
    expect(
      isSourceGoodsUserLoggedIn({ isLogin: false }, true),
    ).toBe(false);
  });

  test('falls back to the local token for an older API response', () => {
    expect(
      isSourceGoodsUserLoggedIn({}, true),
    ).toBe(true);
  });

  test('allows a logged-in source goods member to learn normally', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: { ...validSourceGoods, isMember: true },
        isLoggedIn: true,
        allowAnonymousPreview: false,
        trialTask: null,
        fromGoodsEntry: false,
      }),
    ).toBe('learn');
  });

  test('opens a trial task for a logged-in non-member', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: true,
        allowAnonymousPreview: false,
        trialTask: { id: 9, type: 'video' },
        fromGoodsEntry: false,
      }),
    ).toBe('preview');
  });

  test('requires a logged-in non-member without a trial task to join the source goods', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: true,
        allowAnonymousPreview: true,
        trialTask: null,
        fromGoodsEntry: false,
      }),
    ).toBe('join');
  });

  test('requires login when anonymous preview is disabled', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: false,
        allowAnonymousPreview: false,
        trialTask: { id: 9, type: 'video' },
        fromGoodsEntry: false,
      }),
    ).toBe('login');
  });

  test('allows an anonymous user to preview an available task', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: false,
        allowAnonymousPreview: true,
        trialTask: { id: 9, type: 'video' },
        fromGoodsEntry: false,
      }),
    ).toBe('preview');
  });

  test('returns a shared course without a trial task to the source goods', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: false,
        allowAnonymousPreview: true,
        trialTask: null,
        fromGoodsEntry: false,
      }),
    ).toBe('goods');
  });

  test('continues a goods-page click through login when no trial task exists', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        isLoggedIn: false,
        allowAnonymousPreview: true,
        trialTask: null,
        fromGoodsEntry: true,
      }),
    ).toBe('login');
  });

  test('treats an empty trial-task response as no preview task', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: validSourceGoods,
        courseStatus: 'published',
        isLoggedIn: false,
        allowAnonymousPreview: true,
        trialTask: {},
        fromGoodsEntry: true,
      }),
    ).toBe('login');
  });

  test('keeps legacy behavior for a missing or invalid source goods', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: { id: 20, valid: false, isMember: true },
        isLoggedIn: true,
        allowAnonymousPreview: true,
        trialTask: { id: 9 },
        fromGoodsEntry: false,
      }),
    ).toBe('legacy');
  });

  test('returns an unpublished source to its goods page', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: {
          ...validSourceGoods,
          status: 'closed',
          isMember: true,
        },
        isLoggedIn: true,
        allowAnonymousPreview: true,
        trialTask: { id: 9 },
        fromGoodsEntry: false,
      }),
    ).toBe('goods');
  });

  test('returns an unpublished course to its source goods page', () => {
    expect(
      decideSourceCourseAccess({
        sourceGoods: {
          ...validSourceGoods,
          status: 'published',
          isMember: true,
        },
        courseStatus: 'closed',
        isLoggedIn: true,
        allowAnonymousPreview: true,
        trialTask: { id: 9 },
        fromGoodsEntry: false,
      }),
    ).toBe('goods');
  });

  test.each([
    ['video', 'course_try'],
    ['audio', 'course_try'],
    ['ppt', 'course_try'],
    ['text', 'course_web'],
    ['doc', 'course_web'],
  ])('builds a source-preserving preview route for %s', (type, routeName) => {
    const route = buildSourceCoursePreviewRoute({
      courseId: 3,
      fromGoodsId: 2,
      task: { id: 9, type },
    });

    expect(route.name).toBe(routeName);
    expect(route.query).toEqual(
      expect.objectContaining({
        courseId: 3,
        taskId: 9,
        fromGoodsId: 2,
      }),
    );
  });

  test('does not build a preview route for an unsupported task type', () => {
    expect(
      buildSourceCoursePreviewRoute({
        courseId: 3,
        fromGoodsId: 2,
        task: { id: 9, type: 'testpaper' },
      }),
    ).toBeNull();
  });

  test('copies only a positive source goods id into child routes', () => {
    expect(getSourceGoodsQuery({ query: { fromGoodsId: '2' } })).toEqual({
      fromGoodsId: 2,
    });
    expect(getSourceGoodsQuery({ query: { fromGoodsId: 'abc' } })).toEqual({});
    expect(getSourceGoodsQuery({ query: { fromGoodsId: '-1' } })).toEqual({});
  });

  test('detects an external source goods id only when it differs from current goods', () => {
    expect(
      getExternalSourceGoodsId(
        { query: { fromGoodsId: '2' } },
        1,
      ),
    ).toBe(2);
    expect(
      getExternalSourceGoodsId(
        { query: { fromGoodsId: '2' } },
        2,
      ),
    ).toBe(0);
    expect(
      getExternalSourceGoodsId(
        { query: { fromGoodsId: 'abc' } },
        1,
      ),
    ).toBe(0);
  });

  test('builds a source goods route', () => {
    expect(buildSourceGoodsRoute('2')).toEqual({
      path: '/goods/2/show',
    });
    expect(buildSourceGoodsRoute('abc')).toBeNull();
  });

  test('builds a course goods route with source goods query', () => {
    expect(
      buildSourceCourseGoodsRoute({
        courseGoodsId: '1',
        fromGoodsId: '2',
      }),
    ).toEqual({
      path: '/goods/1/show',
      query: {
        fromGoodsId: 2,
      },
    });
    expect(
      buildSourceCourseGoodsRoute({
        courseGoodsId: '2',
        fromGoodsId: '2',
      }),
    ).toBeNull();
  });

  test.each([
    ['course', {}],
    ['course_try', {}],
    ['course_web', { preview: 1 }],
    ['goods_show', {}, { id: '4' }],
  ])('returns from source %s route to its goods page', (name, query, params = {}) => {
    expect(
      shouldReturnToSourceGoods({
        route: {
          name,
          params,
          query: { ...query, fromGoodsId: '2' },
        },
        sourceGoods: { id: 2, valid: true },
      }),
    ).toBe(true);
  });

  test('keeps normal learning web-view back navigation', () => {
    expect(
      shouldReturnToSourceGoods({
        route: {
          name: 'course_web',
          query: { fromGoodsId: '2' },
        },
        sourceGoods: { id: 2, valid: true },
      }),
    ).toBe(false);
  });

  test('does not return to invalid or mismatched source goods', () => {
    expect(
      shouldReturnToSourceGoods({
        route: {
          name: 'course_try',
          query: { fromGoodsId: '2' },
        },
        sourceGoods: { id: 3, valid: true },
      }),
    ).toBe(false);
  });

  test('pops history when returning from a course opened on its source goods page', () => {
    expect(
      getSourceGoodsBackAction({
        route: {
          name: 'course',
          query: { fromGoodsId: '2' },
        },
        sourceGoods: { id: 2, valid: true },
        historyState: { sourceGoodsEntryId: 2 },
      }),
    ).toBe('history');
  });

  test('pops history when returning from a course goods page opened on its source goods page', () => {
    expect(
      getSourceGoodsBackAction({
        route: {
          name: 'goods_show',
          params: { id: '4' },
          query: { fromGoodsId: '2' },
        },
        sourceGoods: { id: 2, valid: true },
        historyState: { sourceGoodsEntryId: 2 },
      }),
    ).toBe('history');
  });

  test('replaces a directly shared course with its source goods page', () => {
    expect(
      getSourceGoodsBackAction({
        route: {
          name: 'course',
          query: { fromGoodsId: '2' },
        },
        sourceGoods: { id: 2, valid: true },
        historyState: null,
      }),
    ).toBe('replace');
  });

  test('keeps the source goods flow through a login redirect', () => {
    expect(
      getSourceGoodsFlowId({
        name: 'login',
        query: {
          redirect: '/goods/4/show?fromGoodsId=2',
        },
      }),
    ).toBe(2);
  });

  test('ignores an invalid source goods id in a login redirect', () => {
    expect(
      getSourceGoodsFlowId({
        name: 'login',
        query: {
          redirect: '/goods/4/show?fromGoodsId=invalid',
        },
      }),
    ).toBe(0);
  });

  test('marks a goods-page course entry without discarding router history state', () => {
    const history = {
      state: { key: 'router-entry' },
      replaceState: jest.fn(),
    };

    markSourceGoodsHistoryEntry({ history, fromGoodsId: 2 });

    expect(history.replaceState).toHaveBeenCalledWith(
      {
        key: 'router-entry',
        sourceGoodsEntryId: 2,
      },
      '',
    );
  });
});

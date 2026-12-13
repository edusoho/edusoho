/* eslint-env jest */

import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';

jest.mock('@/api', () => ({
  getCourseDetail: jest.fn(),
}));

jest.mock('vant', () => {
  const toast = jest.fn();
  toast.fail = jest.fn();

  return {
    Toast: toast,
    Dialog: {
      confirm: jest.fn(),
    },
  };
});

jest.mock('vant/es/toast', () => jest.fn());

jest.mock('vant/es/toast/style', () => ({}));

jest.mock('vant/es/dialog/style', () => ({}));

jest.mock('vant/es/dialog', () => ({
  confirm: jest.fn(),
}));

jest.mock('@/utils/on-status.js', () => ({
  closedToast: jest.fn(),
}));

jest.mock('@/mixins/saveRedirect', () => ({
  data() {
    return {
      redirect: '',
    };
  },
  created() {
    this.redirect = this.$route.fullPath;
  },
}));

jest.mock('@/mixins/copyUrl', () => ({}));

jest.mock('@/containers/course/join-after.vue', () => ({
  __esModule: true,
  default: {
    name: 'join-after',
    render(h) {
      return h('div');
    },
  },
}));

const App = require('@/App.vue').default;
const ECourse = require('&/components/e-course/e-course.vue').default;
const ClassroomCourses = require('@/containers/goods/components/classroom-courses.vue').default;
const CourseIndex = require('@/containers/course/index.vue').default;
const Goods = require('@/containers/goods/goods.vue').default;
const LessonDirectory = require('@/containers/goods/components/lesson-directory.vue').default;
const Api = require('@/api');
const Toast = require('vant/es/toast');
const types = require('@/store/mutation-types');

const localVue = createLocalVue();
localVue.use(Vuex);

const t = (key, params = {}) => {
  const messages = {
    'goods.pleaseJoinTheCourses': '请先加入课程',
    'goods.pleaseJoinFirstStudyTarget': `请先加入${params.target || ''}`,
    'goods.classroom': '班级',
    'goods.course': '课程',
    'goods.stayTuned': '敬请期待',
    'goods.needToUnlockThePreviousTask': '需要解锁上一个任务',
    'goods.doesNotSupportThisType': '暂不支持此类型',
  };

  return messages[key] || key;
};

describe('source goods component navigation', () => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  test('keeps the classroom goods id when opening a classroom course', () => {
    const router = {
      push: jest.fn(),
    };

    ECourse.methods.onClick.call(
      {
        type: 'price',
        course: {
          id: 3,
          canLearn: 1,
        },
        classroom: {
          classId: 1,
          goodsId: 2,
        },
        feedback: true,
        typeList: 'course_list',
        $router: router,
      },
      {
        target: {
          tagName: 'DIV',
        },
      },
    );

    expect(router.push).toHaveBeenCalledWith({
      path: '/course/3',
      query: {
        fromGoodsId: 2,
      },
    });
  });

  test('opens the course goods page from a classroom goods course item', async () => {
    Api.getCourseDetail.mockResolvedValue({
      id: 5,
      courseGoodsId: 4,
      sourceGoods: {
        id: 2,
        valid: true,
      },
    });
    const router = {
      push: jest.fn(),
    };
    const wrapper = shallowMount(ClassroomCourses, {
      propsData: {
        goodsId: 2,
        classroomCourses: [],
      },
      mocks: {
        $router: router,
        $t: t,
      },
    });

    await wrapper.vm.gotoCourse({ id: 5 });

    expect(Api.getCourseDetail).toHaveBeenCalledWith({
      query: {
        courseId: 5,
      },
      params: {
        fromGoodsId: 2,
      },
    });
    expect(router.push).toHaveBeenCalledWith({
      path: '/goods/4/show',
      query: {
        fromGoodsId: 2,
      },
    });
  });

  function mountApp({
    sourceGoods = {
      id: 2,
      valid: true,
    },
  } = {}) {
    const router = {
      replace: jest.fn(),
      go: jest.fn(),
    };
    const store = new Vuex.Store({
      state: {
        course: {
          details: {
            sourceGoods,
          },
        },
        isFromMall: false,
        settings: {
          name: 'EDUSOHO',
        },
      },
      mutations: {
        [types.SET_NAVBAR_TITLE]: jest.fn(),
      },
    });
    return {
      router,
      wrapper: shallowMount(App, {
        localVue,
        store,
        stubs: {
          'van-nav-bar': true,
          'router-view': {
            render: h => h('div'),
            methods: { sourceGoodsForRoute: () => sourceGoods },
          },
        },
        mocks: {
          $route: {
            name: 'goods_show',
            meta: {},
            params: {
              id: '4',
            },
            query: {
              fromGoodsId: '2',
            },
          },
          $router: router,
          $t: t,
        },
      }),
    };
  }

  test('replaces a directly shared source course goods page with the source goods page', () => {
    const { router, wrapper } = mountApp();

    wrapper.vm.backFn();

    expect(router.replace).toHaveBeenCalledWith({
      path: '/goods/2/show',
    });
    expect(router.go).not.toHaveBeenCalled();
  });

  test('keeps normal back navigation for an invalid source goods relation', () => {
    const { router, wrapper } = mountApp({
      sourceGoods: {
        id: 2,
        valid: false,
      },
    });

    wrapper.vm.backFn();

    expect(router.replace).not.toHaveBeenCalled();
    expect(router.go).toHaveBeenCalledWith(-1);
  });

  test('hides the course join button only for a valid external source goods relation', () => {
    const context = {
      goods: {
        product: {
          targetType: 'course',
        },
      },
      sourceGoodsId: 2,
      hasValidSourceGoods: false,
    };

    expect(Goods.computed.hideJoinButton.call(context)).toBe(false);

    context.hasValidSourceGoods = true;

    expect(Goods.computed.hideJoinButton.call(context)).toBe(true);
  });

  test('fully reloads route-scoped goods state when navigating between goods pages', async () => {
    const context = {
      isLoading: false,
      bindItemBankList: [{ id: 1 }],
      componentsInfo: { teachers: [{ id: 1 }] },
      getGoodsCourse: jest.fn(),
      init: jest.fn().mockResolvedValue(),
    };

    await Goods.watch.$route.call(
      context,
      { name: 'goods_show' },
      { name: 'goods_show' },
    );

    expect(context.bindItemBankList).toEqual([]);
    expect(context.componentsInfo).toEqual({});
    expect(context.init).toHaveBeenCalled();
    expect(context.getGoodsCourse).not.toHaveBeenCalled();
  });

  function mountLessonDirectory({
    token = '',
    allowAnonymousPreview = 1,
    sourceGoodsIsLogin,
    sourceGoodsIsMember = false,
  } = {}) {
    const store = new Vuex.Store({
      state: {
        token,
        user: {},
      },
      modules: {
        course: {
          namespaced: true,
          state: {
            details: {
              allowAnonymousPreview,
              tryLookable: 0,
              sourceGoods: {
                id: 2,
                type: 'classroom',
                valid: true,
                isLogin: sourceGoodsIsLogin,
                isMember: sourceGoodsIsMember,
              },
            },
            joinStatus: false,
            selectedPlanId: 4,
          },
          mutations: {
            [types.SET_SOURCETYPE]: jest.fn(),
          },
        },
      },
    });

    return shallowMount(LessonDirectory, {
      localVue,
      store,
      propsData: {
        goods: {
          id: 4,
          product: {
            target: {
              status: 'published',
            },
          },
        },
        lesson: [],
      },
      mocks: {
        $route: {
          fullPath: '/goods/4/show?fromGoodsId=2',
          query: {
            fromGoodsId: '2',
          },
        },
        $router: {
          push: jest.fn(),
          replace: jest.fn(),
        },
        $t: t,
      },
    });
  }

  test('sends a guest to login from a non-previewable source course task', () => {
    const wrapper = mountLessonDirectory();

    wrapper.vm.lessonCellClick({
      id: 14,
      type: 'video',
      isFree: '0',
      status: 'published',
      activity: {
        mediaStorage: 'cloud',
      },
    });

    expect(wrapper.vm.$router.replace).toHaveBeenCalledWith({
      name: 'login',
      query: {
        redirect: '/goods/4/show?fromGoodsId=2',
      },
    });
    expect(wrapper.vm.$router.push).not.toHaveBeenCalled();
  });

  test('prompts a logged-in non-member to join the source classroom for a non-previewable task', () => {
    const wrapper = mountLessonDirectory({
      token: 'TOKEN',
      sourceGoodsIsLogin: true,
    });

    wrapper.vm.lessonCellClick({
      id: 14,
      type: 'video',
      isFree: '0',
      status: 'published',
      activity: {
        mediaStorage: 'cloud',
      },
    });

    expect(Toast).toHaveBeenCalledWith('请先加入班级');
    expect(wrapper.vm.$router.push).not.toHaveBeenCalled();
  });

  test('uses the API login state when a stale local token remains', () => {
    const wrapper = mountLessonDirectory({
      token: 'STALE_TOKEN',
      sourceGoodsIsLogin: false,
    });

    wrapper.vm.lessonCellClick({
      id: 14,
      type: 'video',
      isFree: '0',
      status: 'published',
      activity: {
        mediaStorage: 'cloud',
      },
    });

    expect(wrapper.vm.$router.replace).toHaveBeenCalledWith({
      name: 'login',
      query: {
        redirect: '/goods/4/show?fromGoodsId=2',
      },
    });
    expect(Toast).not.toHaveBeenCalled();
  });

  test('keeps fromGoodsId when a source goods member opens a learning task', () => {
    const wrapper = mountLessonDirectory({
      token: 'TOKEN',
      sourceGoodsIsLogin: true,
      sourceGoodsIsMember: true,
    });

    wrapper.vm.lessonCellClick({
      id: 14,
      type: 'video',
      isFree: '0',
      status: 'published',
      activity: {
        mediaStorage: 'cloud',
      },
    });

    expect(wrapper.vm.$router.push).toHaveBeenCalledWith({
      name: 'course_task_show',
      params: {
        id: 4,
        taskId: 14,
      },
      query: {
        fromGoodsId: 2,
      },
    });
  });

  test('keeps fromGoodsId when a guest opens a free source course task', () => {
    const wrapper = mountLessonDirectory();

    wrapper.vm.lessonCellClick({
      id: 9,
      type: 'video',
      isFree: '1',
      status: 'published',
      activity: {
        mediaStorage: 'cloud',
      },
    });

    expect(wrapper.vm.$router.push).toHaveBeenCalledWith({
      name: 'course_try',
      query: {
        courseId: 4,
        taskId: 9,
        sourceType: 'video',
        fromGoodsId: 2,
      },
    });
  });

  function mountCourseIndex() {
    const router = {
      push: jest.fn(),
      replace: jest.fn(),
      go: jest.fn(),
    };
    const store = new Vuex.Store({
      state: {
        isLoading: false,
      },
      modules: {
        course: {
          namespaced: true,
          state: {
            details: {},
          },
          actions: {
            getCourseLessons: jest.fn().mockResolvedValue({
              member: true,
              parentId: 0,
              contract: {
                sign: 'no',
              },
            }),
          },
          mutations: {
            [types.SET_SOURCETYPE]: jest.fn(),
            [types.GET_OPTIMIZATION_COURSE_LESSONS]: jest.fn(),
          },
        },
      },
    });
    const wrapper = shallowMount(CourseIndex, {
      localVue,
      store,
      stubs: ['e-loading', 'join-after'],
      mocks: {
        $route: {
          params: {
            id: '5',
          },
          query: {
            fromGoodsId: '2',
          },
          meta: {},
        },
        $router: router,
        $t: t,
      },
    });

    return {
      wrapper,
      router,
    };
  }

  test('redirects a shared source course link to the course goods page for a non-member', async () => {
    const { wrapper, router } = mountCourseIndex();

    await expect(wrapper.vm.handleSourceGoodsAccess({
      id: 5,
      courseGoodsId: 4,
      goodsId: 4,
      status: 'published',
      sourceGoods: {
        id: 2,
        valid: true,
        status: 'published',
        isLogin: false,
        isMember: false,
      },
    })).resolves.toBe(true);

    expect(router.replace).toHaveBeenCalledWith({
      path: '/goods/4/show',
      query: {
        fromGoodsId: 2,
      },
    });
  });

  test('allows a shared source course link to continue for a source goods member', async () => {
    const { wrapper, router } = mountCourseIndex();

    await expect(wrapper.vm.handleSourceGoodsAccess({
      id: 5,
      courseGoodsId: 4,
      goodsId: 4,
      status: 'published',
      sourceGoods: {
        id: 2,
        valid: true,
        status: 'published',
        isLogin: true,
        isMember: true,
      },
    })).resolves.toBe(false);

    expect(router.replace).not.toHaveBeenCalled();
  });
});

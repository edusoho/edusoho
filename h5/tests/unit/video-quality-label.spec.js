/* eslint-env jest */

import { createLocalVue, mount } from '@vue/test-utils';
import Vuex from 'vuex';

jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/dialog', () => ({
  Dialog: {alert: jest.fn(), confirm: jest.fn()},
}));
jest.mock('vant/es/toast', () => Object.assign(jest.fn(), {fail: jest.fn()}));
jest.mock('vant', () => ({
  Toast: Object.assign(jest.fn(), {fail: jest.fn()}),
  Dialog: {alert: jest.fn(), confirm: jest.fn()},
}));
jest.mock('@/api', () => ({
  getCourseDetail: jest.fn(),
}));
jest.mock('@/utils/on-status.js', () => ({
  closedToast: jest.fn(),
}));
jest.mock('@/mixins/saveRedirect', () => ({}));
jest.mock('@/mixins/copyUrl', () => ({}));
jest.mock('@/utils/source-goods-course', () => ({
  getExternalSourceGoodsId: jest.fn(),
  getSourceGoodsQuery: jest.fn(),
  isSourceGoodsUserLoggedIn: () => true,
  buildSourceCourseGoodsRoute: jest.fn(),
}));

const localVue = createLocalVue();
localVue.use(Vuex);
localVue.directive('lazy', {});
localVue.filter('filterTaskTime', value => value);

const ECourse = require('&/components/e-course/e-course.vue').default;
const EClass = require('&/components/e-class/e-class.vue').default;
const EColumnClass = require('&/components/e-column-class/e-column-class.vue').default;
const ERowClass = require('&/components/e-row-class/e-row-class.vue').default;
const GoodsClassroomCourses = require('@/containers/goods/components/classroom-courses.vue').default;
const CourseLessonDirectory = require('@/containers/course/detail/lesson-directory.vue').default;
const GoodsLessonDirectory = require('@/containers/goods/components/lesson-directory.vue').default;

const createCourse = (overrides = {}) => ({
  id: 1,
  title: '清晰度测试课程',
  videoMaxLevel: '4k',
  canLearn: 1,
  hidePrice: '0',
  imgSrc: {url: 'cover.png', className: 'cover'},
  header: '清晰度测试课程',
  middle: {value: '', html: ''},
  bottom: {value: '', html: '', data: {}},
  courseSet: {title: '清晰度测试课程', cover: {middle: 'cover.png'}},
  ...overrides,
});

const createStore = (enabled = 1, details = {}) => new Vuex.Store({
  state: {
    courseSettings: {video_quality_label_enabled: enabled},
    vipSwitch: false,
    isLoading: false,
    course: {details},
  },
  mutations: {
    SET_NAVBAR_TITLE: () => {},
  },
});

const lesson = (videoMaxLevel = '4k') => [{
  title: '视频课时',
  index: 0,
  tasks: [{
    id: 10,
    title: '视频课时',
    number: 1,
    type: 'video',
    videoMaxLevel,
    mode: 'lesson',
    isOptional: 0,
  }],
}];

const stubs = {
  'van-icon': true,
  'van-image': true,
  'van-nav-bar': true,
  'van-list': true,
  routerView: true,
};

describe('video quality label setting', () => {
  test('shows the 2K label when enabled', () => {
    const course = createCourse({videoMaxLevel: '2k'});
    const wrapper = mount(ECourse, {
      localVue,
      store: createStore('1'),
      propsData: {course},
      stubs,
      mocks: {$route: {name: 'course'}, $router: {push: jest.fn()}},
    });

    expect(wrapper.vm.course.videoMaxLevel).toBe('2k');
    expect(wrapper.html()).toContain('2K 优享');
    expect(wrapper.html()).not.toContain('4K 臻享');
    expect(wrapper.vm.course).toEqual(course);
  });

  test('hides labels without removing videoMaxLevel from the course payload', () => {
    const course = createCourse();
    const wrapper = mount(ECourse, {
      localVue,
      store: createStore(0),
      propsData: {course},
      stubs,
      mocks: {$route: {name: 'course'}, $router: {push: jest.fn()}},
    });

    expect(wrapper.text()).not.toContain('2K 优享');
    expect(wrapper.text()).not.toContain('4K 臻享');
    expect(wrapper.vm.course.videoMaxLevel).toBe('4k');
  });

  test('keeps the VIP label and suppresses quality labels for VIP courses', () => {
    const wrapper = mount(EClass, {
      localVue,
      store: createStore(1),
      propsData: {course: createCourse(), isVip: 1},
      stubs,
      mocks: {$route: {name: 'home'}, $router: {push: jest.fn()}},
    });

    expect(wrapper.text()).toContain('会员免费');
    expect(wrapper.text()).not.toContain('4K 臻享');
  });

  test.each([
    ['column classroom', EColumnClass],
    ['row classroom', ERowClass],
  ])('%s hides quality labels when disabled', (name, component) => {
    const wrapper = mount(component, {
      localVue,
      store: createStore(0),
      propsData: {course: createCourse(), type: 'price', typeList: 'course_list'},
      stubs,
      mocks: {$route: {name: 'home'}, $router: {push: jest.fn()}},
    });

    expect(wrapper.text()).not.toContain('4K 臻享');
  });

  test('hides quality labels in classroom goods course list', () => {
    const wrapper = mount(GoodsClassroomCourses, {
      localVue,
      store: createStore(0),
      propsData: {
        goodsId: 2,
        classroomCourses: [createCourse({
          courseSet: {title: '清晰度测试课程', cover: {small: 'cover.png'}},
          title: '教学计划',
          compulsoryTaskNum: 1,
          originPrice2: {currency: 'RMB', amount: '0'},
        })],
      },
      stubs,
      mocks: {$route: {name: 'goods'}, $router: {push: jest.fn()}, $t: key => key},
    });

    expect(wrapper.text()).not.toContain('4K 臻享');
  });

  test.each([
    ['course detail', CourseLessonDirectory],
    ['goods detail', GoodsLessonDirectory],
  ])('%s hides labels and their extra padding when disabled', (name, component) => {
    const wrapper = mount(component, {
      localVue,
      store: createStore(0, {tryLookable: 0}),
      propsData: {
        lesson: lesson(),
        planCourse: {
          details: {tryLookable: 0},
          member: {},
          canOpenTask: () => true,
        },
        taskId: -1,
        taskNumber: 1,
        unitNum: 0,
      },
      stubs,
      mocks: {
        $route: {name: 'course', fullPath: '/course/1', query: {}},
        $router: {push: jest.fn()},
        $t: key => key,
      },
    });

    expect(wrapper.text()).not.toContain('4K 臻享');
    expect(wrapper.find('.lesson-title').classes()).not.toContain('py-16');
  });
});

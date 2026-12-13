import { createLocalVue, shallowMount } from '@vue/test-utils';
import Vuex from 'vuex';
import Intro from '@/containers/brush-exercise/lessonTask/exerciseInfo.vue';
import Exercise from '@/containers/brush-exercise/lessonTask/do.vue';
import Api from '@/api';

jest.mock('@/api', () => ({
  getExerciseInfro: jest.fn(),
  getChapterExerciseRecord: jest.fn(),
  continueAnswer: jest.fn(),
}));
jest.mock('vant/es/dialog', () => ({ confirm: jest.fn() }));
jest.mock('vant/es/toast', () => ({ fail: jest.fn() }));
jest.mock('vant/es/dialog/style', () => ({}));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('@/src/components/item-engine/src/item-engine.vue', () => ({
  name: 'ItemEngine',
  render: h => h('div'),
}));

const localVue = createLocalVue();
localVue.use(Vuex);
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(component, query) {
  return shallowMount(component, {
    localVue,
    store: new Vuex.Store({ state: { isLoading: false }, mutations: { SET_NAVBAR_TITLE() {} } }),
    stubs: { ELoading: { render(h) { return h('div', this.$slots.default); } } },
    mocks: { $route: { query }, $t: key => key },
  });
}

test('the practice introduction displays its own wait and original start action only after the read', async () => {
  let finish;
  Api.getExerciseInfro.mockImplementationOnce(() => new Promise(resolve => { finish = resolve; }));
  const wrapper = mount(Intro, { exerciseId: 4, moduleId: 7, categoryId: 9 });
  expect(wrapper.find('e-loading-state-stub').props('status')).toBe('pending');
  expect(wrapper.find('.intro-footer').exists()).toBe(false);
  expect(Api.getExerciseInfro).toHaveBeenCalledWith({ query: { exerciseId: 4 }, params: { moduleId: 7, categoryId: 9 } });
  expect(Api.getChapterExerciseRecord).not.toHaveBeenCalled();
  finish({ chapterName: 'Chapter A', itemCounts: { total: 3, choice: 3 } });
  await tick();
  expect(wrapper.find('e-loading-state-stub').exists()).toBe(false);
  expect(wrapper.find('.intro-footer').exists()).toBe(true);
  expect(Api.getChapterExerciseRecord).not.toHaveBeenCalled();
  wrapper.destroy();
});

test.each([
  ['start', 'getChapterExerciseRecord', { query: { exerciseId: '4' }, data: { moduleId: '7', categoryId: '9', exerciseMode: '0' } }],
  ['continue', 'continueAnswer', { data: { answer_record_id: '12' } }],
])('%s keeps the answer engine behind the original read and calls the record API once', async (mode, method, params) => {
  let finish;
  Api[method].mockImplementationOnce(() => new Promise(resolve => { finish = resolve; }));
  const wrapper = mount(Exercise, {
    mode, type: 'chapter', exerciseId: '4', moduleId: '7', categoryId: '9', exerciseMode: '0', answer_record_id: '12',
  });
  expect(wrapper.find('e-loading-state-stub').exists()).toBe(true);
  expect(wrapper.find('item-engine-stub').exists()).toBe(false);
  expect(Api[method]).toHaveBeenCalledTimes(1);
  expect(Api[method]).toHaveBeenCalledWith(params);
  finish({
    answer_record: { id: '12', status: 'doing', exercise_mode: '0' },
    answer_scene: {}, assessment: {}, assessment_response: {}, submittedQuestions: [],
  });
  await tick();
  expect(wrapper.find('item-engine-stub').exists()).toBe(true);
  expect(wrapper.find('e-loading-state-stub').exists()).toBe(false);
  expect(Api[method]).toHaveBeenCalledTimes(1);
  wrapper.destroy();
});

/* eslint-env jest */
import { createLocalVue, mount } from '@vue/test-utils';
import Vuex from 'vuex';
import Tab from 'vant/lib/tab';
import Tabs from 'vant/lib/tabs';
import Api from '@/api';
import itemBank from '@/store/modules/item-bank-exercise';
import ItemBankPage from '@/containers/brush-exercise/index.vue';
import Directory from '@/containers/brush-exercise/directory/index.vue';
import Exam from '@/containers/brush-exercise/directory/components/exam.vue';
import Exercise from '@/containers/brush-exercise/directory/components/exercise.vue';
import Reviews from '@/containers/brush-exercise/review-list/index.vue';
import Feedback from '&/components/e-loading-state/e-loading-state.vue';

jest.mock('@/api', () => ({}));
jest.mock('@/mixins/aiAgent', () => ({}));
jest.mock('vant/es/toast', () => ({ loading: jest.fn(), clear: jest.fn() }));
jest.mock('vant/es/toast/style', () => ({}));
jest.mock('vant/es/dialog', () => ({ confirm: jest.fn() }));
jest.mock('vant/es/dialog/style', () => ({}));

const localVue = createLocalVue();
localVue.use(Vuex);
localVue.use(Tab);
localVue.use(Tabs);

const flush = () => new Promise(resolve => setImmediate(resolve));
const methodNames = [
  'getItemBankExercise', 'getItemBankModules', 'getBankReviews',
  'getItemBankAssessments', 'getMyItemBankAssessments',
  'getItemBankCategories', 'getMyItemBankCategories', 'joinItemBank',
];

let requests;
let store;
let wrappers;

beforeEach(() => {
  requests = {};
  wrappers = [];
  store = new Vuex.Store({
    state: { isLoading: true, goods: { show_question_bank_review: 1 }, user: {} },
    modules: { ItemBank: { ...itemBank, state: JSON.parse(JSON.stringify(itemBank.state)) } },
  });
  methodNames.forEach(name => {
    requests[name] = [];
    Api[name] = jest.fn(() => new Promise((resolve, reject) => {
      requests[name].push({ resolve, reject });
    }));
  });
});

afterEach(() => {
  wrappers.forEach(wrapper => wrapper.destroy());
  jest.restoreAllMocks();
});

function render(component, propsData = {}, query = {}) {
  const wrapper = mount(component, {
    localVue,
    sync: false,
    store,
    propsData,
    mocks: {
      $route: { params: { id: '15' }, query },
      $router: { push: jest.fn() },
      $t: key => key,
      $toast: jest.fn(),
    },
    stubs: {
      introduction: true,
      review: true,
      moreMask: { template: '<div><slot /></div>' },
      'e-loading': true,
      'e-panel': { template: '<div><slot /></div>' },
      'e-footer': { template: '<footer><slot /></footer>' },
      'van-list': { template: '<div class="test-van-list"><slot /></div>' },
      'exercise-section': { props: ['section'], template: '<div>{{ section.name }}</div>' },
    },
  });
  wrappers.push(wrapper);
  return wrapper;
}

function detail(isMember) {
  return { id: 15, isMember, cover: { large: '/cover.jpg' }, contract: { sign: 'no' } };
}

test('member detail becomes visible while modules and reviews wait; chapters still build and locate on first results', async () => {
  const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});
  const scrollTarget = jest.spyOn(window.HTMLElement.prototype, 'offsetTop', 'get').mockReturnValue(40);
  const page = render(ItemBankPage, {}, { categoryId: '9' });
  expect(Api.getItemBankExercise).toHaveBeenCalledWith({ query: { id: 15 } });
  expect(Api.getItemBankModules).toHaveBeenCalledWith({ query: { id: 15 } });
  expect(Api.getBankReviews).toHaveBeenCalledWith({ params: { targetId: 15, targetType: 'item_bank_exercise' } });
  expect(page.find(Feedback).props('status')).toBe('pending');

  requests.getItemBankExercise[0].resolve(detail(true));
  await flush();
  expect(page.find('.brush-exercise-cover').isVisible()).toBe(true);
  expect(page.find('e-loading-stub').attributes()).toHaveProperty('transparent');
  expect(Api.getItemBankExercise).toHaveBeenCalledTimes(2); // Existing member-page SDK lookup.
  const directory = page.find(Directory);
  expect(directory.find(Feedback).props('status')).toBe('pending');
  expect(directory.find(Exercise).exists()).toBe(false);
  expect(Api.getMyItemBankCategories).not.toHaveBeenCalled();

  requests.getItemBankModules[0].resolve([{ id: '2', type: 'chapter' }]);
  await flush();
  expect(directory.find(Exercise).exists()).toBe(true);
  expect(directory.find(Exercise).isVisible()).toBe(true);
  expect(directory.find(Exam).exists()).toBe(true);
  expect(directory.find(Exercise).find(Feedback).props('status')).toBe('pending');
  expect(Api.getMyItemBankCategories).toHaveBeenCalledTimes(1);
  expect(Api.getMyItemBankCategories).toHaveBeenCalledWith({ query: { exerciseId: 15, moduleId: 2 } });
  requests.getMyItemBankCategories[0].resolve([{ id: '9', parent_id: '0', name: '第一章' }]);
  await flush();
  expect(directory.text()).toContain('第一章');
  expect(scrollTo).toHaveBeenCalledWith({ top: 262, behavior: 'smooth' });
  expect(scrollTarget).toHaveBeenCalled();
  expect(Api.joinItemBank).not.toHaveBeenCalled();
});

test.each(['error', 'empty'])('the module shell shows %s without mounting or requesting a nonexistent module', async status => {
  jest.spyOn(console, 'log').mockImplementation(() => {});
  const directory = render(Directory, { exerciseId: 15 });
  const modules = store.dispatch('ItemBank/getDirectoryModules', 15);
  if (status === 'error') {
    const failure = new Error('Modules unavailable');
    const rejected = expect(modules).rejects.toBe(failure);
    requests.getItemBankModules[0].reject(failure);
    await rejected;
  } else {
    requests.getItemBankModules[0].resolve([]);
    await expect(modules).resolves.toEqual([]);
  }
  await flush();
  expect(store.state.ItemBank.readStates.modules.status).toBe(status);
  expect(directory.vm.modulesReadStatus).toBe(status);
  expect(directory.find(Feedback).props('status')).toBe(status);
  expect(directory.find(Exercise).exists()).toBe(false);
  expect(Api.getItemBankCategories).not.toHaveBeenCalled();
  expect(Api.getMyItemBankAssessments).not.toHaveBeenCalled();
});

test('guest exam paging retains existing rows and uses the original request offsets', async () => {
  const directory = render(Directory, { exerciseId: 15 });
  const modules = store.dispatch('ItemBank/getDirectoryModules', 15);
  requests.getItemBankModules[0].resolve([{ id: '2', type: 'assessment', title: '模拟卷' }]);
  await modules;
  await flush();
  expect(Api.getItemBankAssessments).toHaveBeenNthCalledWith(1, {
    query: { exerciseId: 15, moduleId: 2 }, params: { offset: 0, limit: 10 },
  });
  requests.getItemBankAssessments[0].resolve({ data: [{ assessment: { name: '试卷一' } }], paging: { total: 2 } });
  await flush();
  const exam = directory.find(Exam);
  exam.find('.test-van-list').vm.$emit('load');
  await new Promise(resolve => setTimeout(resolve, 320));
  expect(Api.getItemBankAssessments).toHaveBeenNthCalledWith(2, {
    query: { exerciseId: 15, moduleId: 2 }, params: { offset: 1, limit: 10 },
  });
  expect(exam.text()).toContain('试卷一');
  expect(exam.find(Feedback).props('status')).toBe('pending');
  requests.getItemBankAssessments[1].resolve({ data: [{ assessment: { name: '试卷二' } }], paging: { total: 2 } });
  await flush();
  expect(exam.text()).toContain('试卷一');
  expect(exam.text()).toContain('试卷二');
  expect(Api.getMyItemBankAssessments).not.toHaveBeenCalled();
});

test('an old review response cannot finish the active wait or replace visible review data', async () => {
  const reviews = render(Reviews, { type: 'item_bank_exercise', defaulValue: '暂无评价' });
  store.dispatch('ItemBank/getDataItemBankReviews', { targetId: 14, targetType: 'item_bank_exercise' });
  store.dispatch('ItemBank/getDataItemBankReviews', { targetId: 15, targetType: 'item_bank_exercise' });
  requests.getBankReviews[0].resolve({ data: [{ id: 1 }] });
  await flush();
  expect(reviews.find(Feedback).props('status')).toBe('pending');
  expect(reviews.find('review-stub').exists()).toBe(false);
  requests.getBankReviews[1].resolve({ data: [] });
  await flush();
  expect(store.state.ItemBank.readStates.reviews.status).toBe('empty');
  expect(reviews.vm.reviewsReadStatus).toBe('empty');
  expect(reviews.find(Feedback).props('status')).toBe('empty');
});

test('a late review response leaves the current reviews visible', async () => {
  const reviews = render(Reviews, { type: 'item_bank_exercise', defaulValue: '暂无评价' });
  store.dispatch('ItemBank/getDataItemBankReviews', { targetId: 14, targetType: 'item_bank_exercise' });
  store.dispatch('ItemBank/getDataItemBankReviews', { targetId: 15, targetType: 'item_bank_exercise' });
  const currentReviews = [{ id: 15 }];
  requests.getBankReviews[1].resolve({ data: currentReviews });
  await flush();
  expect(reviews.find('review-stub').exists()).toBe(true);

  requests.getBankReviews[0].resolve({ data: [{ id: 14 }] });
  await flush();
  expect(store.state.ItemBank.reviews).toBe(currentReviews);
  expect(reviews.find('review-stub').exists()).toBe(true);
  expect(reviews.vm.reviewsReadStatus).toBe('ready');
});

test('reopening the same bank retains the new detail and directory after earlier successful responses', async () => {
  const first = render(ItemBankPage);
  first.destroy();
  wrappers.splice(wrappers.indexOf(first), 1);
  const current = render(ItemBankPage);

  const currentDetail = detail(true);
  const currentModules = [{ id: '2', type: 'chapter' }];
  requests.getItemBankExercise[1].resolve(currentDetail);
  requests.getItemBankModules[1].resolve(currentModules);
  await flush();
  expect(current.find('.brush-exercise-cover').isVisible()).toBe(true);
  expect(current.find(Directory).vm.modulesReadStatus).toBe('ready');

  requests.getItemBankExercise[0].resolve(detail(true));
  requests.getItemBankModules[0].resolve([{ id: '2', type: 'chapter' }]);
  await flush();
  expect(store.state.ItemBank.ItemBankExercise).toBe(currentDetail);
  expect(store.state.ItemBank.ItemBankModules).toBe(currentModules);
  expect(current.find('.brush-exercise-cover').isVisible()).toBe(true);
  expect(current.find(Directory).vm.modulesReadStatus).toBe('ready');
  expect(Api.getMyItemBankCategories).toHaveBeenCalledTimes(1);
});

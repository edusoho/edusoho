/* eslint-env jest */

import { mount } from '@vue/test-utils';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';

describe('ELoadingState', () => {
  let wrapper;

  function renderState(propsData = {}) {
    wrapper = mount(ELoadingState, {
      propsData,
      mocks: {
        $t: key => (key === 'toast.loading' ? 'Loading…' : key),
      },
    });
    return wrapper;
  }

  afterEach(() => {
    wrapper.destroy();
  });

  test('shows only busy feedback while the request is pending', () => {
    const state = renderState({
      emptyText: 'No lessons',
      errorText: 'Could not load lessons',
      retryable: true,
    });

    expect(state.text()).toContain('Loading…');
    expect(state.find('[role="status"]').exists()).toBe(true);
    expect(state.find('[aria-busy="true"]').exists()).toBe(true);
    expect(state.find('[aria-hidden="true"]').exists()).toBe(true);
    expect(state.text()).not.toContain('No lessons');
    expect(state.text()).not.toContain('Could not load lessons');
    expect(state.find('button').exists()).toBe(false);
  });

  test('uses a region-specific pending label when supplied', () => {
    const state = renderState({ label: 'Loading lessons…' });

    expect(state.text()).toContain('Loading lessons…');
  });

  test('removes previous feedback when ready', async () => {
    const state = renderState({
      status: 'error',
      errorText: 'Could not load lessons',
      retryable: true,
    });

    expect(state.text()).toContain('Could not load lessons');

    state.setProps({ status: 'ready' });
    await state.vm.$nextTick();

    expect(state.find('[aria-busy="true"]').exists()).toBe(false);
    expect(state.find('button').exists()).toBe(false);
    expect(state.text()).toBe('');
  });

  test('updates the existing live region when loading starts from ready', async () => {
    const state = renderState({ status: 'ready', label: 'Loading lessons…' });
    const liveRegion = state.find('[role="status"]');

    expect(liveRegion.exists()).toBe(true);
    expect(liveRegion.text()).toBe('');

    state.setProps({ status: 'pending' });
    await state.vm.$nextTick();

    const pendingRegion = state.find('[role="status"]');
    expect(pendingRegion.element).toBe(liveRegion.element);
    expect(pendingRegion.text()).toBe('Loading lessons…');
  });

  test('emits a retry only when the user activates the retry button', () => {
    const state = renderState({
      status: 'error',
      errorText: 'Could not load lessons',
      retryable: true,
      retryText: 'Load lessons again',
    });

    expect(state.text()).toContain('Could not load lessons');
    expect(state.find('[aria-busy="true"]').exists()).toBe(false);
    expect(state.emitted().retry).toBeUndefined();

    const retry = state.find('button[type="button"]');
    expect(retry.text()).toBe('Load lessons again');
    retry.trigger('click');

    expect(state.emitted().retry).toEqual([[]]);
  });

  test('omits the retry action by default when loading fails', () => {
    const state = renderState({ status: 'error', errorText: 'Unavailable' });

    expect(state.text()).toBe('Unavailable');
    expect(state.find('button').exists()).toBe(false);
  });

  test('shows the empty message without a retry action', () => {
    const state = renderState({
      status: 'empty',
      emptyText: 'No lessons',
      errorText: 'Could not load lessons',
      retryable: true,
    });

    expect(state.text()).toBe('No lessons');
    expect(state.find('button').exists()).toBe(false);
  });
});

test('selects the compact action-error layout for a retry in the fixed footer', () => {
  const wrapper = mount(ELoadingState, {
    propsData: { layout: 'action', status: 'error', errorText: '加载失败', retryable: true },
  });
  expect(wrapper.classes()).toContain('e-loading-state--action-error');
  expect(wrapper.find('button').exists()).toBe(true);
  wrapper.destroy();
});

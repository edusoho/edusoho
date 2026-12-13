import Vue from 'vue';
import VueRouter from 'vue-router';
import { observeStartup } from '@/utils/startup-feedback';

Vue.use(VueRouter);

const page = { render: h => h('div', 'Page content') };
const turn = () => new Promise(resolve => setTimeout(resolve, 0));
let app;

function mount(routes) {
  document.body.innerHTML = '<p id="h5-startup-feedback" role="status">正在加载…</p><div id="app"></div>';
  const router = new VueRouter({ mode: 'abstract', routes });
  const feedback = observeStartup(router, document.getElementById('h5-startup-feedback'), '加载失败');
  app = new Vue({ router, render: h => h('router-view') }).$mount('#app');
  feedback.mounted();
  return { router, feedback };
}

afterEach(() => {
  if (app) app.$destroy();
  document.body.innerHTML = '';
  jest.restoreAllMocks();
});

test('keeps startup feedback through a guard and an async redirect target', async () => {
  let continueGuard;
  let resolvePage;
  const { router } = mount([
    { path: '/share', component: page, beforeEnter: (to, from, next) => { continueGuard = next; } },
    { path: '/target', component: () => new Promise(resolve => { resolvePage = resolve; }) },
  ]);

  router.push('/share', () => {}, () => {});
  expect(document.getElementById('h5-startup-feedback').textContent).toBe('正在加载…');
  continueGuard('/target');
  await turn();
  expect(document.getElementById('h5-startup-feedback').textContent).toBe('正在加载…');
  resolvePage(page);
  await turn();
  expect(document.getElementById('h5-startup-feedback')).toBeNull();
  expect(app.$el.textContent).toBe('Page content');
});

test('shows a route loading error without navigating or retrying', async () => {
  const loadPage = jest.fn(() => Promise.reject(new Error('chunk missing')));
  const log = jest.spyOn(console, 'error').mockImplementation(() => {});
  const warn = jest.spyOn(console, 'warn').mockImplementation(() => {});
  const { router } = mount([{ path: '/share', component: loadPage }]);
  router.push('/share', () => {}, () => {});
  await turn();
  expect(document.getElementById('h5-startup-feedback').textContent).toBe('加载失败');
  expect(router.currentRoute.path).toBe('/');
  expect(loadPage).toHaveBeenCalledTimes(1);
  expect(log).toHaveBeenCalled();
  warn.mockRestore();
  log.mockRestore();
});

test('keeps the waiting text when the original WAP flow is redirecting to the old site', () => {
  const { feedback } = mount([]);
  feedback.failed(false);
  expect(document.getElementById('h5-startup-feedback').textContent).toBe('正在加载…');
  feedback.failed(new Error('settings failed'));
  expect(document.getElementById('h5-startup-feedback').textContent).toBe('加载失败');
});

/* eslint-env jest */

jest.mock('@/store', () => ({
  state: {
    token: null,
    user: null,
  },
}));

jest.mock('@/lang', () => ({}));

jest.mock('@/api', () => ({
  getUserInfo: jest.fn(),
}));

jest.mock('@/utils/utils', () => ({
  GetUrlParam: jest.fn(() => null),
}));

const { handleWap } = require('@/handleSettings');

describe('marketing mall WeChat payment route', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.location.hash = '#/marketing/weixin_pay?payToken=payment-token&loginToken=login-token';
  });

  test('keeps the H5 payment bridge available for responsive schools', async () => {
    await expect(handleWap({ version: 0 })).resolves.toBe(true);
    expect(window.location.hash).toBe('#/marketing/weixin_pay?payToken=payment-token&loginToken=login-token');
  });
});

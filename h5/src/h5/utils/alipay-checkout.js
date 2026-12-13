export const isAlipayOrderReference = value =>
  typeof value === 'string' && /^[a-z0-9_-]{1,64}$/i.test(value);

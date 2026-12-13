import Api from '@/api';

export async function startWechatAlipayPayment(sn) {
  const payment = await Api.startAlipayPayment({ query: { sn }, data: { handoff: 'h5' } });
  if (payment.handoffUrl) {
    window.location.href = payment.handoffUrl;
    return;
  }
  if (payment.status === 'paid') {
    window.location.href = '/h5/index.html#/my/order';
    return;
  }
  throw new Error('订单当前无法付款，请返回订单列表查看。');
}

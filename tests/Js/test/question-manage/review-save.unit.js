const assert = require('chai').assert;
const fs = require('fs');
const vm = require('vm');
const JSDOM = require('jsdom').JSDOM;

describe('review submission', function() {
  const source = fs.readFileSync('app/Resources/static-src/app/js/answer-engine/review/review.vue', 'utf8');
  const script = source.match(/<script>([\s\S]*?)<\/script>/)[1]
    .replace(/^import .*$/mg, '').replace('export default', 'module.exports =');
  let page;

  afterEach(function() {
    page.window.close();
  });

  [['getReviewData', '/list'], ['getReviewDataAagin', '/next']].forEach(([action, destination]) => {
    it('retries a failed review and navigates to ' + destination + ' only on success', function() {
      page = new JSDOM('<input name="answer_engine_review_url" value="/save">' +
        '<input name="success_goto_url" value="/list"><input name="success_continue_goto_url" value="/next">',
      { url: 'https://example.test/', runScripts: 'outside-only' });
      page.window.eval(fs.readFileSync(require.resolve('jquery'), 'utf8'));
      const $ = page.window.jQuery;
      const calls = [];
      const location = { href: '/review' };
      const messages = [];
      $.ajaxTransport('+*', () => ({
        send(headers, complete) {
          calls.push(complete);
        },
        abort() {}
      }));
      const context = { $, module: {}, location, notify: (type, msg) => messages.push(msg), Translator: { trans: key => key } };
      vm.runInNewContext(script, context);
      const review = context.module.exports.methods;
      const report = { report_id: 8, comment: 'Good work' };
      review[action](report);
      review[action](report);
      assert.lengthOf(calls, 1);
      calls[0](403, 'Forbidden');
      assert.equal(location.href, '/review');
      assert.deepEqual(messages, ['testpaper_manage.review_save_failed']);
      review[action](report);
      calls[1](200, 'OK', { text: '{"id":8}' });
      assert.equal(location.href, destination);
    });
  });
});

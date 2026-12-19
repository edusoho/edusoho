const assert = require('chai').assert;
const fs = require('fs');
const vm = require('vm');
const JSDOM = require('jsdom').JSDOM;

describe('teacher result changes', function() {
  let page;
  let $;
  let context;
  let messages;
  let calls;

  function source(file) {
    return fs.readFileSync('app/Resources/static-src/' + file, 'utf8').replace(/^import .*$/mg, '');
  }

  beforeEach(function() {
    page = new JSDOM('<div class="js-comment-box"><span class="js-comment-content">old</span>' +
      '<button class="js-modify-btn"></button></div><div class="js-modify-comment-box hidden">' +
      '<textarea class="js-comment-textarea"></textarea><button class="js-save-btn"></button></div>' +
      '<input name="answer_record_id" class="js-answer-record-id" value="23">',
    { url: 'https://example.test/', runScripts: 'outside-only' });
    page.window.eval(fs.readFileSync(require.resolve('jquery'), 'utf8'));
    $ = page.window.jQuery;
    calls = [];
    messages = [];
    $.ajaxTransport('+*', () => ({
      send(headers, complete) {
        calls.push(complete);
      },
      abort() {}
    }));
    context = vm.createContext({ $, notify: (type, msg) => messages.push(msg), Translator: { trans: key => key } });
    vm.runInContext(source('app/common/review-save-error.js').replace('export function', 'function'), context);
    vm.runInContext(source('app/js/homework/result/index.js'), context);
    $('.js-modify-btn').trigger('click');
    $('.js-comment-textarea').val('new draft');
  });

  afterEach(function() {
    page.window.close();
  });

  [[0, 'comment_save_failed'], [401, 'edit_login_required'], [403, 'edit_forbidden'], [200, 'comment_save_failed']]
    .forEach(([status, key]) => {
      it('retains comments and permits retry after ' + status, function() {
        $('.js-save-btn').trigger('click');
        calls[0](status, status ? 'response' : 'timeout', { text: '{}' });
        assert.deepEqual(messages, ['testpaper_manage.' + key]);
        assert.isFalse($('.js-modify-comment-box').hasClass('hidden'));
        assert.equal($('.js-comment-textarea').val(), 'new draft');
        assert.equal($('.js-comment-content').text(), 'old');
        assert.isFalse($('.js-save-btn').prop('disabled'));
        $('.js-save-btn').trigger('click');
        calls[1](200, 'OK', { text: '{"id":8}' });
        assert.equal($('.js-comment-content').text(), 'new draft');
        assert.isTrue($('.js-modify-comment-box').hasClass('hidden'));
      });
    });

  it('applies corrections only on successful save and preserves unsaved comments', function() {
    const fill = source('common/vue/components/item-bank/item-engine-components/fill.vue');
    const save = fill.slice(fill.indexOf('    handleClickSave()'), fill.indexOf('    prepareTeacherAiAnalysis('));
    const pageScript = source('app/js/answer-engine/assessment-result/assessment-result.vue');
    const submit = pageScript.slice(pageScript.indexOf('      errorCorrection('), pageScript.indexOf('\n    }\n  }\n</script>'));
    const methods = vm.runInContext('({' + save + submit + '})', context);
    const state = {
      question: { item_id: 1 }, reportAnswer: { question_id: 2 },
      correctionAnwer: [1], correctionRequired: [0], isErrorCorrection: true,
      $emit: (name, params, complete) => methods.errorCorrection(params, complete)
    };
    methods.handleClickSave.call(state);
    calls[0](403, 'Forbidden');
    assert.isTrue(state.isErrorCorrection);
    assert.isFalse(state.savingCorrection);
    assert.deepEqual(state.correctionRequired, [0]);
    methods.handleClickSave.call(state);
    calls[1](200, 'OK', { text: 'false' });
    assert.isTrue(state.isErrorCorrection);
    assert.deepEqual(state.correctionRequired, [0]);
    assert.deepEqual(messages, ['testpaper_manage.edit_forbidden', 'testpaper_manage.correction_save_failed']);
    methods.handleClickSave.call(state);
    calls[2](200, 'OK', { text: 'true' });
    assert.isFalse(state.isErrorCorrection);
    assert.deepEqual(state.correctionRequired, [1]);
    assert.equal($('.js-comment-textarea').val(), 'new draft');
  });
});

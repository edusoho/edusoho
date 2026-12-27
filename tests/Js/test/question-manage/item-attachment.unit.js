const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const JSDOM = require('jsdom').JSDOM;
const { requestAttachment } = require('app/common/item-attachment');

describe('item attachment callbacks', function() {
  const previous = { $: global.$, app: global.app };
  let page;
  let calls;

  beforeEach(function() {
    page = new JSDOM('<head><meta name="csrf-token" content="fixture"></head><body>' +
      '<input name="delete-attachment-url" value="/delete">' +
      '<input name="preview-attachment-url" value="/preview">' +
      '<input name="download-attachment-url" value="/download">' +
      '<input name="answer_record_id" value="23">' +
      '<input name="questionBankId" value="56"></body>',
    { url: 'https://example.test/', runScripts: 'outside-only' });
    page.window.eval(fs.readFileSync(require.resolve('jquery'), 'utf8'));
    global.$ = page.window.jQuery;
    global.app = { cloudSdkBaseUri: '/sdk/', cloudDisableLogReport: true };
    calls = [];
    // Exercise actual jQuery serialization, JSON parsing and Deferred completion.
    $.ajaxTransport('+*', options => ({
      send(headers, complete) {
        calls.push({ options, headers, complete });
      },
      abort() {}
    }));
  });

  afterEach(function() {
    page.window.close();
    global.$ = previous.$;
    global.app = previous.app;
  });

  function callback(file, action) {
    const source = fs.readFileSync(path.join(process.cwd(), 'app/Resources/static-src/app/js', file), 'utf8');
    const name = action + 'AttachmentCallback';
    const method = source.match(new RegExp(name + '\\(\\) \\{[\\s\\S]*?\\n +\\}(?=,|\\s*\\n)'));
    assert.include(source, "import { requestAttachment } from 'app/common/item-attachment'");
    return vm.runInNewContext('({' + method[0] + '})', { $, requestAttachment })[name];
  }

  const pages = {
    'answer-engine/answer/answer.vue': 'answerRecordId=23',
    'answer-engine/assessment-result/assessment-result.vue': 'answerRecordId=23',
    'answer-engine/report/report.vue': 'answerRecordId=23',
    'answer-engine/review/review.vue': 'answerRecordId=23',
    'answer-engine/scene-report/scene-report.vue': 'answerSceneId=34',
    'assessment/show/show-assessment.vue': 'itemBankId=45',
    'question-bank/duplicative-questions/components/item.vue': 'bankId=56',
    'question-bank/update-duplicative-question/index.vue': 'bankId=67',
    'question-manage/form/item.vue': 'itemBankId=67',
    'question-manage/preview/item.vue': 'itemBankId=78',
    're-edit/import.vue': 'itemBankId=67'
  };

  ['preview', 'download', 'delete'].forEach(action => {
    Object.keys(pages).forEach(file => {
      if (action === 'delete' && !/^(answer-engine\/(answer|review|assessment-result|report)\/|question-manage\/form|question-bank\/update-|re-edit\/)/.test(file)) {
        return;
      }
      it(action + ' uses the current context of ' + file, async function() {
        const state = { fileId: '12', answerScene: { id: 34 }, assessment: { bank_id: 45 }, bank_id: '67', item: { bank_id: '78' } };
        const pending = callback(file, action).call(state);
        const call = calls[0];
        assert.equal(call.options.url, '/' + action);
        assert.equal(call.options.type, 'POST');
        assert.equal(call.headers['X-CSRF-Token'], 'fixture');
        assert.equal(call.options.data, 'id=12&' + pages[file]);
        const response = action === 'delete' ? { result: true } : action === 'preview' ? { result: true, data: { resNo: 'resource' } } : { result: true, url: '/stream' };
        call.complete(200, 'OK', { text: JSON.stringify(response) });
        const result = await pending;
        assert.strictEqual(state.fileId, 0);
        if (action === 'preview') {
          assert.deepEqual(result.data, {
            resNo: 'resource', sdkBaseUri: '/sdk/', disableDataUpload: true, disableSentry: true
          });
        } else {
          assert.deepEqual(result, response);
        }
      });
    });

    if (action !== 'delete') {
      it(action + ' sends only the signature of the selected course attachment', async function() {
        const state = { fileId: 12, assessment: { id: 0 }, previewAttachmentTokens: { 11: 'old', 12: 'selected' } };
        const pending = callback('assessment/show/show-assessment.vue', action).call(state);
        assert.strictEqual(calls[0].options.data, 'id=12&previewToken=selected');
        calls[0].complete(403, 'Forbidden', { text: '{}' });
        assert.isFalse((await pending).result);
        assert.strictEqual(state.fileId, 0);
      });
    }

    [401, 403, 429, 0, 200].forEach(status => {
      it(action + ' resolves and resets after ' + (status === 200 ? 'malformed JSON' : status), async function() {
        const state = { fileId: 12 };
        const pending = requestAttachment(state, action, { answerRecordId: 23 });
        calls[0].complete(status, status ? 'Response' : 'error', { text: status === 200 ? 'bad JSON' : '{}' });
        const result = await pending;
        assert.isFalse(result.result);
        assert.isNotEmpty(result.msg);
        assert.strictEqual(state.fileId, 0);
        assert.isEmpty(action === 'preview' ? result.data : result.url);
      });
    });
  });

  it('omits non-positive, invalid and unknown context fields', async function() {
    const state = { fileId: 12 };
    const pending = requestAttachment(state, 'download', {
      answerRecordId: 0, answerSceneId: -2, bankId: '4x', itemBankId: [], unrelated: 1
    });
    assert.strictEqual(calls[0].options.data, 'id=12');
    calls[0].complete(200, 'OK', { text: '{"result":false,"msg":"附件还未就绪"}' });
    assert.deepEqual(await pending, { result: false, msg: '附件还未就绪', url: '' });
  });

  it('does not send a request for an invalid file ID', async function() {
    const state = { fileId: '1.5' };
    const result = await requestAttachment(state, 'preview', {});
    assert.isFalse(result.result);
    assert.strictEqual(state.fileId, 0);
    assert.isEmpty(calls);
  });

  it('does not overwrite a more recent selection', async function() {
    const state = { fileId: 12 };
    const pending = requestAttachment(state, 'download', {});
    state.fileId = 13;
    calls[0].complete(200, 'OK', { text: '{"result":true,"url":"/old"}' });
    assert.isFalse((await pending).result);
    assert.strictEqual(state.fileId, 13);
  });

  ['preview', 'delete'].forEach(action => {
    [true, false].forEach(deleteFirst => {
      it('keeps delete results during ' + action + ', delete first: ' + deleteFirst, async function() {
        const state = { fileId: 12 };
        const remove = requestAttachment(state, 'delete', { answerRecordId: 23 });
        state.fileId = 13;
        const next = requestAttachment(state, action, { answerRecordId: 23 });
        const finishDelete = () => calls[0].complete(200, 'OK', { text: '{"result":true}' });
        const finishNext = () => calls[1].complete(200, 'OK', { text: '{"result":true,"data":{"resNo":"next"}}' });
        if (deleteFirst) {
          finishDelete();
          if (action === 'preview') {
            assert.strictEqual(state.fileId, 13);
          }
          finishNext();
        } else {
          finishNext();
          finishDelete();
        }
        assert.isTrue((await remove).result);
        assert.isTrue((await next).result);
        assert.strictEqual(state.fileId, 0);
      });
    });
  });
});

const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const JSDOM = require('jsdom').JSDOM;
const Vue = require('vue');

describe('question-manage/form/item save', function() {
  const source = fs.readFileSync(path.join(process.cwd(),
    'app/Resources/static-src/app/js/question-manage/form/item.vue'), 'utf8');
  const script = source.match(/<script>([\s\S]*?)<\/script>/)[1]
    .replace(/^import .*;\s*$/mg, '')
    .replace('export default', 'module.exports =');
  const loginScript = fs.readFileSync(path.join(process.cwd(),
    'app/Resources/static-src/common/ajaxError.js'), 'utf8')
    .replace(/export\s*\{([\s\S]*?)\};/, 'module.exports = {$1};');
  const failureMessage = '保存失败，请稍后重试';
  let page;

  function loadPage(mode = 'create') {
    const dom = new JSDOM('<!doctype html><html lang="zh_CN"><head>' +
      '<meta name="csrf-token" content="test-csrf">' +
      '<meta name="wechat_login_bind" content="0"></head><body>' +
      '<div id="login-modal" class="modal" data-url="/login/modal" style="display:none"></div>' +
      '<input name="mode"><input name="item"><input name="category" value="[]">' +
      '<input name="upload_accept" value="{}"><input name="type" value="single_choice">' +
      '<input name="check_duplicative_url" value="/questions/check">' +
      '<input name="create_url" value="/questions/create">' +
      '<input name="update_url" value="/questions/42/update">' +
      '</body></html>', {url: 'https://example.test/', runScripts: 'outside-only'});
    dom.window.eval(fs.readFileSync(require.resolve('jquery'), 'utf8'));
    const $ = dom.window.jQuery;
    $('[name=mode]').val(mode);
    $('[name=item]').val(JSON.stringify({id: 42, questions: []}));
    const requests = [];
    const messages = [];
    const globalErrors = [];
    const dialogs = [];
    const location = {href: '/questions/form'};
    // Only replace Bootstrap's visual plugin; execute the actual loginAgain helper.
    $.fn.modal = function(action) {
      return action === 'show' ? this.show() : this.hide();
    };
    // Keep jQuery's real Deferred, HTTP parsing and global event behavior;
    // replace only the external network transport.
    $.ajaxTransport('+*', function(options) {
      return {
        send(headers, complete) {
          requests.push({options, headers, complete});
        },
        abort() {}
      };
    });
    $(dom.window.document).ajaxError((event, xhr) => globalErrors.push(xhr.responseText));
    const loginModule = {exports: {}};
    vm.runInNewContext(loginScript, {module: loginModule, $, window: {location}});
    const module = {exports: {}};
    vm.runInNewContext(script, {
      module, $, document: dom.window.document, window: {location},
      app: {}, Promise, console, loginAgain: loginModule.exports.loginAgain,
      Translator: {trans: key => key === 'created.question.save.failed' ? failureMessage : key}
    });
    const component = new Vue(module.exports);
    component.$message = {error: message => messages.push(message)};
    component.$confirm = options => dialogs.push(options);
    page = {dom, component, requests, messages, globalErrors, dialogs, location};
    return page;
  }

  function inputData(isAgain = false) {
    return {
      isAgain,
      data: {
        id: 42,
        material: '',
        questions: [{stem: '<p>公式 x² + y²</p>', answer: ['A'], analysis: '保留解析'}]
      }
    };
  }

  function flush() {
    return new Promise(resolve => setImmediate(resolve));
  }

  function respond(request, body) {
    request.complete(200, 'OK', {text: JSON.stringify(body)}, 'Content-Type: application/json');
  }

  function fail(request, status) {
    request.complete(status, status ? 'Internal Server Error' : 'error', {
      text: status ? JSON.stringify({error: {code: 500, message:
        '/srv/private/vendor/formula.php <img src=x onerror=alert(1)>'}}) : ''
    }, 'Content-Type: application/json');
  }

  async function submit(data) {
    page.component.getData(data);
    await flush();
    respond(page.requests[0], false);
    await flush();
  }

  afterEach(function() {
    if (page) {
      page.component.$destroy();
      page.dom.window.close();
    }
  });

  ['create', 'edit'].forEach(mode => {
    [500, 0].forEach(status => {
      it(`${mode} recovers from save ${status || 'network'} failure and retries the unchanged question`, async function() {
        const {component, requests, messages, globalErrors, location} = loadPage(mode);
        const data = inputData();
        await submit(data);
        assert.equal(requests[1].options.url, mode === 'create' ? '/questions/create' : '/questions/42/update');
        assert.equal(requests[1].headers['X-CSRF-Token'], 'test-csrf');
        fail(requests[1], status);
        await flush();

        assert.isFalse(component.isDisable, 'the user can retry after a failed save');
        assert.deepEqual(messages, [failureMessage], 'one localized message without upstream content');
        assert.deepEqual(globalErrors, [], 'the global AJAX handler must not show a second message');
        assert.equal(location.href, '/questions/form');
        assert.deepEqual(data.data.questions, [{stem: '<p>公式 x² + y²</p>', answer: ['A'], analysis: '保留解析'}]);

        component.getData(data);
        await flush();
        respond(requests[2], false);
        await flush();
        assert.deepEqual(JSON.parse(requests[3].options.data).questions,
          [{stem: '<p>公式 x² + y²</p>', answer: ['A'], analysis: '保留解析'}]);
        respond(requests[3], {goto: '/questions'});
        await flush();
        assert.equal(location.href, '/questions');
        assert.lengthOf(messages, 1);
      });
    });
  });

  [500, 0].forEach(status => {
    it(`unlocks after duplicate-check ${status || 'network'} failure without saving`, async function() {
      const {component, requests, messages, globalErrors, dialogs} = loadPage();
      const data = inputData();
      component.getData(data);
      await flush();
      assert.equal(requests[0].headers['X-CSRF-Token'], 'test-csrf');
      fail(requests[0], status);
      await flush();

      assert.isFalse(component.isDisable);
      assert.deepEqual(messages, [failureMessage]);
      assert.deepEqual(globalErrors, []);
      assert.lengthOf(requests, 1);
      assert.lengthOf(dialogs, 0);
      component.getData(data);
      await flush();
      assert.lengthOf(requests, 2, 'a retry starts a fresh duplicate check');
    });
  });

  [
    {name: 'empty JSON', text: 'null', contentType: 'application/json'},
    {name: 'missing redirect', text: '{}', contentType: 'application/json'},
    {name: 'invalid redirect', text: '{"goto":42}', contentType: 'application/json'},
    {name: 'HTML page', text: '<html>Session expired</html>', contentType: 'text/html'}
  ].forEach(response => {
    it(`recovers when save returns HTTP 200 with ${response.name}`, async function() {
      const {component, requests, messages, location} = loadPage();
      await submit(inputData());
      assert.doesNotThrow(() => requests[1].complete(200, 'OK', {text: response.text},
        'Content-Type: ' + response.contentType));
      await flush();

      assert.isFalse(component.isDisable);
      assert.deepEqual(messages, [failureMessage]);
      assert.equal(location.href, '/questions/form');
    });
  });

  ['duplicate check', 'save'].forEach(stage => {
    [
      {name: 'HTTP 401', status: 401, text: '<html>Login required</html>', contentType: 'text/html'},
      {name: 'code 11', status: 400, text: '{"error":{"code":11}}', contentType: 'text/plain'},
      {name: 'code 4040101', status: 403, text: '{"error":{"code":4040101}}', contentType: 'application/json'},
      {name: 'code 4030102', status: 403, text: '{"error":{"code":4030102}}', contentType: 'application/json', redirect: true}
    ].forEach(response => {
      it(`restores login handling for ${stage} failure with ${response.name}`, async function() {
        const {component, requests, messages, globalErrors, location, dom} = loadPage('edit');
        const data = inputData();
        if (stage === 'save') {
          await submit(data);
        } else {
          component.getData(data);
          await flush();
        }
        const failedRequest = requests[requests.length - 1];
        failedRequest.complete(response.status, 'Login required', {text: response.text},
          'Content-Type: ' + response.contentType);
        await flush();

        assert.isFalse(component.isDisable);
        assert.deepEqual(messages, [], 'login handling replaces the generic save error');
        assert.deepEqual(globalErrors, [], 'only the form handles this failure');
        assert.deepEqual(data.data.questions,
          [{stem: '<p>公式 x² + y²</p>', answer: ['A'], analysis: '保留解析'}]);
        const modal = dom.window.document.getElementById('login-modal');
        if (response.redirect) {
          assert.equal(location.href, '/login');
          assert.equal(requests[requests.length - 1], failedRequest);
          assert.equal(modal.style.display, 'none');
        } else {
          assert.equal(location.href, '/questions/form');
          assert.notEqual(modal.style.display, 'none');
          const loginRequest = requests[requests.length - 1];
          assert.equal(loginRequest.options.url, '/login/modal');
          assert.equal(loginRequest.options.type, 'GET');
          loginRequest.complete(200, 'OK', {text: '<form id="login-form"></form>'},
            'Content-Type: text/html');
          assert.isNotNull(modal.querySelector('#login-form'));
        }
      });
    });

    it(`keeps the WeChat login redirect for ${stage} HTTP 401`, async function() {
      const {component, requests, messages, location, dom} = loadPage();
      dom.window.document.querySelector('meta[name=wechat_login_bind]').content = '1';
      if (stage === 'save') {
        await submit(inputData());
      } else {
        component.getData(inputData());
        await flush();
      }
      requests[requests.length - 1].complete(401, 'Unauthorized', {text: ''});
      await flush();
      assert.equal(location.href, '/login');
      assert.isFalse(component.isDisable);
      assert.deepEqual(messages, []);
    });

    it(`shows one safe error for a non-JSON ${stage} server failure`, async function() {
      const {component, requests, messages, globalErrors} = loadPage();
      if (stage === 'save') {
        await submit(inputData());
      } else {
        component.getData(inputData());
        await flush();
      }
      requests[requests.length - 1].complete(500, 'Server error', {
        text: '<html>/private/path <script>alert(1)</script></html>'
      }, 'Content-Type: text/html');
      await flush();
      assert.isFalse(component.isDisable);
      assert.deepEqual(messages, [failureMessage]);
      assert.deepEqual(globalErrors, []);
    });
  });

  it('ignores repeated submit events while checking or saving', async function() {
    const {component, requests, location} = loadPage();
    const data = inputData(true);
    component.getData(data);
    component.getData(data);
    await flush();
    assert.lengthOf(requests, 1, 'only one duplicate check starts');
    respond(requests[0], false);
    await flush();
    component.getData(data);
    await flush();
    assert.lengthOf(requests, 2, 'only one save starts');
    assert.equal(JSON.parse(requests[1].options.data).submission, 'continue');
    respond(requests[1], {goto: '/questions/create'});
    await flush();
    assert.equal(location.href, '/questions/create');
    assert.isTrue(component.isDisable, 'keep submission locked until navigation completes');
  });

  it('returns to editing without saving when the duplicate dialog chooses continue editing', async function() {
    const {component, requests, dialogs, messages} = loadPage();
    component.getData(inputData());
    await flush();
    respond(requests[0], true);
    await flush();
    assert.lengthOf(dialogs, 1);
    assert.isTrue(component.isDisable);
    component.getData(inputData());
    await flush();
    assert.lengthOf(requests, 1, 'the open dialog keeps submission locked');
    dialogs[0].onOk();
    assert.isFalse(component.isDisable);
    assert.lengthOf(requests, 1);
    assert.lengthOf(messages, 0);
  });

  it('saves after the duplicate dialog chooses direct creation and handles failure once', async function() {
    const {component, requests, dialogs, messages, globalErrors} = loadPage();
    component.getData(inputData());
    await flush();
    respond(requests[0], true);
    await flush();
    dialogs[0].onCancel();
    assert.lengthOf(requests, 2);
    fail(requests[1], 500);
    await flush();
    assert.isFalse(component.isDisable);
    assert.deepEqual(messages, [failureMessage]);
    assert.deepEqual(globalErrors, []);
  });
});

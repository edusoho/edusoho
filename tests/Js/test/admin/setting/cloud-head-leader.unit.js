const assert = require('chai').assert;
const sinon = require('sinon');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const JSDOM = require('jsdom').JSDOM;

describe('admin/setting/cloud head leader upload', function() {
  const source = fs.readFileSync(path.join(process.cwd(),
    'src/Topxia/AdminBundle/Resources/public/js/controller/setting/cloud.js'), 'utf8');
  let page;

  function loadPage(hasHeadLeader, hasUploader = true) {
    const dom = new JSDOM(`<!doctype html><html lang="zh_CN"><body>
      <form id="cloud-setting-form"></form>
      ${hasUploader ? `<div id="upload-panel">
        <div class="head-leader-edit" ${hasHeadLeader ? '' : 'style="display:none"'}>
          <span data-role="placeholder">original.mp4</span>
          <button type="button" class="edit-btn">Edit</button>
          <div data-role="waiting-tip" style="display:none">Converting</div>
        </div>
        <div class="file-chooser-main" ${hasHeadLeader ? 'style="display:none"' : ''}>
          <div id="balloon-uploader" data-init-url="/uploader/v2/init?uploaderToken=test"
            data-finish-url="/uploader/v2/finished?uploaderToken=test"
            data-accept='{"extensions":["mp4","avi"],"mimeTypes":["video/mp4"]}'
            data-file-single-size-limit="10485760"></div>
        </div>
      </div>` : ''}
      <div id="other-upload"><span data-role="placeholder">unrelated.mp4</span></div>
    </body></html>`);
    const $ = require('jquery')(dom.window);
    // jsdom has no layout; use display styles to model the page's hidden ancestors.
    $.expr.pseudos.hidden = element => $(element).parents().addBack().filter(function() {
      return $(this).css('display') === 'none';
    }).length > 0;
    $.fn.popover = function() { return this; };
    const notify = {danger: sinon.spy(), success: sinon.spy()};
    const instances = [];
    const modules = [];
    function UploaderSDK(options) {
      this.options = options;
      this.handlers = {};
      this.reset = sinon.spy();
      instances.push(this);
    }
    UploaderSDK.prototype.on = function(event, handler) {
      (this.handlers[event] || (this.handlers[event] = [])).push(handler);
      return this;
    };
    UploaderSDK.prototype.emit = function(event, ...args) {
      (this.handlers[event] || []).forEach(handler => handler(...args));
    };
    function Validator() {}
    Validator.addRule = function() {};
    Validator.prototype.addItem = function() {};
    const exports = {};
    vm.runInNewContext(source, {
      $, window: dom.window, document: dom.window.document, UploaderSDK,
      app: {cloudSdkBaseUri: 'configured-sdk.example', cloudDisableLogReport: true},
      Translator: {trans: key => key},
      define: factory => factory(name => {
        modules.push(name);
        switch (name) {
        case 'echarts':
        case 'new-uploader': return {};
        case 'common/bootstrap-notify': return notify;
        case 'upload': return function() {};
        case 'bootstrap.validator': return Validator;
        case 'common/validator-rules': return {inject: function() {}};
        default: throw new Error('Unexpected dependency: ' + name);
        }
      }, exports, {})
    });
    exports.run();
    page = {$, dom, notify, instances, modules};
    return page;
  }

  afterEach(function() {
    if (page) {
      page.dom.window.close();
    }
  });

  it('uses the configured SDK with a single video, 10 MB and the original transcode quality', function() {
    const {$, instances, modules} = loadPage(false);
    assert.include(modules, 'new-uploader');
    assert.lengthOf(instances, 1);
    const options = instances[0].options;
    assert.equal(options.id, 'balloon-uploader');
    assert.equal(options.initUrl, '/uploader/v2/init?uploaderToken=test');
    assert.equal(options.finishUrl, '/uploader/v2/finished?uploaderToken=test');
    assert.equal(options.sdkBaseUri, 'configured-sdk.example');
    assert.isTrue(options.disableDataUpload);
    assert.isTrue(options.disableSentry);
    assert.equal(options.ui, 'single');
    assert.isFalse(options.multiple);
    assert.equal(options.fileNumLimit, 1);
    assert.equal(options.fileSingleSizeLimit, 10 * 1024 * 1024);
    assert.deepEqual(options.accept, $('#balloon-uploader').data('accept'));
    assert.deepEqual(options.process.video, {videoQuality: 'normal', audioQuality: 'normal'});
    assert.isTrue(options.responseError);
  });

  it('waits for the existing head leader to be edited before initializing once', function() {
    const {$, instances} = loadPage(true);
    assert.lengthOf(instances, 0);
    $('#upload-panel .edit-btn').trigger('click');
    assert.lengthOf(instances, 1);
    assert.isFalse($('#balloon-uploader').is(':hidden'));
    $('#upload-panel .edit-btn').trigger('click');
    assert.lengthOf(instances, 1);
    assert.lengthOf(instances[0].handlers['file.finish'], 1);
  });

  it('shows the completed filename as text and restores the conversion notice', function() {
    const {$, instances} = loadPage(true);
    $('#upload-panel .edit-btn').trigger('click');
    const name = '<img src=x onerror=alert(1)>.mp4';
    instances[0].emit('file.finish', {name});
    assert.equal($('#upload-panel [data-role=placeholder]').text(), name);
    assert.lengthOf($('#upload-panel [data-role=placeholder] img'), 0);
    assert.isTrue($('#upload-panel .file-chooser-main').is(':hidden'));
    assert.isFalse($('#upload-panel .head-leader-edit').is(':hidden'));
    assert.isFalse($('#upload-panel [data-role=waiting-tip]').is(':hidden'));
    assert.equal($('#other-upload [data-role=placeholder]').text(), 'unrelated.mp4');
  });

  it('resets the single-file queue for successive replacements without recreating the SDK', function() {
    const {$, instances} = loadPage(false);
    const sdk = instances[0];
    ['first.mp4', 'second.mp4', 'third.mp4'].forEach(name => {
      sdk.emit('file.finish', {name});
      assert.equal($('#upload-panel [data-role=placeholder]').text(), name);
      $('#upload-panel .edit-btn').trigger('click');
      assert.isFalse($('#balloon-uploader').is(':hidden'));
    });
    assert.equal(sdk.reset.callCount, 3);
    assert.lengthOf(instances, 1);
    assert.lengthOf(sdk.handlers['file.finish'], 1);
  });

  ['F_EXCEED_SIZE', 'Q_TYPE_DENIED', 'EXCEPTION'].forEach(code => {
    it('keeps the chooser available after SDK file error ' + code, function() {
      const {$, instances, notify} = loadPage(true);
      $('#upload-panel .edit-btn').trigger('click');
      instances[0].emit('file.error', {name: 'failed.mp4'}, {error: code, message: 'Upload failed'});
      assert.isTrue(notify.danger.calledOnceWithExactly('Upload failed'));
      assert.isFalse($('#balloon-uploader').is(':hidden'));
      assert.isTrue($('#upload-panel .head-leader-edit').is(':hidden'));
      assert.equal($('#upload-panel [data-role=placeholder]').text(), 'original.mp4');
      instances[0].emit('file.finish', {name: 'retry.mp4'});
      assert.equal($('#upload-panel [data-role=placeholder]').text(), 'retry.mp4');
    });
  });

  it('handles SDK UI errors and supplies a fallback message', function() {
    const {instances, notify} = loadPage(false);
    instances[0].emit('error', {message: 'Cannot upload'});
    instances[0].emit('error');
    assert.isTrue(notify.danger.calledWithExactly('Cannot upload'));
    assert.isTrue(notify.danger.calledWithExactly('uploader.status.error'));
  });

  it('does not initialize an uploader on other cloud setting pages', function() {
    const {instances} = loadPage(false, false);
    assert.lengthOf(instances, 0);
  });
});

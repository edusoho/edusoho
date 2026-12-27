import fs from 'fs';
import path from 'path';
import vm from 'vm';
import { assert } from 'chai';

describe('item-engine essay.vue mounted script loading', function() {
  function loadEssayComponent(loadScriptSpy) {
    const source = fs.readFileSync(
      path.join(
        process.cwd(),
        'app/Resources/static-src/common/vue/components/item-bank/item-engine-components/essay.vue'
      ),
      'utf8'
    );
    const script = source
      .match(/<script>([\s\S]*?)<\/script>/)[1]
      .replace(/^import .*;\s*$/gm, '')
      .replace('export default', 'module.exports =');

    const sandbox = {
      module: { exports: {} },
      loadScript: loadScriptSpy,
      answerModel: {},
      attachmentUpload: {},
      attachmentPreview: {},
      debounce: fn => fn,
      Locale: {},
      handleClickImage: () => {},
      window: { CKEDITOR: { replace: () => ({ setData: () => {}, on: () => {} }) } },
      console
    };

    vm.runInNewContext(script, sandbox);
    return sandbox.module.exports;
  }

  ['preview', 'report', 'analysis', 'review'].forEach(function(mode) {
    it(`does not load jQuery or CKEditor in ${mode} mode`, function() {
      const loadedUrls = [];
      const component = loadEssayComponent((url, cb) => {
        loadedUrls.push(url);
        cb && cb(null);
      });

      let initCalled = false;
      component.mounted.call({
        mode,
        showCKEditorData: {
          jqueryPath: '/static-dist/libs/jquery/dist/jquery.min.js',
          publicPath: '/static-dist/libs/es-ckeditor/ckeditor.js'
        },
        $nextTick: fn => fn(),
        initEssayAnswer: () => {
          initCalled = true;
        }
      });

      assert.deepEqual(loadedUrls, []);
      assert.isFalse(initCalled);
    });
  });

  it('loads jQuery then CKEditor and initializes answer editor in do mode', function() {
    const loadedUrls = [];
    const component = loadEssayComponent((url, cb) => {
      loadedUrls.push(url);
      cb && cb(null);
    });

    let initCalled = false;
    component.mounted.call({
      mode: 'do',
      showCKEditorData: {
        jqueryPath: '/static-dist/libs/jquery/dist/jquery.min.js',
        publicPath: '/static-dist/libs/es-ckeditor/ckeditor.js'
      },
      $nextTick: fn => fn(),
      initEssayAnswer: () => {
        initCalled = true;
      }
    });

    assert.deepEqual(loadedUrls, [
      '/static-dist/libs/jquery/dist/jquery.min.js',
      '/static-dist/libs/es-ckeditor/ckeditor.js'
    ]);
    assert.isTrue(initCalled);
  });
});

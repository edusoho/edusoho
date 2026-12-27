import fs from 'fs';
import path from 'path';
import vm from 'vm';
import { assert } from 'chai';
import {
  DEFAULT_CKEDITOR_DATA,
  mergeCKEditorData
} from 'common/vue/components/item-bank/ckeditor-config';

describe('item-bank ckeditor-config', function() {
  it('defaults to self-hosted local jquery and ckeditor paths', function() {
    const config = mergeCKEditorData();

    assert.deepEqual(config, {
      publicPath: '/static-dist/libs/es-ckeditor/ckeditor.js',
      fileSingleSizeLimit: 10,
      filebrowserImageUploadUrl: '',
      filebrowserImageDownloadUrl: '',
      language: 'zh-cn',
      jqueryPath: '/static-dist/libs/jquery/dist/jquery.min.js'
    });
    assert.notInclude(config.jqueryPath, 'bootcss');
    assert.notInclude(config.publicPath, 'undefined');
  });

  it('ignores undefined, null, and empty string overrides for paths', function() {
    const config = mergeCKEditorData({
      publicPath: undefined,
      jqueryPath: '',
      filebrowserImageUploadUrl: null,
      language: 'en'
    });

    assert.equal(config.publicPath, '/static-dist/libs/es-ckeditor/ckeditor.js');
    assert.equal(config.jqueryPath, '/static-dist/libs/jquery/dist/jquery.min.js');
    assert.equal(config.filebrowserImageUploadUrl, '');
    assert.equal(config.language, 'en');
  });

  it('does not mutate DEFAULT_CKEDITOR_DATA across calls', function() {
    const first = mergeCKEditorData({
      jqueryPath: 'https://cdn.example.test/jquery.min.js',
      publicPath: 'https://cdn.example.test/ckeditor.js'
    });
    const second = mergeCKEditorData({});

    assert.equal(first.jqueryPath, 'https://cdn.example.test/jquery.min.js');
    assert.equal(second.jqueryPath, '/static-dist/libs/jquery/dist/jquery.min.js');
    assert.equal(DEFAULT_CKEDITOR_DATA.jqueryPath, '/static-dist/libs/jquery/dist/jquery.min.js');
  });

  [
    'app/Resources/static-src/common/vue/components/item-bank/item-preview.vue',
    'app/Resources/static-src/common/vue/components/item-bank/item-engine.vue',
    'app/Resources/static-src/common/vue/components/item-bank/item-manage.vue',
    'app/Resources/static-src/common/vue/components/item-bank/item-import.vue'
  ].forEach(function(relativePath) {
    it(`uses mergeCKEditorData cleanly in ${path.basename(relativePath)}`, function() {
      const source = fs.readFileSync(path.join(process.cwd(), relativePath), 'utf8');
      assert.notInclude(source, 'bootcss');
      assert.notInclude(source, 'process.env.BASE_URL');
      assert.include(source, 'mergeCKEditorData');

      const script = source
        .match(/<script>([\s\S]*?)<\/script>/)[1]
        .replace(/^import[\s\S]*?;\s*$/gm, '')
        .replace(/const clockIcon = `[\s\S]*?`;\s*/m, 'const clockIcon = "";\n')
        .replace('export default', 'module.exports =');

      const sandbox = {
        module: { exports: {} },
        mergeCKEditorData,
        Locale: {},
        Emitter: {},
        MathEditor: function() {},
        judgeType: {},
        singleChoice: {},
        choice: {},
        essay: {},
        essayType: {},
        fill: {},
        fillType: {},
        materialTitle: {},
        materialAnalysis: {},
        materialType: {},
        card: {},
        sectionTitle: {},
        review: {},
        result: {},
        countDown: {},
        answerModel: {},
        importData: {},
        importList: {},
        itemFooter: {},
        itemManage: {},
        timeStampFormatTime: () => '',
        isMobileDevice: () => false,
        getCountDown: () => ({}),
        console
      };

      vm.runInNewContext(script, sandbox);
      const component = sandbox.module.exports;
      assert.isFunction(component.computed.CKEditorData);

      const fallback = component.computed.CKEditorData.call({ showCKEditorData: {} });
      assert.equal(fallback.jqueryPath, '/static-dist/libs/jquery/dist/jquery.min.js');
      assert.equal(fallback.publicPath, '/static-dist/libs/es-ckeditor/ckeditor.js');

      const undefinedOverrides = component.computed.CKEditorData.call({
        showCKEditorData: { jqueryPath: undefined, publicPath: undefined }
      });
      assert.equal(undefinedOverrides.jqueryPath, '/static-dist/libs/jquery/dist/jquery.min.js');
      assert.equal(undefinedOverrides.publicPath, '/static-dist/libs/es-ckeditor/ckeditor.js');

      const custom = component.computed.CKEditorData.call({
        showCKEditorData: { jqueryPath: '/custom/jquery.js', publicPath: '/custom/ckeditor.js' }
      });
      assert.equal(custom.jqueryPath, '/custom/jquery.js');
      assert.equal(custom.publicPath, '/custom/ckeditor.js');
    });
  });
});

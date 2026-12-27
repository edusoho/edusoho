import fs from 'fs';
import path from 'path';
import vm from 'vm';
import { JSDOM } from 'jsdom';
import { assert } from 'chai';

describe('preview, result, and analysis showCKEditorData propagation', function() {
  function readRepoFile(relativePath) {
    return fs.readFileSync(path.join(process.cwd(), relativePath), 'utf8');
  }

  function evalVueScript(relativePath, extraGlobals = {}) {
    const source = readRepoFile(relativePath);
    const template = source.match(/<template>([\s\S]*?)<\/template>/)[1];
    const script = source
      .match(/<script>([\s\S]*?)<\/script>/)[1]
      .replace(/^import .*;\s*$/gm, '')
      .replace('export default', 'module.exports =');

    const sandbox = Object.assign(
      {
        module: { exports: {} },
        requestAttachment: () => Promise.resolve(),
        itemReport: {},
        itemEngine: {},
        console
      },
      extraGlobals
    );
    vm.runInNewContext(script, sandbox);
    return { template, component: sandbox.module.exports };
  }

  [
    'app/Resources/views/question-manage/preview-modal.html.twig',
    'app/Resources/views/question-manage/preview.html.twig',
    'app/Resources/views/question-manage/duplicative-questions.html.twig'
  ].forEach(function(templatePath) {
    it(`${templatePath} renders ckeditor_path and jquery_path hidden inputs`, function() {
      const twig = readRepoFile(templatePath);
      assert.include(twig, 'name="ckeditor_path"');
      assert.include(twig, "asset('static-dist/libs/es-ckeditor/ckeditor.js')");
      assert.include(twig, 'name="jquery_path"');
      assert.include(twig, "asset('static-dist/libs/jquery/dist/jquery.min.js')");
    });
  });

  [
    {
      file: 'app/Resources/static-src/app/js/question-manage/preview/item.vue',
      childTag: '<item-preview',
      extraHtml: '<input type="hidden" name="item" value="{}">'
    },
    {
      file: 'app/Resources/static-src/app/js/question-bank/duplicative-questions/components/item.vue',
      childTag: '<item-preview',
      extraHtml: ''
    }
  ].forEach(function(entry) {
    it(`${entry.file} reads local paths and passes showCKEditorData to ${entry.childTag}`, function() {
      const dom = new JSDOM(
        `<!doctype html><html lang="zh_CN"><body>
          ${entry.extraHtml}
          <input type="hidden" name="show_attachment" value="0">
          <input type="hidden" name="cdn_host" value="service-cdn.qiqiuyun.net">
          <input type="hidden" name="question_bank_attachment_setting" value='{"enable":"0"}'>
          <input type="hidden" name="ckeditor_path" value="/static-dist/libs/es-ckeditor/ckeditor.js">
          <input type="hidden" name="jquery_path" value="/static-dist/libs/jquery/dist/jquery.min.js">
        </body></html>`,
        { url: 'https://example.test/', runScripts: 'outside-only' }
      );
      dom.window.eval(fs.readFileSync(require.resolve('jquery'), 'utf8'));

      const { template, component } = evalVueScript(entry.file, {
        $: dom.window.jQuery,
        document: dom.window.document
      });

      assert.include(template, ':showCKEditorData="showCKEditorData"');
      const data = component.data();
      assert.deepEqual(data.showCKEditorData, {
        publicPath: '/static-dist/libs/es-ckeditor/ckeditor.js',
        language: 'zh-cn',
        jqueryPath: '/static-dist/libs/jquery/dist/jquery.min.js'
      });

      dom.window.close();
    });
  });

  it('assessment-result.vue accepts and forwards showCKEditorData to <item-report>', function() {
    const { template, component } = evalVueScript(
      'app/Resources/static-src/common/vue/components/item-bank/assessment-result.vue'
    );
    assert.include(template, ':showCKEditorData="showCKEditorData"');
    assert.isObject(component.props.showCKEditorData);
    assert.deepEqual(component.props.showCKEditorData.default(), {});
  });

  it('scene-report wrapper and container forward showCKEditorData to <item-engine>', function() {
    const container = evalVueScript(
      'app/Resources/static-src/app/js/answer-engine/scene-report/scene-report.vue'
    );
    assert.include(container.template, ':showCKEditorData="showCKEditorData"');

    const wrapper = evalVueScript(
      'app/Resources/static-src/common/vue/components/item-bank/scene-report.vue'
    );
    assert.include(wrapper.template, ':showCKEditorData="showCKEditorData"');
    assert.isObject(wrapper.component.props.showCKEditorData);
    assert.deepEqual(wrapper.component.props.showCKEditorData.default(), {});
  });
});

import fs from 'fs';
import path from 'path';
import { assert } from 'chai';
import { init } from 'test/util/init';
import { parseFillAnswers, formatFillStem } from 'common/vue/components/item-bank/fill-answer';

// 题干里的 [[答案]] 由 ckeditor questionblank 插件维护：回显靠 upcast 正则，
// 答案编辑靠弹窗。三份拷贝（static-dist 为线上实际加载）必须保持一致。
const pluginRoots = [
  'web/static-dist/libs/es-ckeditor/plugins/questionblank',
  'web/assets/libs/ckeditor/4.6.7/plugins/questionblank'
];

const readPluginSource = function(root) {
  return fs.readFileSync(path.join(process.cwd(), root, 'plugin.js'), 'utf8');
};

const readDialogSource = function(root) {
  return fs.readFileSync(path.join(process.cwd(), root, 'dialogs/questionblank.js'), 'utf8');
};

const readUpcastRegex = function(root) {
  const matched = readPluginSource(root).match(
    /var questionblankReplaceRegex = \/(.+)\/g;/
  );

  assert.isNotNull(matched, 'upcast regex not found in ' + root + '/plugin.js');

  return matched[1];
};

const loadDialog = function(root) {
  const dialogPath = path.join(
    process.cwd(),
    root,
    'dialogs/questionblank.js'
  );
  let factory = null;

  global.CKEDITOR = {
    dialog: {
      add: function(name, definition) {
        factory = definition;
      }
    },
    dom: {
      element: function(element) {
        this.$ = element;
      }
    }
  };

  delete require.cache[require.resolve(dialogPath)];
  require(dialogPath);

  const editor = {
    lang: {
      questionblank: {
        title: '设置填空',
        addBtnText: '添加',
        deleteBtnText: '删',
        tip: ''
      },
      common: { generalTab: '通用' }
    }
  };

  const dialog = { addFocusable: function() {} };
  const definition = factory(editor);
  const blankElement = definition.contents[0].elements[0];
  blankElement.onLoad({ sender: dialog });

  return blankElement;
};

pluginRoots.forEach(function(root) {
  describe('questionblank dialog answer round trip (' + root + ')', function() {
    let blankElement = null;

    beforeEach(function() {
      init('<div id="qb-dialog-body"></div>');
      blankElement = loadDialog(root);
    });

    const setupBlanks = function(name) {
      const context = { domId: 'qb-dialog-body' };
      blankElement.setup.call(context, { data: { name: name } });

      return context;
    };

    const commitBlanks = function(context) {
      const committed = {};
      blankElement.commit.call(context, {
        setData: function(key, value) {
          committed[key] = value;
        }
      });

      return committed.name;
    };

    it('keeps answers containing quotes and tags', function() {
      const answer = '["<body>"]';
      const context = setupBlanks(answer);

      const $container = $('#qb-dialog-body');
      const $inputs = $container.find('.qb-input');

      assert.equal($inputs.length, 1);
      assert.equal($inputs.val(), answer);
      assert.notInclude($container.text(), 'qb-input');
      assert.equal(commitBlanks(context), answer);
    });

    it('keeps answers containing angle brackets', function() {
      const answer = '<p>段落</p>';
      const context = setupBlanks(answer);

      assert.equal($('#qb-dialog-body .qb-input').val(), answer);
      assert.equal(commitBlanks(context), answer);
    });

    it('keeps every answer of a blank separated by pipe', function() {
      const answer = 'a|b';
      const context = setupBlanks(answer);

      const $inputs = $('#qb-dialog-body .qb-input');
      assert.equal($inputs.length, 2);
      assert.deepEqual(
        $inputs
          .map(function() {
            return $(this).val();
          })
          .get(),
        ['a', 'b']
      );
      assert.equal(commitBlanks(context), answer);
    });
  });
});

describe('questionblank upcast regex', function() {
  it('matches the same blanks as the answer parser', function() {
    const regex = new RegExp(readUpcastRegex(pluginRoots[0]), 'g');
    const stems = [
      '测试[[a]][[["x"]]]',
      '今年是[[2014|马]]年',
      '[[a[b]c]] 与 [[x]]'
    ];

    stems.forEach(function(stem) {
      const blanks = stem.match(regex) || [];
      const answers = parseFillAnswers(stem);

      assert.equal(blanks.length, answers.length, stem);
      blanks.forEach(function(blank, index) {
        assert.equal(blank.slice(2, -2), answers[index], stem);
      });
    });
  });

  it('keeps every ckeditor copy in sync', function() {
    pluginRoots.forEach(function(root) {
      assert.equal(readUpcastRegex(root), readUpcastRegex(pluginRoots[0]), root);
      assert.include(readDialogSource(root), 'escapeAttr(value)', root);
    });
  });
});

describe('fill stem display', function() {
  it('replaces every blank with a number and keeps nested brackets in one piece', function() {
    assert.equal(
      formatFillStem('测试[[<head>]][[["&lt;body&gt;"]]]'),
      '测试<span class="ibs-stem-fill-blank">(1)</span><span class="ibs-stem-fill-blank">(2)</span>'
    );
  });

  it('keeps [[...]] inside tag attributes untouched', function() {
    assert.equal(
      formatFillStem('<p data-x="[[a]]">[[b]]</p>'),
      '<p data-x="[[a]]"><span class="ibs-stem-fill-blank">(1)</span></p>'
    );
  });

  it('treats empty placeholders as blanks too', function() {
    assert.equal(
      formatFillStem('A[[]]B[[x]]'),
      'A<span class="ibs-stem-fill-blank">(1)</span>B<span class="ibs-stem-fill-blank">(2)</span>'
    );
  });

  it('leaves stems without blanks unchanged', function() {
    assert.equal(formatFillStem('普通题干'), '普通题干');
  });
});

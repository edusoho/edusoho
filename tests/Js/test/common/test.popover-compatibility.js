const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const babel = require('@babel/core');
const sinon = require('sinon');
const { JSDOM } = require('jsdom');

describe('main-site popover compatibility', function() {
  let dom, window, $, defaults, sandbox;

  function loadModule(file) {
    const source = babel.transformFileSync(file, {
      babelrc: false, configFile: false,
      plugins: ['@babel/plugin-transform-modules-commonjs']
    }).code;
    const exports = {};
    const requireLocal = name => {
      if (name === 'common/utils') return {Browser: {}, isLogin: () => true};
      return loadModule(path.resolve(path.dirname(file), name));
    };
    window.Function('exports', 'require', source)(exports, requireLocal);
    return exports;
  }

  beforeEach(function() {
    sandbox = sinon.sandbox.create();
    dom = new JSDOM('<!doctype html><body><form id="filters"></form><div id="chart" data-form="#filters" data-url="/student-detail"></div><div id="modal" class="modal"></div><div class="js-task-dashboard-page"><span class="js-learned-prompt"></span></div></body>', {
      url: 'https://popover.test/', runScripts: 'outside-only'
    });
    window = dom.window;
    ['jquery', 'bootstrap/dist/js/bootstrap.js'].forEach(name => {
      window.eval(fs.readFileSync(require.resolve(name), 'utf8'));
    });
    $ = window.jQuery;
    $.support.transition = false;
    defaults = JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList);
  });

  afterEach(function() {
    sandbox.restore();
    dom.window.close();
  });

  it('opens video watch details from the sanitized popover after chart updates and repeat opens', function() {
    const detailUrl = '/course/7/student/8/task/9/video_watch/detail';
    const $item = $('<li class="js-video-watch-popover" data-toggle="popover" data-trigger="manual" data-html="true">').attr('data-content', `<div><a href="javascript:;" class="js-video-watch-detail" data-watch-detail-url="${detailUrl}" onclick="alert(1)">查看详情</a></div>`);
    sandbox.stub($, 'get').callsFake((url, callback) => {
      callback($item.prop('outerHTML'));
    });
    sandbox.stub($.fn, 'load').callsFake(function(url, callback) {
      assert.equal(url, detailUrl);
      this.html('<div class="modal-dialog"><div class="modal-content">视频观看明细</div></div>');
      callback();
      return this;
    });
    const StudentDetail = loadModule('app/Resources/static-src/app/js/course-manage/overview/student-detail.js').default;
    const chart = new StudentDetail($('#chart'));
    for (let i = 0; i < 2; i++) {
      $('#chart .js-video-watch-popover').trigger('mouseenter');
      const $link = $('.popover .js-video-watch-detail');
      assert.equal($link.attr('data-watch-detail-url'), detailUrl);
      assert.isUndefined($link.attr('onclick'));
      assert.isUndefined($link.attr('href'));
      $link.trigger('click');
      assert.include($('#modal').text(), '视频观看明细');
      assert.isTrue($('#modal').hasClass('in'));
      $('#modal').modal('hide');
      chart.update();
    }
    assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
  });

  it('keeps full QQ contact names available in the sidebar popover without allowing unsafe attributes', function() {
    $('body').append('<div id="es-bar"><ul class="bar-menu-sns"><li class="popover-btn" data-content-element="#contacts"></li></ul></div><div id="contacts"><div class="text-overflow"><a href="https://wpa.qq.com/" target="_blank"><span title="完整的客服名称" onclick="alert(1)">完整的客服名称</span></a></div></div>');
    const EsBar = loadModule('app/Resources/static-src/app/js/es-bar/es-bar.js').default;
    new EsBar({ele: '#es-bar'});
    $('#es-bar .popover-btn').popover('show');
    assert.equal($('.popover span').attr('title'), '完整的客服名称');
    assert.isUndefined($('.popover span').attr('onclick'));
    assert.equal($('.popover a').attr('href'), 'https://wpa.qq.com/');
    assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
  });

  [0, 50, 100].forEach(rate => {
    it(`preserves the task completion progress at ${rate}% through filtering and reopen`, function() {
      const TaskUi = loadModule('app/Resources/static-src/app/js/task/widget/task-ui.js').default;
      new TaskUi({element: '.js-task-dashboard-page'});
      const content = fs.readFileSync('app/Resources/views/task/task-finished-prompt.html.twig', 'utf8')
        .replace(/{{finishedRate}}/g, rate)
        .replace(/{%[\s\S]*?%}/g, '')
        .replace(/{{[\s\S]*?}}/g, 'text');
      const $prompt = $('.js-learned-prompt').attr('data-content', content).popover({html: true, animation: false});
      for (let i = 0; i < 2; i++) {
        $prompt.popover('show');
        const $progress = $('.popover .progress-bar');
        assert.equal($progress[0].style.width, `${rate}%`);
        assert.equal($progress[0].style.minWidth, '20%');
        assert.equal($progress.attr('aria-valuenow'), String(rate));
        assert.equal($progress.text(), `${rate}%`);
        $prompt.popover('hide');
      }
      $prompt.attr('data-content', content.replace(/style="[^"]*"/, 'style="position:fixed;background-image:url(javascript:alert(1))"'));
      $prompt.popover('show');
      assert.equal($('.popover .progress-bar')[0].style.position, '');
      assert.equal($('.popover .progress-bar')[0].style.backgroundImage, '');
      assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
      assert.isTrue($prompt.data('bs.popover').options.sanitize);
    });
  });
});

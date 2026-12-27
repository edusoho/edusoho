/* eslint-env mocha */

const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const babel = require('@babel/core');
const { JSDOM } = require('jsdom');

describe('course lesson video quality labels', function() {
  let dom;

  beforeEach(function() {
    dom = new JSDOM('<!doctype html><body></body>', {
      url: 'https://course.test/',
      runScripts: 'outside-only',
    });
    global.window = dom.window;
    global.document = dom.window.document;
  });

  afterEach(function() {
    delete global.window;
    delete global.document;
    dom.window.close();
  });

  function loadPagedCourseLesson() {
    const file = path.resolve('app/Resources/static-src/app/js/courseset/show/paged-course-lesson.js');
    const source = babel.transformFileSync(file, {
      babelrc: false,
      configFile: false,
      plugins: ['@babel/plugin-transform-modules-commonjs'],
    }).code;
    const exports = {};
    const localRequire = name => ({default: function() {}, _: value => value});
    window.Function('exports', 'require', source)(exports, localRequire);

    return exports.default;
  }

  function renderContext(setting) {
    const PagedCourseLesson = loadPagedCourseLesson();
    const instance = Object.create(PagedCourseLesson.prototype);
    instance._toJson = value => value ? JSON.parse(value) : {};
    instance._wrapTarget = (target, selector) => ({
      html: () => selector === '.js-hidden-setting' ? JSON.stringify(setting) : '{}',
    });

    return instance._getDefaultOptions({}).context;
  }

  [0, '0', 1, '1', undefined].forEach(enabled => {
    it(`uses the global switch for 2K/4K labels (${String(enabled)})`, function() {
      const context = renderContext(enabled === undefined ? {} : {videoQualityLabelEnabled: enabled});
      const expected = String(enabled) !== '0';

      assert.strictEqual(context.is2kVideoLevel({videoMaxLevel: '2k'}, context), expected);
      assert.strictEqual(context.is4kVideoLevel({videoMaxLevel: '4k'}, context), expected);
      assert.strictEqual(context.is2kVideoLevel({videoMaxLevel: ''}, context), false);
      assert.strictEqual(context.is4kVideoLevel({videoMaxLevel: ''}, context), false);
      assert.strictEqual({videoMaxLevel: '4k'}.videoMaxLevel, '4k');
    });
  });
});

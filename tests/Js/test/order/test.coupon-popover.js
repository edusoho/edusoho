const assert = require('chai').assert;
const fs = require('fs');
const { JSDOM } = require('jsdom');
const babel = require('@babel/core');

const couponSource = babel.transformFileSync('app/Resources/static-src/app/js/order/coupon-item/coupon.js', {
  babelrc: false, configFile: false,
  plugins: ['@babel/plugin-transform-modules-commonjs']
}).code;

describe('order coupon popover', function() {
  let dom, window, $, defaults;

  beforeEach(function() {
    dom = new JSDOM('<!doctype html><body><form id="order-create-form"><input name="couponCode"><div id="order-center-coupon__select"><a id="select-coupon-btn" data-toggle="popover">选择已有优惠券</a></div><div id="order-center-coupon__selected" style="display:none"><span id="coupon-code-label"></span><span id="deduct-amount-label"></span><button type="button" id="cancel-use-coupon-btn">取消</button></div></form><a id="other-popover" data-toggle="popover">other</a></body>', {
      url: 'https://coupon.test/', runScripts: 'outside-only'
    });
    window = dom.window;
    ['regenerator-runtime/runtime', 'jquery', 'bootstrap/dist/js/bootstrap.js', 'codeages-design/dist/codeages-design.js'].forEach(name => {
      window.eval(fs.readFileSync(require.resolve(name), 'utf8'));
    });
    $ = window.jQuery;
    $.support.transition = false;
    window.Translator = {trans: value => value};
    window.exports = {};
    window.require = () => ({});
    window.eval(couponSource);
    defaults = JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList);
    const content = '<label for="existing-coupon-1" class="cd-radio"><input id="existing-coupon-1" type="radio" class="js-existing-coupon" data-code="COUPON7" data-deduct-amount="￥0.99">抵扣 ￥0.99<span>有效期至 2026-11-20</span></label>';
    $('#select-coupon-btn').attr('data-content', content);
    // The main script initializes popovers before the order page script runs.
    $('[data-toggle="popover"]').popover({html: true});
  });

  afterEach(function() {
    dom.window.close();
  });

  it('keeps coupons selectable, fills the deduction and supports cancel and reopen', function() {
    new window.exports.default({form: '#order-create-form'});
    $('#select-coupon-btn').trigger('click');
    assert.lengthOf($('.popover label .js-existing-coupon'), 1);
    assert.include($('.popover').text(), '有效期至 2026-11-20');
    $('.popover .js-existing-coupon').trigger('click');
    assert.equal($('[name="couponCode"]').val(), 'COUPON7');
    assert.equal($('#coupon-code-label').text(), 'COUPON7');
    assert.equal($('#deduct-amount-label').text(), '￥0.99');
    assert.equal($('#order-center-coupon__select').css('display'), 'none');
    assert.lengthOf($('.popover'), 0);
    $('#cancel-use-coupon-btn').trigger('click');
    assert.equal($('[name="couponCode"]').val(), '');
    $('#select-coupon-btn').trigger('click');
    assert.lengthOf($('.popover .js-existing-coupon'), 1);
  });

  it('still removes unsafe markup and leaves other popovers restricted', function() {
    const unsafe = '<label onclick="alert(1)"><input type="radio" data-code="SAFE" data-deduct-amount="￥1" onfocus="alert(1)" formaction="/unexpected"></label><script>alert(1)</script><a href="javascript:alert(1)">link</a>';
    $('#select-coupon-btn').attr('data-content', unsafe);
    $('#other-popover').attr('data-content', unsafe);
    new window.exports.default({form: '#order-create-form'});
    $('#select-coupon-btn').trigger('click');
    assert.lengthOf($('.popover input[data-code="SAFE"]'), 1);
    assert.lengthOf($('.popover').find('script, [onclick], [onfocus], [formaction], a[href]'), 0);
    assert.isTrue($('#select-coupon-btn').data('bs.popover').options.sanitize);
    assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
    $('#select-coupon-btn').trigger('click');
    $('#other-popover').trigger('click');
    assert.lengthOf($('.popover input, .popover label'), 0);
  });

  it('works when no existing coupon selector is rendered', function() {
    $('#select-coupon-btn').remove();
    assert.doesNotThrow(() => new window.exports.default({form: '#order-create-form'}));
  });
});

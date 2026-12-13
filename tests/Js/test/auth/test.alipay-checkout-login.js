const assert = require('assert');
const fs = require('fs');
const babel = require('@babel/core');
const { JSDOM } = require('jsdom');

const loginScript = babel.transformFileSync('app/Resources/static-src/app/js/auth/login/index.js', {
  babelrc: false, configFile: false, plugins: ['@babel/plugin-transform-modules-commonjs']
}).code;
const jquery = fs.readFileSync(require.resolve('jquery'), 'utf8');
const cashier = '/cashier/standard?sn=O123&payment=alipay';

describe('responsive checkout password login', function() {
  function submitLogin(checkoutUrl, needsAgreement) {
    const dom = new JSDOM(`
      <form id="login-form">
        <input id="login_username">
        <input id="login_password">
        <input name="_target_path" value="/other">
        <button class="js-btn-login" type="button"></button>
      </form>
      <div id="modal"><button class="js-agree-register"></button></div>
    `, { runScripts: 'outside-only' });
    try {
      dom.window.eval(jquery);
      const $ = dom.window.jQuery;
      if (checkoutUrl) {
        $('#login-form').attr('data-alipay-checkout-url', checkoutUrl);
      }
      if (needsAgreement) {
        $('#login-form').append('<input type="checkbox" name="agree_policy">');
      }
      $.fn.validate = () => ({ form: () => true });
      $.fn.button = $.fn.modal = $.fn.load = function() { return this; };
      $.post = (url, data, onSuccess) => {
        onSuccess({ success: true });
        return { error() {} };
      };
      let destination;
      const browser = {
        XXTEA: { encryptToBase64: value => value },
        location: { replace: url => { destination = url; } }
      };
      dom.window.Function('require', 'window', 'Translator', loginScript)(() => ({}), browser, { trans: key => key });
      $('.js-btn-login').trigger('click');
      if (needsAgreement) {
        $('#modal .js-agree-register').trigger('click');
      }
      return destination;
    } finally {
      dom.window.close();
    }
  }

  it('returns to the original cashier after authentication', function() {
    assert.strictEqual(submitLogin(cashier, false), cashier);
  });

  it('keeps the same order after accepting the agreement', function() {
    assert.strictEqual(submitLogin(cashier, true), cashier);
  });

  it('retains the ordinary login landing page for other forms', function() {
    assert.strictEqual(submitLogin(null, false), '/');
  });
});

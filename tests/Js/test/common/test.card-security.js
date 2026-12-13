const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const sinon = require('sinon');
const { JSDOM } = require('jsdom');

const cardSource = fs.readFileSync(path.resolve('app/Resources/static-src/common/card.js'), 'utf8');
const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const migrateSource = fs.readFileSync(require.resolve('jquery-migrate'), 'utf8');
const bootstrapSource = fs.readFileSync(require.resolve('bootstrap/dist/js/bootstrap.js'), 'utf8');

describe('main-site component security and user cards', function() {
  let dom, window, $, clock, ajax, post, defaults;
  let followed, loggedin, ownCard, messagesEnabled, extraHtml;

  function cardHtml() {
    const buttons = ownCard ? '' : `
      <a class="follow-btn${followed ? ' hidden' : ''}" href="javascript:;" data-url="/user/7/follow" data-loggedin="${loggedin ? 1 : 0}">关注</a>
      <a class="unfollow-btn${followed ? '' : ' hidden'}" href="javascript:;" data-url="/user/7/unfollow">已关注</a>
      ${messagesEnabled ? '<a class="direct-message-btn" data-url="/message/create/7" data-toggle="modal" data-target="#modal" data-backdrop="static">私信</a>' : ''}`;
    return `<div id="user-card-7" class="js-card-content" data-user-id="7"><div class="card-header">用户</div>${buttons}<div class="card-body">签名</div>${extraHtml}</div>`;
  }

  function openCard(selector = '#first') {
    $(selector).trigger('mouseenter');
    clock.tick(350);
    return $('.popover.es-card .js-card-content');
  }

  function closeCard(selector = '#first') {
    $(selector).popover('hide');
    clock.tick(200);
  }

  function assertFollowState($card, expectedFollowed) {
    assert.lengthOf($card, 1);
    assert.equal($card.find('.follow-btn').hasClass('hidden'), expectedFollowed);
    assert.equal($card.find('.unfollow-btn').hasClass('hidden'), !expectedFollowed);
  }

  beforeEach(function() {
    dom = new JSDOM('<!doctype html><html><body><a id="first" class="js-user-card" data-user-id="7" data-card-url="/user/7/card">A</a><a id="second" class="js-user-card" data-user-id="7" data-card-url="/user/7/card">B</a><div id="modal"></div></body></html>', {
      url: 'https://security.test/', runScripts: 'outside-only'
    });
    window = dom.window;
    window.console.log = () => {};
    window.eval(jquerySource);
    $ = window.jQuery;
    $.migrateMute = true;
    window.eval(migrateSource);
    window.eval(bootstrapSource);
    window.Translator = { trans: value => value };
    clock = sinon.useFakeTimers({ target: window, toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] });
    followed = false;
    loggedin = true;
    ownCard = false;
    messagesEnabled = true;
    extraHtml = '';
    defaults = JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList);
    ajax = sinon.stub($, 'ajax').callsFake(options => {
      options.beforeSend();
      options.success(cardHtml());
    });
    post = sinon.stub($, 'post').callsFake(url => {
      assert.include(['/user/7/follow', '/user/7/unfollow'], url);
      if (loggedin) followed = url === '/user/7/follow';
    });
    window.eval(cardSource);
    clock.tick(1);
    $.support.transition = false;
  });

  afterEach(function() {
    if (clock) clock.restore();
    dom.window.close();
  });

  it('loads the selected versions with the existing migration layer', function() {
    assert.equal($.fn.jquery, '3.5.1');
    assert.equal($.fn.tooltip.Constructor.VERSION, '3.4.1');
    assert.equal($.migrateVersion, '3.0.0');
    assert.doesNotThrow(() => $('<a title="tip">').appendTo('body').tooltip());
  });

  it('blocks prototype pollution while preserving normal deep merges', function() {
    const input = window.JSON.parse('{"__proto__":{"securityPolluted":true},"user":{"name":"safe"}}');
    const merged = $.extend(true, {}, input);
    assert.isUndefined(window.Object.prototype.securityPolluted);
    assert.equal(merged.user.name, 'safe');
  });

  // Payload shapes from jquery/jquery 3.5.1 test/unit/manipulation.js (MIT).
  [
    '<style><style/><img src=url404 onerror=window.securityXss=1>',
    '<option><style></option></select><img src=url404 onerror=window.securityXss=1></style>'
  ].forEach((payload, index) => {
    it(`does not turn inert HTML into an executable image (jQuery regression ${index + 1})`, function() {
      const $fixture = $('<div>').appendTo('body').html(payload);
      assert.lengthOf($fixture.find('img[onerror]'), 0);
      $fixture.html('<p>正常内容</p>');
      assert.equal($fixture.text(), '正常内容');
    });
  });

  it('filters Bootstrap templates, event attributes and unsafe links', function() {
    const $trigger = $('<a>').appendTo('body').popover({
      html: true,
      template: '<div class="popover" onclick="window.securityXss=1"><div class="popover-content"></div><img src="x" onerror="window.securityXss=1"></div>',
      content: '<script>window.securityXss=1</script><a href="javascript:alert(1)" data-url="/unexpected">safe text</a>'
    }).popover('show');
    const $tip = $trigger.data('bs.popover').tip();
    assert.lengthOf($tip.find('script, [onclick], [onerror], [data-url], a[href]'), 0);
    assert.isUndefined($tip.attr('onclick'));
    assert.include($tip.text(), 'safe text');
  });

  it('keeps only the card attributes without changing the global whitelist', function() {
    const $card = openCard();
    assert.equal($card.attr('data-user-id'), '7');
    assert.equal($card.find('.follow-btn').attr('data-url'), '/user/7/follow');
    assert.equal($card.find('.follow-btn').attr('data-loggedin'), '1');
    const $message = $card.find('.direct-message-btn');
    assert.equal($message.attr('data-url'), '/message/create/7');
    assert.equal($message.attr('data-toggle'), 'modal');
    assert.equal($message.attr('data-target'), '#modal');
    assert.equal($message.attr('data-backdrop'), 'static');
    assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
    assert.isTrue($('#first').data('bs.popover').options.sanitize);
  });

  it('applies the same sanitization policy to the loading popover', function() {
    ajax.callsFake(options => options.beforeSend());
    $('#first').trigger('mouseenter');
    clock.tick(150);
    const options = $('#first').data('bs.popover').options;
    assert.isTrue(options.sanitize);
    assert.include(options.whiteList.a, 'data-url');
    assert.equal(JSON.stringify($.fn.tooltip.Constructor.DEFAULTS.whiteList), defaults);
  });

  it('keeps dangerous markup out of the cache and repeated card openings', function() {
    extraHtml = '<img src="x" onerror="window.securityXss=1" style="position:fixed" data-unexpected="1"><a class="unsafe" href="javascript:alert(1)">unsafe</a>';
    openCard();
    const unsafe = '[onerror], [style], [data-unexpected], .unsafe[href]';
    assert.lengthOf($('#user-card-store').find(unsafe), 0);
    closeCard();
    assert.lengthOf(openCard().find(unsafe), 0);
  });

  it('toggles follow state in the visible card and cache, including repeat opens', function() {
    let $card = openCard();
    assertFollowState($card, false);
    $card.find('.follow-btn').trigger('click');
    assertFollowState($card, true);
    assertFollowState($('#user-card-store .js-card-content'), true);
    closeCard();
    $card = openCard();
    assertFollowState($card, true);
    $card.find('.unfollow-btn').trigger('click');
    assertFollowState($card, false);
    assertFollowState($('#user-card-store .js-card-content'), false);
    closeCard();
    assertFollowState(openCard(), false);
    sinon.assert.calledOnce(ajax);
    sinon.assert.calledTwice(post);
  });

  it('preserves server follow state and binds only one click handler across entries', function() {
    followed = true;
    assertFollowState(openCard(), true);
    closeCard();
    const $card = openCard('#second');
    assertFollowState($card, true);
    $card.find('.unfollow-btn').trigger('click');
    sinon.assert.calledOnce(post);
    closeCard('#second');
    assertFollowState(openCard(), false);
  });

  it('keeps the logged-out follow request and visibility behavior', function() {
    loggedin = false;
    const $card = openCard();
    $card.find('.follow-btn').trigger('click');
    assertFollowState($card, false);
    sinon.assert.calledWithExactly(post, '/user/7/follow');
  });

  it('does not show or cache cards rejected by the existing privacy check', function() {
    ajax.callsFake(options => { options.beforeSend(); options.success('false'); });
    assert.lengthOf(openCard(), 0);
    assert.lengthOf($('#user-card-store'), 0);
    sinon.assert.notCalled(post);
  });

  it('does not introduce actions on own cards or when messaging is disabled', function() {
    ownCard = true;
    assert.lengthOf(openCard().find('.follow-btn, .unfollow-btn, .direct-message-btn'), 0);
    closeCard();
    $('#user-card-store').remove();
    ownCard = false;
    messagesEnabled = false;
    assert.lengthOf(openCard().find('.direct-message-btn'), 0);
    sinon.assert.notCalled(post);
  });
});

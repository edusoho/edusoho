if (!navigator.userAgent.match(/(iPhone|iPod|Android|ios|iPad)/i)) {
  // Keep Bootstrap's sanitization enabled; only this card needs these attributes.
  const cardWhiteList = $.extend(true, {}, $.fn.tooltip.Constructor.DEFAULTS.whiteList);
  cardWhiteList.div.push('data-user-id');
  cardWhiteList.a.push('data-url', 'data-loggedin', 'data-toggle', 'data-target', 'data-backdrop');

  bindCardEvent('.js-card-content');
  $(document).on('mouseenter','.js-user-card', function () {

    var _this = $(this);
    var userId = _this.data('userId');
    var loadingHtml = '<div class="card-body"><div class="card-loader"><span class="loader-inner"><span></span><span></span><span></span></span>' + Translator.trans('user.card_load_hint') + '</div>';

    var timer = setTimeout(function () {

      function callback(html) {
        _this.popover('destroy');

        setTimeout(function () {
          if (!$('#user-card-store').length) {
            $('body').append('<div id="user-card-store" class="hidden"></div>');
          }

          _this.popover({
            trigger: 'manual',
            placement: 'auto top',
            html: 'true',
            sanitize: true,
            whiteList: cardWhiteList,
            content: function () {
              return html;
            },
            template: '<div class="popover es-card"><div class="arrow"></div><div class="popover-content"></div></div>',
            container: 'body',
            animation: true
          });
          _this.popover('show');

          // Cache the sanitized card, never insert the raw response into the document.
          if (!$('#user-card-store').children('#user-card-' + userId).length) {
            $('#user-card-store').append(_this.data('bs.popover').tip().find('.js-card-content').clone());
          }

          _this.data('popover', true);

          $('.popover').on('mouseleave', function () {
            _this.popover('hide');
          });
        }, 200);
      }

      if (!$('#user-card-store').children('#user-card-' + userId).length || !_this.data('popover')) {
        $.ajax({
          type: 'GET',
          url: _this.data('cardUrl'),
          dataType: 'html',
          beforeSend: function(){
            _this.popover({
              trigger: 'manual',
              placement: 'auto top',
              html: 'true',
              sanitize: true,
              whiteList: cardWhiteList,
              content: function () {
                return loadingHtml;
              },
              template: '<div class="popover es-card"><div class="arrow"></div><div class="popover-content"></div></div>',
              container: 'body',
              animation: true
            });
            // _this.popover("show");
          },
          success: function (res) {
            var studentCard = $(".card-" + userId);
            if (res !== 'false') {
              if (studentCard.length > 0) {
                studentCard.attr('href',"/user/" + userId);
              }
              callback(res)
            }
          }
        });
      } else {
        var html = $('#user-card-store').children('#user-card-' + userId).prop('outerHTML');
        callback(html);
        // _this.popover("show");
      }

      bindMsgBtn($('.es-card'), _this);


    }, 100);

    _this.data('timerId', timer);

  }).on('mouseleave','.js-user-card', function () {

    var _this = $(this);

    setTimeout(function () {

      if (!$('.popover:hover').length) {

        _this.popover('hide');

      }

    }, 100);

    clearTimeout(_this.data('timerId'));

  });
}

function bindCardEvent() {
  $('html').on('click', '.js-card-content .follow-btn', function () {
    var $btn = $(this);
    var loggedin = $btn.data('loggedin');
    if (loggedin == '1') {
      showUnfollowBtn($btn);
    }
    $.post($btn.data('url'));
  }).on('click', '.js-card-content .unfollow-btn', function () {
    var $btn = $(this);
    showFollowBtn($btn);
    $.post($btn.data('url'));
  });
}

function bindMsgBtn($card, self) {
  $card.on('click', '.direct-message-btn', function () {
    $(self).popover('hide');
  });
}

function showFollowBtn($btn) {
  $btn.addClass('hidden');
  $btn.siblings('.follow-btn').removeClass('hidden');
  let $actualCard = $('#user-card-store').children('#user-card-' + $btn.closest('.js-card-content').data('userId'));
  $actualCard.find('.unfollow-btn').addClass('hidden');
  $actualCard.find('.follow-btn').removeClass('hidden');
}

function showUnfollowBtn($btn) {
  $btn.addClass('hidden');
  $btn.siblings('.unfollow-btn').removeClass('hidden');
  let $actualCard = $('#user-card-store').children('#user-card-' + $btn.closest('.js-card-content').data('userId'));
  $actualCard.find('.follow-btn').addClass('hidden');
  $actualCard.find('.unfollow-btn').removeClass('hidden');
}


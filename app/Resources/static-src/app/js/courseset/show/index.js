import AttachmentActions from 'app/js/attachment/widget/attachment-actions';
import { buyBtn } from 'app/common/widget/btn-util';

initTaskLearnChart();
triggerMemberExpired();
remainTime();

if ($('.js-attachment-list').length > 0) {
  new AttachmentActions($('.js-attachment-list'));
}

const isLogin = $('meta[name=is-login]').attr('content');
if (isLogin == 1) {
  buyBtn($('.js-buy-btn'));
} else {
  $('.js-buy-btn').click(() => {
    $.get($('#login-modal').data('url')).then(resp => {
      $('#login-modal').modal('show').html(resp);
    });
  });
}
buyBtn($('.js-task-buy-btn'));

function initTaskLearnChart() {
  let colorPrimary = $('.color-primary').css('color');
  let colorWarning = $('.color-warning').css('color');
  $('#freeprogress').easyPieChart({
    easing: 'easeOutBounce',
    trackColor: '#ebebeb',
    barColor: colorPrimary,
    scaleColor: false,
    lineWidth: 14,
    size: 145,
    onStep: function(from, to, percent) {
      $('canvas').css('height', '146px');
      $('canvas').css('width', '146px');
      if (Math.round(percent) == 100) {
        $(this.el).addClass('done');
      }
      $(this.el).find('.percent').html(Translator.trans('course_set.learn_progress') + '<br><span class="num">' + Math.round(percent) + '%</span>');
    }
  });

  $('#orderprogress-plan').easyPieChart({
    easing: 'easeOutBounce',
    trackColor: '#ebebeb',
    barColor: colorWarning,
    scaleColor: false,
    lineWidth: 14,
    size: 145,
  });

  let bg = $('#orderprogress-plan').length > 0 ? 'transparent' : '#ebebeb';

  $('#orderprogress').easyPieChart({
    easing: 'easeOutBounce',
    trackColor: bg,
    barColor: colorPrimary,
    scaleColor: false,
    lineWidth: 14,
    size: 145,
    onStep: function(from, to, percent) {
      if (Math.round(percent) == 100) {
        $(this.el).addClass('done');
      }
      $(this.el).find('.percent').html(Translator.trans('course_set.learn_progress') + '<br><span class="num">' + Math.round(percent) + '%</span>');
    }
  });
}

function triggerMemberExpired() {
  if ($('.member-expire').length) {
    $('.member-expire a').trigger('click');
  }
}

function remainTime() {
  var remainTime = parseInt($('#discount-endtime-countdown').data('remaintime'));
  if (remainTime >= 0) {
    var endtime = new Date(new Date().valueOf() + remainTime * 1000);
    $('#discount-endtime-countdown').countdown(endtime, function(event) {
      var $this = $(this).html(event.strftime(Translator.trans('course_set.show.count_down_format_hint')));
    }).on('finish.countdown', function() {
      $(this).html(Translator.trans('course_set.show.time_finish_hint'));
      setTimeout(function() {
        $.post(app.crontab, function() {
          window.location.reload();
        });
      }, 2000);
    });
  }
}

if (document.getElementById('studyPlanGenerated')?.value == '0') {
  const chatMetadata = JSON.parse(document.getElementById('chatMetaData')?.value);
  window.agentSdk.showReminder({
    title: `Hi，我是${chatMetadata.assistantName || '小知老师'}～`,
    content: `欢迎加入《${chatMetadata.courseName}》课程，我将在你学习的过程中为你提供专业答疑、督学提醒等学习服务，现在点击下方「制定学习计划」来生成专属学习计划吧！`,
    buttonContent: 'plan.generate',
  })
}

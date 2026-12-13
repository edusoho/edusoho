import notify from 'common/notify';

const $form = $('#settings-destroy-account-form');
const $nextBtn = $('.js-destroy-account-next');
const $submitBtn = $('.js-destroy-account-submit');
const messages = {
  'user.settings.security.destroy_account.reason_required': $form.data('reasonRequired'),
  'user.settings.security.destroy_account.reason_detail_required': $form.data('reasonDetailRequired'),
  'user.settings.security.destroy_account.current_password_required': $form.data('currentPasswordRequired'),
  'user.settings.security.destroy_account.apply_success': $form.data('applySuccess'),
  'user.settings.security.destroy_account.audit_record_exist': $form.data('auditRecordExist'),
  'user.settings.security.destroy_account.password_not_set': $form.data('passwordNotSet'),
  'user.settings.security.password_modify.incorrect_password': $form.data('incorrectPassword'),
  'exception.destroy_account.reason_too_long': $form.data('reasonTooLong'),
  'site.save.fail': $form.data('saveFail'),
};

function trans(message) {
  return messages[message] || Translator.trans(message);
}

$('.js-destroy-account-agree').on('change', function() {
  $nextBtn.prop('disabled', !$(this).is(':checked'));
});

$nextBtn.on('click', function() {
  $('.js-destroy-account-notice').addClass('hidden');
  $form.removeClass('hidden');
  $nextBtn.addClass('hidden');
  $submitBtn.removeClass('hidden');

  $('.js-destroy-account-step').removeClass('is-active');
  $('.js-destroy-account-step[data-step="reason"]').addClass('is-active');
});

const validator = $form.validate({
  rules: {
    reason: 'required',
    reasonDetail: {
      maxlength: 200,
      required() {
        return $('input[name="reason"]:checked').data('other') === 1;
      },
    },
    currentPassword: 'required',
  },
  messages: {
    reason: trans('user.settings.security.destroy_account.reason_required'),
    reasonDetail: {
      required: trans('user.settings.security.destroy_account.reason_detail_required'),
      maxlength: trans('exception.destroy_account.reason_too_long'),
    },
    currentPassword: trans('user.settings.security.destroy_account.current_password_required'),
  },
});

$submitBtn.on('click', function() {
  if (!validator.form()) {
    return;
  }

  const $btn = $(this);
  $btn.button('loading');

  $.post($form.attr('action'), $form.serialize())
    .done(function(data) {
      notify('success', trans(data.message));
      window.location.reload();
    })
    .fail(function(data) {
      const message = data.responseJSON && data.responseJSON.message ? data.responseJSON.message : 'site.save.fail';
      notify('danger', trans(message));
      $btn.button('reset');
    });
});

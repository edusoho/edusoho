define(function (require, exports, module) {
  let Validator = require('bootstrap.validator');
  let Notify = require('common/bootstrap-notify');
  require('common/validator-rules').inject(Validator);
  var AssociatedStaffSelect = require('./associated-staff-select');

  exports.run = function () {
    AssociatedStaffSelect.init();
    console.log('run');
    let $modal = $('#user-create-form').parents('.modal');

    let validator = new Validator({
      element: '#user-create-form',
      autoSubmit: false,
      onFormValidated: function (error, results, $form) {
        if (error) {
          return false;
        }
        if (!AssociatedStaffSelect.confirmCurrentUserAssignment()) {
          return false;
        }

        $('#user-create-btn').button('submiting').addClass('disabled');

        $.post($form.attr('action'), $form.serialize(), function (response) {
          $modal.modal('hide');
          if (response && response.currentUserAssigned === false) {
            Notify.warning(Translator.trans('admin.user.associated_staff.current_user_unassigned'));
            setTimeout(function() { window.location.reload(); }, 1500);
          } else {
            Notify.success(Translator.trans('admin.user.create_new_user_success_hint'));
            window.location.reload();
          }
        }).error(function (response) {
          if (response.responseJSON){
            Notify.danger(response.responseJSON.error.message);
          }else {
            Notify.danger(Translator.trans('admin.user.create_new_user_fail_hint'));
          }
          $('#user-create-btn').button('reset').removeClass('disabled');
        });

      }
    });

    Validator.addRule('spaceNoSupport', function (options) {
      let value = $(options.element).val();
      return value.indexOf(' ') < 0;
    }, Translator.trans('validate.have_spaces'));

    validator.addItem({
      element: '[name="emailOrMobile"]',
      required: true,
      rule: 'email_or_mobile email_or_mobile_remote'
    });

    validator.addItem({
      element: '[name="nickname"]',
      rule: 'chinese_alphanumeric byte_minlength{min:4} byte_maxlength{max:36} remote'
    });

    validator.addItem({
      element: '[name="password"]',
      required: true,
      rule: 'password_normal spaceNoSupport',
      errormessageRequired: '请设置8-32位字符，包含字母、数字、符号任意两种及以上组合成的密码'
    });

    validator.addItem({
      element: '[name="confirmPassword"]',
      required: true,
      rule: 'confirmation{target:#password}'
    });

    $('.js-password-open-eye').on('click', function () {
      $('#password').attr('type', 'password');
      $('.js-password-open-eye').hide();
      $('.js-password-close-eye').show();
    });

    $('.js-password-close-eye').on('click', function () {
      $('#password').attr('type', 'text');
      $('.js-password-close-eye').hide();
      $('.js-password-open-eye').show();
    });

    $('.js-confirm-password-open-eye').on('click', function () {
      $('#confirmPassword').attr('type', 'password');
      $('.js-confirm-password-open-eye').hide();
      $('.js-confirm-password-close-eye').show();
    });

    $('.js-confirm-password-close-eye').on('click', function () {
      $('#confirmPassword').attr('type', 'text');
      $('.js-confirm-password-close-eye').hide();
      $('.js-confirm-password-open-eye').show();
    });
  };
});

import ParentUserInfo from './userinfo-fields-common';
import notify from 'common/notify';

export default class UserInfoFieldsItemValidate extends ParentUserInfo {
  constructor(options) {
    super(options);
  }

  createValidator() {
    this.validator = this.$element.validate({
      currentDom: '#fill-userinfo-form-btn',
      ajax: true,
      rules: {
        email: {
          required: true,
          email: true,
          maxlength: 255,
          remote: {
            url: $('#email').data('url'),
            type: 'get',
            data: {
              'value': function () {
                return $('#email').val();
              }
            }
          }
        },
        mobile: {
          required: true,
          phone: true,
          maxlength: 32,
          remote: {
            url: $('#mobile').data('url'),
            type: 'get',
            data: {
              'value': function () {
                return $('#mobile').val();
              }
            }
          }
        },
        truename: {
          required: true,
          trim: true,
          truename: true,
          minlength: 2,
          maxlength: 36,
        },
        qq: {
          required: true,
          qq: true,
          maxlength: 32,
        },
        idcard: {
          required: true,
          maxlength: 50,
          only_alphanumeric: true,
          idcard_format: true,
        },
        gender: {
          required: true,
        },
        company: {
          required: true,
          trim: true,
          maxlength: 255,
        },
        job: {
          required: true,
          trim: true,
          maxlength: 255,
        },
        weibo: {
          required: true,
          url: true,
          maxlength: 255,
        },
        weixin: {
          required: true,
          weixin: true,
          maxlength: 20,
        }
      },
      messages: {
        gender: {
          required: Translator.trans('site.choose_gender_hint'),
        },
        mobile: {
          phone: Translator.trans('validate.phone.message'),
        },
        truename: {
          truename: Translator.trans('validate.truename.message'),
        }
      },
      submitSuccess: data => {
        location.href = data.url;
      },
      submitError: response => {
        const error = response.responseJSON && response.responseJSON.error;
        const message = error && error.message ? error.message : Translator.trans('site.save_error_hint');
        notify('danger', Translator.trans(message));
      }
    });
    this.getCustomFields();
  }
}

const $form = $('#sms-defence-settings-form');
let $saveBtn = $form.find('.js-save-btn');

let validator = $form.validate({
  rules: {},
  ajax: true,
  submitSuccess(data) {
    cd.message({type: 'success', message: Translator.trans('site.save_success_hint')});
    $saveBtn.button('reset');
  }
});

$saveBtn.on('click', (event) => {
  const $this = $(event.currentTarget);
  $this.button('loading');
  $form.submit();
});
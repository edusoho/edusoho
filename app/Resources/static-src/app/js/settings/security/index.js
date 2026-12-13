import notify from 'common/notify';

$('#send-verify-email').click(function() {
  let $btn = $(this);
  $.post($btn.data('url')).done(function(data) {
    $('#modal').html(data).modal('show');
    $btn.button('reset');
  }).fail(function(data) {
    $btn.button('reset');
    notify('danger',  Translator.trans(data.responseJSON.message));
  });
});

$('.js-cancel-destroy-account').on('click', function() {
  let $btn = $(this);

  cd.confirm({
    title: $btn.data('confirmTitle'),
    content: $btn.data('confirmContent'),
    okText: $btn.data('confirmOk'),
    cancelText: $btn.data('confirmCancel'),
  }).on('ok', () => {
    $.post($btn.data('url')).done(function() {
      notify('success', $btn.data('successMessage'));
      window.location.reload();
    }).fail(function() {
      notify('danger', $btn.data('failMessage'));
    });
  });
});

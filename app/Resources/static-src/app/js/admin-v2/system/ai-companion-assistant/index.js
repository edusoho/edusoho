import notify from 'common/notify';

const $form = $('#ai-companion-assistant-form');
const $image = $('#assistant-avatar-container img');
const $remove = $('#assistant-avatar-remove');
const $uploadInput = $('#assistant-avatar-upload input[type="file"]');
const $uploadTrigger = $('#assistant-avatar-upload label');
const $uploadText = $uploadTrigger.find('.js-upload-text');
const csrfToken = $form.find('[name="_csrf_token"]').val();

const getErrorMessage = (xhr, fallback) => {
  return xhr.responseJSON && xhr.responseJSON.error
    ? xhr.responseJSON.error.message
    : fallback;
};

$image.on('error', function() {
  this.src = $(this).data('defaultSrc');
});

$uploadInput.on('change', function() {
  const file = this.files && this.files[0];
  if (!file) {
    return;
  }

  $uploadTrigger.addClass('disabled');
  $uploadText.text('上传中...');
  const formData = new FormData();
  formData.append('file', file);
  formData.append('_csrf_token', csrfToken);

  $.ajax({
    url: $uploadInput.data('uploadUrl'),
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
  }).done((data) => {
    $image.attr('src', data.assistantAvatar);
    $remove.show();
    notify('success', '头像上传成功');
  }).fail((xhr) => {
    notify('danger', getErrorMessage(xhr, '头像上传失败，请上传不超过 2MB 的 JPG 或 PNG 图片'));
  }).always(() => {
    $uploadInput.val('');
    $uploadTrigger.removeClass('disabled');
    $uploadText.text('更换头像');
  });
});

$remove.on('click', function() {
  $.post($remove.data('url'), {_csrf_token: csrfToken}).done((data) => {
    $image.attr('src', data.assistantAvatar);
    $remove.hide();
    notify('success', '已恢复默认头像');
  }).fail(() => {
    notify('danger', '头像删除失败');
  });
});

$('#save-ai-companion-assistant').on('click', function() {
  $.post($form.data('saveUrl'), $form.serialize()).done((data) => {
    notify('success', data.message);
  }).fail((xhr) => {
    notify('danger', getErrorMessage(xhr, '保存失败'));
  });
});

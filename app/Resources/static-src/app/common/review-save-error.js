import notify from 'common/notify';

export function showReviewSaveError(xhr, fallback) {
  const messages = {
    401: 'testpaper_manage.edit_login_required',
    403: 'testpaper_manage.edit_forbidden'
  };
  notify('danger', Translator.trans(messages[xhr && xhr.status] || fallback));
}

const contextKeys = ['answerRecordId', 'answerSceneId', 'bankId', 'itemBankId'];

function positiveId(value) {
  if (typeof value !== 'number' && typeof value !== 'string') {
    return 0;
  }
  return /^[1-9]\d*$/.test(value) && Number(value) <= 9007199254740991 ? Number(value) : 0;
}

function failure(action, status, response) {
  const messages = {
    401: '请先登录',
    403: '无权访问该附件',
    429: '操作过于频繁，请稍后再试'
  };
  const msg = messages[status] || (response && typeof response.msg === 'string' && response.msg) || '获取附件失败，请稍后重试';
  return action === 'preview' ? { result: false, msg, data: [] } : { result: false, msg, url: '' };
}

// Context identifies the current page. The server resolves ownership and permissions.
export function requestAttachment(vm, action, context) {
  const fileId = vm.fileId;
  const data = { id: positiveId(fileId) };
  contextKeys.forEach(key => {
    const id = positiveId(context[key]);
    if (id) {
      data[key] = id;
    }
  });

  if (typeof context.previewToken === 'string' && context.previewToken) {
    data.previewToken = context.previewToken;
  }

  // 删除回调属于发起操作的附件，完成时不再操作当前选择。
  if (action === 'delete') {
    vm.fileId = 0;
  }

  return new Promise(resolve => {
    const finish = response => {
      if (action === 'delete') {
        resolve(response);
        return;
      }
      if (vm.fileId !== fileId) {
        // An older request must not replace a newer selection.
        resolve(failure(action));
        return;
      }
      vm.fileId = 0;
      resolve(response);
    };

    const url = $('[name=' + action + '-attachment-url]').val();
    if (!url || !data.id) {
      finish(failure(action));
      return;
    }

    $.ajax({
      url,
      type: 'post',
      data,
      dataType: 'json',
      timeout: 20000,
      beforeSend(request) {
        request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
      }
    }).done(response => {
      if (!response || response.result !== true) {
        finish(failure(action, 0, response));
        return;
      }
      if (action === 'preview') {
        if (!response.data || typeof response.data !== 'object' || Array.isArray(response.data)) {
          finish(failure(action));
          return;
        }
        response.data.sdkBaseUri = app.cloudSdkBaseUri;
        response.data.disableDataUpload = app.cloudDisableLogReport;
        response.data.disableSentry = app.cloudDisableLogReport;
      } else if (action === 'download' && (typeof response.url !== 'string' || !response.url)) {
        finish(failure(action));
        return;
      }
      finish(response);
    }).fail(xhr => {
      finish(failure(action, xhr.status, xhr.responseJSON));
    });
  });
}

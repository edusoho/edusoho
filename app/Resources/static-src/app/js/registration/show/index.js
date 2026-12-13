import ajax from 'common/api/ajax';

const $form = $('#registration-apply-form');

if ($form.length) {
  const files = {};
  const uploading = {};
  const uploaders = {};
  const uploadedFiles = {};
  const videoExtensions = ['mp4', 'mov', 'm4v', 'avi', 'mkv', 'webm', 'mpeg', 'mpg', 'wmv', 'flv', '3gp'];

  const mimeTypes = extensions => {
    const types = {
      pdf: 'application/pdf',
      doc: 'application/msword',
      docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
      jpg: 'image/jpeg',
      jpeg: 'image/jpeg',
      png: 'image/png',
      mp4: 'video/mp4',
      mov: 'video/quicktime',
      m4v: 'video/x-m4v',
      avi: 'video/x-msvideo',
      mkv: 'video/x-matroska',
      webm: 'video/webm',
      mpeg: 'video/mpeg',
      mpg: 'video/mpeg',
      wmv: 'video/x-ms-wmv',
      flv: 'video/x-flv',
      '3gp': 'video/3gpp'
    };

    return extensions.map(extension => types[extension]).filter(Boolean);
  };

  $('.js-registration-uploader').each(function() {
    const $uploader = $(this);
    const fieldKey = $uploader.data('fieldKey');
    const extensions = String($uploader.data('extensions')).split(',').filter(Boolean);
    const uploader = new UploaderSDK({
      id: $uploader.attr('id'),
      sdkBaseUri: app.cloudSdkBaseUri,
      disableDataUpload: app.cloudDisableLogReport,
      disableSentry: app.cloudDisableLogReport,
      initUrl: $uploader.data('initUrl'),
      finishUrl: $uploader.data('finishUrl'),
      accept: {
        extensions,
        mimeTypes: mimeTypes(extensions)
      },
      process: {
        common: {
          transcode: false
        }
      },
      fileSingleSizeLimit: Number($uploader.data('sizeLimit')),
      multi: false,
      ui: 'single',
      locale: document.documentElement.lang
    });
    uploaders[fieldKey] = uploader;

    uploader.on('start', () => {
      uploading[fieldKey] = true;
      delete files[fieldKey];
      delete uploadedFiles[fieldKey];
      const $field = $uploader.closest('.registration-form-field');
      $field.removeClass('is-uploaded');
      $field.find('.js-upload-result').addClass('hidden');
      clearFieldError($field);
    });

    uploader.on('error', error => {
      uploading[fieldKey] = false;
      showFieldError(
        $uploader.closest('.registration-form-field'),
        uploadErrorMessage(error, $uploader)
      );
    });

    uploader.on('file.finish', file => {
      const fileId = Number(file.fileId || file.id);
      if (!fileId) {
        uploading[fieldKey] = false;
        showFieldError($uploader.closest('.registration-form-field'), $form.data('submitError'));
        return;
      }

      ajax({
        type: 'POST',
        url: $uploader.data('claimUrl'),
        global: false,
        contentType: 'application/json',
        data: JSON.stringify({
          schemaHash: $uploader.data('schemaHash'),
          fieldKey,
          fileId
        })
      }).then(result => {
        uploading[fieldKey] = false;
        files[fieldKey] = result.fileId;
        uploadedFiles[fieldKey] = file;
        const $field = $uploader.closest('.registration-form-field');
        $field.addClass('is-uploaded');
        $field.find('.js-registration-uploader-wrap').addClass('hidden');
        $field.find('.js-upload-result-name').text(result.name || $form.data('uploadSuccess'));
        $field.find('.js-upload-result').removeClass('hidden');
      }).catch(response => {
        uploading[fieldKey] = false;
        const error = response.responseJSON && response.responseJSON.error;
        showFieldError(
          $uploader.closest('.registration-form-field'),
          (error && error.message) || $form.data('submitError')
        );
      });
    });
  });

  document.addEventListener('change', event => {
    const input = event.target;
    if (!input || input.type !== 'file' || !input.files || !input.files.length) {
      return;
    }
    const $uploader = $(input).closest('.js-registration-uploader');
    if (!$uploader.length) {
      return;
    }

    const file = input.files[0];
    const limitMb = fileSizeLimitMb(file.name, $uploader);
    const $field = $uploader.closest('.registration-form-field');
    clearFieldError($field);
    if (limitMb > 0 && file.size > limitMb * 1024 * 1024) {
      event.preventDefault();
      event.stopImmediatePropagation();
      input.value = '';
      showFieldError($field, String($uploader.data('fileSizeMessage')).replace('%size%', limitMb));
    }
  }, true);

  $form.on('click', '.js-registration-upload-remove', function() {
    const $field = $(this).closest('.registration-form-field');
    const fieldKey = $field.data('fieldKey');
    if (uploadedFiles[fieldKey]) {
      uploaders[fieldKey].remove(uploadedFiles[fieldKey]);
    }
    delete files[fieldKey];
    delete uploadedFiles[fieldKey];
    $field.removeClass('is-uploaded');
    $field.find('.js-upload-result').addClass('hidden');
    $field.find('.js-upload-result-name').text('');
    $field.find('.js-registration-uploader-wrap').removeClass('hidden');
    clearFieldError($field);
  });

  $form.on('input change', '.registration-form-field :input', function() {
    clearFieldError($(this).closest('.registration-form-field'));
  });

  $form.on('change', '.js-registration-consent', function() {
    if ($(this).prop('checked')) {
      clearFieldError($(this).closest('.registration-consent'));
    }
  });

  $form.on('submit', event => {
    event.preventDefault();
    clearErrors();

    if (!validateForm()) {
      return;
    }

    const $button = $form.find('.js-registration-submit');
    const originalText = $button.text();
    $button.prop('disabled', true).text($form.data('submittingText'));

    ajax({
      type: 'POST',
      url: $form.data('recordUrl'),
      global: false,
      contentType: 'application/json',
      data: JSON.stringify({
        schemaHash: $form.data('schemaHash'),
        values: collectValues(),
        files,
        consent: true
      })
    }).then(record => {
      const recordUrl = String($form.data('recordUrlTemplate'))
        .replace('REG-000000-000000', encodeURIComponent(record.recordNo));
      const $success = $('<div class="registration-apply-state registration-apply-state--success"></div>');
      $('<h2></h2>').text($form.data('successTitle')).appendTo($success);
      $('<p></p>')
        .text(String($form.data('successDescription')).replace('%recordNo%', record.recordNo))
        .appendTo($success);
      $('<a class="btn btn-primary"></a>').attr('href', recordUrl).text($form.data('viewRecordText')).appendTo($success);
      $form.replaceWith($success);
    }).catch(response => {
      const error = response.responseJSON && response.responseJSON.error;
      $form.find('.registration-form-alert')
        .text(error && error.message ? error.message : $form.data('submitError'))
        .removeClass('hidden');
      $button.prop('disabled', false).text(originalText);
    });
  });

  function collectValues() {
    const values = {};
    $form.find('.registration-form-field').each(function() {
      const $field = $(this);
      const key = $field.data('fieldKey');
      const type = $field.data('fieldType');
      if (type === 'file') {
        return;
      }

      let value;
      if (type === 'checkbox') {
        value = $field.find('input:checked').map((index, input) => input.value).get();
      } else if (type === 'radio') {
        value = $field.find('input:checked').val();
      } else {
        value = $field.find('[name]').val();
      }

      if (value === undefined || value === '' || (Array.isArray(value) && !value.length)) {
        return;
      }
      if (type === 'number') {
        value = Number(value);
      } else if (type === 'datetime') {
        value = new Date(value).toISOString();
      }
      values[key] = value;
    });

    return values;
  }

  function validateForm() {
    let valid = true;
    $form.find('.registration-form-field').each(function() {
      const $field = $(this);
      if (!$field.data('required')) {
        return;
      }
      const key = $field.data('fieldKey');
      const type = $field.data('fieldType');
      let hasValue = true;
      if (type === 'file') {
        hasValue = Boolean(files[key]);
      } else if (type === 'radio' || type === 'checkbox') {
        hasValue = $field.find('input:checked').length > 0;
      } else {
        hasValue = Boolean(String($field.find('[name]').val() || '').trim());
      }
      if (!hasValue) {
        showFieldError($field, type === 'file' ? $form.data('fileRequiredMessage') : $form.data('requiredMessage'));
        valid = false;
      }
    });

    $form.find('.registration-form-field').each(function() {
      const $field = $(this);
      if ($field.hasClass('has-error')) {
        return;
      }
      const element = $field.find('input, select, textarea').get(0);
      if (!element || (!element.value && !element.validity.badInput) || element.checkValidity()) {
        return;
      }
      showFieldError($field, fieldValidationMessage(element));
      valid = false;
    });

    Object.keys(uploading).filter(key => uploading[key]).forEach(key => {
      showFieldError(
        $form.find(`.registration-form-field[data-field-key="${key}"]`),
        $form.data('uploadingMessage')
      );
      valid = false;
    });
    if (!$form.find('.js-registration-consent').prop('checked')) {
      showFieldError($form.find('.registration-consent'), $form.data('consentMessage'));
      valid = false;
    }

    if (!valid) {
      focusFirstError();
    }

    return valid;
  }

  function clearErrors() {
    $form.find('.registration-form-alert, .registration-field-error').addClass('hidden').text('');
    $form.find('.has-error').removeClass('has-error');
    $form.find('[aria-invalid="true"]').removeAttr('aria-invalid');
  }

  function showFieldError($field, message) {
    $field.addClass('has-error');
    $field.find(':input').attr('aria-invalid', 'true');
    $field.find('.registration-field-error').first().text(message).removeClass('hidden');
  }

  function clearFieldError($field) {
    $field.removeClass('has-error');
    $field.find(':input').removeAttr('aria-invalid');
    $field.find('.registration-field-error').first().addClass('hidden').text('');
  }

  function fileSizeLimitMb(filename, $uploader) {
    const extension = String(filename).split('.').pop().toLowerCase();
    return Number($uploader.data(videoExtensions.includes(extension) ? 'videoSizeLimit' : 'documentSizeLimit'));
  }

  function uploadErrorMessage(error, $uploader) {
    const code = typeof error === 'string' ? error : error && (error.error || error.code || error.type);
    if (['F_EXCEED_SIZE', 'Q_EXCEED_SIZE_LIMIT'].includes(code)) {
      const maxBytes = Number($uploader.data('sizeLimit'));
      const limitMb = Math.round(maxBytes / 1024 / 1024);
      return String($uploader.data('fileSizeMessage')).replace('%size%', limitMb);
    }
    if (code === 'Q_TYPE_DENIED') {
      return $uploader.data('fileTypeMessage');
    }

    return (error && error.message) || $form.data('submitError');
  }

  function fieldValidationMessage(element) {
    if (element.validity.typeMismatch && element.type === 'email') {
      return $form.data('emailInvalidMessage');
    }
    if (element.validity.badInput || element.validity.rangeUnderflow || element.validity.rangeOverflow || element.validity.stepMismatch) {
      return $form.data('numberInvalidMessage');
    }

    return $form.data('invalidMessage');
  }

  function focusFirstError() {
    const $firstError = $form.find('.has-error:visible').first();
    if (!$firstError.length) {
      return;
    }
    $firstError.get(0).scrollIntoView({behavior: 'smooth', block: 'center'});
    const $input = $firstError.find(':input:visible').first();
    if ($input.length && $firstError.data('fieldType') !== 'file') {
      $input.trigger('focus');
    }
  }
}

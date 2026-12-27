export const DEFAULT_CKEDITOR_DATA = Object.freeze({
  publicPath: '/static-dist/libs/es-ckeditor/ckeditor.js',
  fileSingleSizeLimit: 10,
  filebrowserImageUploadUrl: '',
  filebrowserImageDownloadUrl: '',
  language: 'zh-cn',
  jqueryPath: '/static-dist/libs/jquery/dist/jquery.min.js'
});

/**
 * Merge caller-supplied CKEditor config onto self-hosted defaults while
 * preserving defaults when hidden DOM inputs resolve to undefined/empty.
 */
export function mergeCKEditorData(customData = {}) {
  const sanitized = {};

  if (customData && typeof customData === 'object') {
    Object.keys(customData).forEach(key => {
      const value = customData[key];
      if (value !== undefined && value !== null && value !== '') {
        sanitized[key] = value;
      }
    });
  }

  return Object.assign({}, DEFAULT_CKEDITOR_DATA, sanitized);
}

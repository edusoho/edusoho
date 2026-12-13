import Chooser from './chooser';
import notify from 'common/notify';
import { Browser } from 'common/utils';

export default class UploaderChooser extends Chooser {
  constructor(element) {
    super();
    this.element = $(element);
    this._sdk = undefined;
    console.info('[file-chooser][upload] constructor', {
      panelLength: this.element.length,
      tagsLength: this.element.find('[name="tags"]').length,
      hasSelect2: Boolean($.fn && $.fn.select2),
    });
    this._initTagSelect2();
    this._initSdk()
      ._bindEvent();
  }

  _initTagSelect2() {
    let $tags = this.element.find('[name="tags"]');
    if (!$tags.length) {
      console.info('[file-chooser][upload] tags input not found');
      return this;
    }

    if (!$.fn || !$.fn.select2) {
      console.error('[file-chooser][upload] select2 plugin missing');
      return this;
    }

    if (!$tags.data('url')) {
      console.warn('[file-chooser][upload] tags input missing data-url');
      return this;
    }

    if ($tags.data('select2')) {
      console.info('[file-chooser][upload] tags select2 already initialized');
      return this;
    }

    console.info('[file-chooser][upload] init tags select2', {
      visible: $tags.is(':visible'),
      value: $tags.val(),
      dataUrl: $tags.data('url'),
    });

    try {
      $tags.select2({
        ajax: {
          url: $tags.data('url'),
          dataType: 'json',
          quietMillis: 100,
          data: function (term) {
            return {
              q: term,
              page_limit: 10
            };
          },
          results: function (data) {
            return {results: data};
          }
        },
        initSelection: function (element, callback) {
          var id = $(element).val();
          if (id !== "") {
            $.ajax($tags.data('url'), {
              data: {
                id: id
              },
              dataType: "json"
            }).done(function (data) {
              callback(data);
            });
          }
        },
        formatResult: function (item) {
          return item.name;
        },
        formatSelection: function (item) {
          return item.name;
        },
        dropdownCssClass: "bigdrop",
        escapeMarkup: function (m) {
          return m;
        },
        multiple: true,
        width: '90%',
        createSearchChoice: function(term, data) {
          if ($(data).filter(function() {
            return this.name.localeCompare(term) === 0;
          }).length === 0) {
            return {
              id: term,
              name: term
            };
          }
        },
        maximumSelectionSize: 20
      });
    } catch (error) {
      console.error('[file-chooser][upload] init tags select2 failed', error);
      return this;
    }

    let $container = $tags.select2('container');
    console.info('[file-chooser][upload] init tags select2 done', {
      containerLength: $container.length,
      containerWidth: $container.width(),
      classes: $container.attr('class'),
    });

    $tags.on('change', () => {
      console.info('[file-chooser][upload] tags changed', $tags.val());
    });

    return this;
  }

  _initSdk() {
    if (this._sdk !== undefined) {
      return this;
    }

    let $uploader = this.element.find('#uploader-container');
    const uploaderAccpet = $uploader.data('accept');
    const currentType = $uploader.data('uploadType');
    if (currentType == 'video') {
      const isSupportM4V = (Browser.ie10 || Browser.ie11 || Browser.edge || Browser.firefox);
      const extraMime = isSupportM4V ? '.flv, .m4v': '.flv';
      uploaderAccpet.mimeTypes.push(extraMime);
    }

    const process = this._getUploadProcess();
    console.info('[file-chooser][upload] init sdk', {
      uploaderLength: $uploader.length,
      currentType,
      process,
    });

    this._sdk = new UploaderSDK({
      id: $uploader.attr('id'),
      sdkBaseUri: app.cloudSdkBaseUri,
      disableDataUpload: app.cloudDisableLogReport,
      disableSentry: app.cloudDisableLogReport,
      initUrl: $uploader.data('initUrl'),
      finishUrl: $uploader.data('finishUrl'),
      accept: uploaderAccpet,
      process,
      ui: 'single',
      locale: document.documentElement.lang
    });

    return this;
  }

  _bindEvent() {
    this.element.on('change', '.js-upload-params', (event) => {
      console.info('[file-chooser][upload] upload params changed', {
        name: $(event.currentTarget).attr('name'),
        value: $(event.currentTarget).val(),
      });
      this._sdk.setProcess(this._getUploadProcess());
    });

    this._sdk.on('file.finish', file => this._onFileUploadFinish(file));

    this._sdk.on('error', (error) => {
      notify('danger', error.message);
    });

    this._sdk.on('start', file => this.emit('start', file));

    return this;
  }

  _getUploadProcess() {

    let video = this.element.find('.js-upload-params').get().reduce((prams, dom) => {
      let $dom = $(dom);
      if ($dom.is('select')) {
        prams[$dom.attr('name')] = $dom.find('option:selected').val();
      } else {
        prams[$dom.attr('name')] = $dom.val();
      }
      return prams;
    }, {});

    let uploadProcess = {
      video,
      document: {
        type: 'html',
      },
    };
    const $supportMobileDom = this.element.find('[name=support_mobile]');
    if ($supportMobileDom.length > 0) {
      uploadProcess.common = {
        supportMobile: $supportMobileDom.val(),
      };
    }
    console.info('[file-chooser][upload] upload process', uploadProcess);
    return uploadProcess;
  }

  _saveTags(fileId) {
    const tagSaveUrl = this.element.find('.js-upload-tag-save-url').val();
    const $tags = this.element.find('[name="tags"]');
    const tags = $tags.val();

    if (!tagSaveUrl || !fileId || !tags || !tags.length) {
      console.info('[file-chooser][upload] skip save tags', {
        tagSaveUrl,
        fileId,
        tags,
      });
      return $.Deferred().resolve().promise();
    }

    const data = {
      fileIds: String(fileId),
      tags: Array.isArray(tags) ? tags.join(',') : tags,
    };

    console.info('[file-chooser][upload] save tags', {
      tagSaveUrl,
      ...data,
    });

    return $.ajax({
      type: 'POST',
      url: tagSaveUrl,
      data,
    }).done((response) => {
      console.info('[file-chooser][upload] save tags done', response);
    }).fail((error) => {
      console.error('[file-chooser][upload] save tags failed', error);
    });
  }

  _onFileUploadFinish(uploadFile) {
    const file = {
      source: 'self',
      id: uploadFile.fileId,
      name: uploadFile.name,
      ext: uploadFile.ext,
      hashId: uploadFile.initResponse.hashId,
      globalId: uploadFile.globalId,
      length: uploadFile.length ? uploadFile.length : 0,
    };

    let placeFileName = (name) => {
      $('[data-role="placeholder"]').html(name);
    };

    let placeMediaAttr = (file) => {
      if (file.length !== 0 && file.length !== undefined) {
        let $minute = $('#minute');
        let $second = $('#second');
        let length = parseInt(file.length);
        let minute = parseInt(length / 60);
        let second = length % 60;
        $minute.val(minute);
        $second.val(second);
        file.minute = minute;
        file.second = second;
      }

      $('[name="media"]').val(JSON.stringify(file));
    };

    this._saveTags(file.id).always(() => {
      this.emit('select', file);
      placeFileName(file.name);
      placeMediaAttr(file);
    });
  }
}

import Chooser from './chooser';

class MaterialLibChoose extends Chooser {

  constructor($container) {
    super();
    this.container = $container;
    this.loadShareingContacts = false;
    this._init();
    this._initEvent();
  }

  _init() {
    this._ensureTagSelect();
    this._loadList();
  }

  _ensureTagSelect() {
    let $tags = this.container.find('#materialTags');
    if (!$tags.length) {
      return;
    }

    let select2 = $tags.data('select2');
    if (select2) {
      let $select2Container = $tags.select2('container');
      if ($select2Container.length && $select2Container.width() > 0) {
        return;
      }
      $tags.select2('destroy');
    }

    this._initTagSelect($tags);
  }

  _initTagSelect($tags) {
    $tags.select2({
      ajax: {
        url: $tags.data('url') + '#',
        dataType: 'json',
        quietMillis: 100,
        data: function(term, page) {
          return {
            q: term,
            page_limit: 100
          };
        },
        results: function(data) {
          var results = [{id: "0", name: "--选择标签--"}];
          $.each(data, function(index, item) {
            results.push({
              id: item.id,
              name: item.name
            });
          });
          return {
            results: results
          };
        }
      },
      formatSelection: function(item) {
        return item.name;
      },
      formatResult: function(item) {
        return item.name;
      },
      width: '100%',
      multiple: false,
      locked: true,
      placeholder: Translator.trans('--选择标签--'),
      maximumSelectionSize: 100,
    });
  }

  _initEvent() {
    $(this.container).on('change', '#materialType',this._switchFileSourceSelect.bind(this));
    $(this.container).on('click', '#materialTags',this._switchTags.bind(this));
    $(this.container).on('click', '.js-material-type', this._switchFileSource.bind(this));
    $(this.container).on('click', '.js-browser-search', this._filterByFileName.bind(this));
    $(this.container).on('click', '.pagination a', this._paginationList.bind(this));
    $(this.container).on('click', '.file-browser-item', this._onSelectFile.bind(this));
    $(this.container).on('change', 'input[name="fileCategoryId"]',this._loadList.bind(this));
    $(document).on('shown.bs.tab', '#material a[href=\"#chooser-material-panel\"]', () => this._ensureTagSelect());
  }

  _loadList() {
    let url = this.container.find('.js-browser-search').data('url');
    $.get(url, this._getParams(), html => {
      this.container.find('.js-material-list').html(html);
    });
  }

  _getParams() {
    let params = {};
    this.container.find('.js-material-lib-search-form input[type=hidden]').each(function() {
      params[$(this).attr('name')] = $(this).val();
    });
    return params;
  }

  _paginationList(event) {
    event.stopImmediatePropagation();
    event.preventDefault();

    let page = this._getUrlParameter($(event.currentTarget).attr('href'), 'page');
    this.container.find('input[name=page]').val(page);
    this._loadList();
  }

  _switchTags(event) {
    let that = event.currentTarget;
    this.container.find('input[name=tagId]').val($(that).val());
    this._loadList();
  }


  _switchFileSourceSelect(event) {
    let that = event.currentTarget;
    this.container.find('input[name=sourceFrom]').val($(that).val());
    this.container.find('input[name=page]').val(1);
    switch ($(that).val()) {
      case 'upload':
        this.container.find('.js-file-name-group').removeClass('hidden');
        this.container.find('.js-file-owner-group').addClass('hidden');
        break;
      case 'shared':
        this._loadSharingContacts.call(this, $(that).data('sharingContactsUrl'));
        this.container.find('.js-file-name-group').removeClass('hidden');
        this.container.find('.js-file-owner-group').addClass('hidden');
        break;
      default:
        this.container.find('.js-file-name-group').removeClass('hidden');
        this.container.find('.js-file-owner-group').addClass('hidden');
        break;
    }
    this._loadList();
  }

  _switchFileSource(event) {
    let that = event.currentTarget;
    var type = $(that).data('type');
    $(that).addClass('active').siblings().removeClass('active');
    this.container.find('input[name=sourceFrom]').val(type);
    this.container.find('input[name=page]').val(1);
    switch (type) {
    case 'my':
      this.container.find('.js-file-name-group').removeClass('hidden');
      this.container.find('.js-file-owner-group').addClass('hidden');
      break;
    case 'sharing':
      this._loadSharingContacts.call(this, $(that).data('sharingContactsUrl'));
      this.container.find('.js-file-name-group').removeClass('hidden');
      this.container.find('.js-file-owner-group').addClass('hidden');
      break;
    default:
      this.container.find('.js-file-name-group').removeClass('hidden');
      this.container.find('.js-file-owner-group').addClass('hidden');
      break;
    }
    this._loadList();
  }

  _loadSharingContacts(url) {
    if (this.loadShareingContacts == true) {
      console.error('teacher list has been loaded');
      return;
    }
    $.get(url, function(teachers) {
      if (Object.keys(teachers).length > 0) {
        var html = `<option value=''>${Translator.trans('activity.manage.choose_teacher_hint')}</option>`;
        $.each(teachers, function(i, teacher) {
          html += `<option value='${teacher.id}'>${teacher.nickname} </option>`;
        });

        this.container.find('.js-file-owner').html(html);
      }

    }.bind(this), 'json');
    this.loadShareingContacts = true;
  }


  _filterByFileName() {
    this.container.find('input[name=keyword]').val(this.container.find('.js-file-name').val());
    this._loadList();
  }


  _onSelectFile(event) {
    $('.file-browser-item').removeClass('active');
    var $that = $(event.currentTarget).addClass('active');
    var file = $that.data();
    $('[data-role="placeholder"]').html(file.name);
    this.emit('select', file);
  }

}

export default MaterialLibChoose;

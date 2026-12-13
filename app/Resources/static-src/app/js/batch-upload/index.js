import BatchCreate from 'app/js/course-manage/batch-create/batch-create.js';

let batchCreate = new BatchCreate({
  element: '#uploader-container',
});

let $el = $('#uploader-container');
let $tags = $el.closest('.modal').find('[name="tags"]');

$tags.select2({
  ajax: {
    url: $tags.data('url'),
    dataType: 'json',
    quietMillis: 100,
    data: function (term, page) {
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

$el.closest('.modal').on('hide.bs.modal', () => {
  let fileIds = batchCreate.getFileIds();
  let $btn = $el.closest('.modal').find('.btn-primary');
  let url = $btn.data('url');
  let $currentTags = $el.closest('.modal').find('[name="tags"]');
  let tags = $currentTags.val();
  console.log('fileIds', fileIds);
  console.log('tags', tags);
  console.log('$tags', $currentTags);
  if (fileIds.length > 0 && tags && tags.length > 0) {
    $.ajax({
      type: 'POST',
      url: url,
      data: {fileIds: fileIds.join(','), tags: tags},
      async: false,
      success: function() {
        console.log('tags saved');
      }
    });
  }
  window.location.reload();
});

import BatchCreate from './batch-create';

let batchCreate = new BatchCreate({
  element: '#uploader-container',
});

// 初始化标签 select2 组件
let $el = $('#uploader-container');
let $tags = $el.closest('.modal').find('[name="tags"]');

if ($tags.length > 0) {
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
    width: '100%',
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
}
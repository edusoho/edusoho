define(function(require, exports, module) {
  require('jquery.select2-css');
  require('jquery.select2');

  exports.init = function() {
    var $select = $('select#associatedStaffIds');
    if (!$select.length || !$.fn.select2) {
      return;
    }

    var selectedStaff = $.map($select.find('option:selected'), function(option) {
      return {id: option.value, text: $(option).text()};
    });
    var $input = $('<input type="hidden" id="associatedStaffIds">');

    $select.attr('id', 'associatedStaffIdsValue').hide().after($input);
    $input.select2({
      width: '100%',
      multiple: true,
      maximumSelectionSize: 5,
      placeholder: $select.data('placeholder'),
      ajax: {
        url: $select.data('url'),
        dataType: 'json',
        quietMillis: 200,
        data: function(term, page) {
          return {q: term, page: page, page_limit: 10};
        },
        results: function(data) {
          return data;
        }
      },
      formatResult: function(item) {
        return item.text;
      },
      formatSelection: function(item) {
        return item.text;
      }
    });
    $input.select2('data', selectedStaff);
    $input.on('change', function() {
      var staff = $input.select2('data') || [];
      $select.empty();
      $.each(staff, function(index, item) {
        $('<option></option>')
          .val(item.id)
          .text(item.text)
          .prop('selected', true)
          .appendTo($select);
      });
    });
  };

  exports.confirmCurrentUserAssignment = function() {
    var $select = $('#associatedStaffIdsValue, select#associatedStaffIds').first();
    var currentUserId = String($select.data('currentUserId') || '');
    if (!currentUserId) {
      return true;
    }

    var selectedIds = $.map($select.val() || [], function(id) {
      return String(id);
    });

    return $.inArray(currentUserId, selectedIds) !== -1 || window.confirm($select.data('unassignedConfirm'));
  };
});

import notify from 'common/notify';
import BatchSelect from 'app/common/widget/batch-select';

let $list = $('#course-student-list');
new BatchSelect($list);

$list.on('click', '.student-remove', function () {
  let $tr = $(this).parents('tr');
  let user_name = $('.student-remove').data('user');
  if (!confirm(Translator.trans('classroom_manage.student_manage_remove_hint', { username: user_name }))) {
    return;
  }

  $.post($(this).data('url'), function (response) {
    if (response.code === 'error') {
      notify('danger', Translator.trans(response.message, {username: user_name}));
    } else {
      notify('success', Translator.trans('classroom_manage.student_manage_remove_success_hint', { username: user_name }));
      $tr.remove();
    }
  }).error(function () {
    notify('danger', Translator.trans('classroom_manage.student_manage_remove_failed_hint', { username: user_name }));
  });
});

// 导出旁听生功能
$('#export-students-btn').on('click', function () {
  let $btn = $(this);
  let datasUrl = $btn.data('datas-url');
  
  if (!datasUrl) {
    notify('danger', Translator.trans('classroom.student_export_failed'));
    return;
  }
  
  // 设置按钮加载状态
  $btn.button('loading');
  
  // 调用导出数据接口
  $.ajax({
    url: datasUrl,
    type: 'GET',
    success: function (response) {
      $btn.button('reset');
      // 如果返回文件名，跳转到下载链接
      if (response && response.fileName) {
        let baseUrl = $btn.data('url');
        let connector = baseUrl.includes('?') ? '&' : '?';
        let downloadUrl = baseUrl + connector + 'fileName=' + encodeURIComponent(response.fileName);
        window.location.href = downloadUrl;
      } else {
        // 直接跳转到导出URL
        window.location.href = datasUrl;
      }
    },
    error: function () {
      $btn.button('reset');
      notify('danger', Translator.trans('classroom.student_export_failed'));
    }
  });
});
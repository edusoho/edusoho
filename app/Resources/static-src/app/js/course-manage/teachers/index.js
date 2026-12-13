import ReactDOM from 'react-dom';
import React from 'react';
import PersonaMultiInput from 'app/common/component/persona-multi-input';

ReactDOM.render( 
  <PersonaMultiInput 
    addable={true}  
    dataSource= {$('#course-teachers').data('init-value')}  
    outputDataElement='teachers' 
    inputName="ids[]"
    searchable={{enable:true,url:$('#course-teachers').data('query-url') + '?q='}} 
  />,
  document.getElementById('course-teachers')
);

$('[data-toggle="tooltip"]').tooltip({
  html: true,
});

$('.js-btn-save').on('click', function(event){
  const teachersValue = $('input[name=teachers]').val();
  if (teachersValue === '[]') {
    cd.message({ type: 'warning', message: Translator.trans('course.manage.min_teacher_num_error_hint')});
    return;
  }

  const canceledTeacherIds = ($('#course-teachers').data('init-value') || [])
    .filter(teacher => teacher.isCanceledTeacherRoles)
    .map(teacher => `${teacher.id}`);
  const teachers = JSON.parse(teachersValue);
  const hasVisibleCanceledTeacher = teachers.some(teacher => teacher.isVisible == 1 && canceledTeacherIds.indexOf(`${teacher.id}`) > -1);
  if (hasVisibleCanceledTeacher) {
    cd.message({ type: 'warning', message: Translator.trans('course.manage.invalid_teacher_visible_error_hint') });
    return;
  }

  $('#teachers-form').submit();
});

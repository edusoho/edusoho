define(function(require, exports, module) {

    var Validator = require('bootstrap.validator');
    require('common/validator-rules').inject(Validator);
    var Notify = require('common/bootstrap-notify');
    require('es-ckeditor');
    var AssociatedStaffSelect = require('./associated-staff-select');

    exports.run = function() {
        AssociatedStaffSelect.init();

        // group: 'course'
        var editor = CKEDITOR.replace('about', {
            toolbar: 'Simple',
            filebrowserImageUploadUrl: $('#about').data('imageUploadUrl')
        });

        var $modal = $('#user-edit-form').parents('.modal');

        var validator = new Validator({
            element: '#user-edit-form',
            autoSubmit: false,
             failSilently: true,
            onFormValidated: function(error, results, $form) {
                if (error) {
                    return false;
                }
                if (!AssociatedStaffSelect.confirmCurrentUserAssignment()) {
                    return false;
                }
                $('#edit-user-btn').button('submiting').addClass('disabled');

                $.post($form.attr('action'), $form.serialize(), function(response) {
                    $modal.modal('hide');
                    if (response && response.currentUserAssigned === false) {
                        Notify.warning(Translator.trans('admin.user.associated_staff.current_user_unassigned'));
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        Notify.success(Translator.trans('admin.user.edit_user_profile_success_hint'));
                    }
                }).error(function(){
                    Notify.danger(Translator.trans('admin.user.edit_user_profile_error_hint'));
                });
            }
        });

        validator.on('formValidate', function(elemetn, event) {
            editor.updateElement();
        });


        validator.addItem({
            element: '[name="truename"]',
            rule: 'truename byte_minlength{min:4} byte_maxlength{max:36}'
        });

        validator.addItem({
            element: '[name="qq"]',
            rule: 'qq'
        });

        validator.addItem({
            element: '[name="weibo"]',
            rule: 'url',
            errormessageUrl: Translator.trans('admin.user.valid_weibo_address_input.message')
        });

        validator.addItem({
            element: '[name="site"]',
            rule: 'url',
            errormessageUrl: Translator.trans('admin.user.valid_site_address_input.message')
        });

        validator.addItem({
            element: '[name="mobile"]',
            rule: 'phone'
        });

        validator.addItem({
            element: '[name="idcard"]',
            rule: 'maxlength{max:50} only_alphanumeric'
        });

        for(var i=1;i<=5;i++){
             validator.addItem({
             element: '[name="intField'+i+'"]',
             rule: 'int'
             });

             validator.addItem({
            element: '[name="floatField'+i+'"]',
            rule: 'float'
            });

             validator.addItem({
            element: '[name="dateField'+i+'"]',
            rule: 'date'
             });
        }

        };

});

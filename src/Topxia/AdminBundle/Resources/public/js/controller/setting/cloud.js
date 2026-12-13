define(function(require, exports, module) {
    require('echarts');

    var Notify = require('common/bootstrap-notify');
    var Uploader = require('upload');
    require('new-uploader');
    var Validator = require('bootstrap.validator');
    require('common/validator-rules').inject(Validator);

    exports.run = function() {

        $("[data-toggle='popover']").popover();

        var mobileSupportVal = $('input[name="support_mobile"]:checked').val();

        var $form = $("#cloud-setting-form");
        var uploader = new Uploader({
            trigger: '#cloud-video-watermark-upload',
            name: 'watermark',
            action: $('#cloud-video-watermark-upload').data('url'),
            data: {'_csrf_token': $('meta[name=csrf-token]').attr('content') },
            accept: 'image/png,image/jpg,image/jpeg,imge/bmp,image/gif',
            error: function(file) {
                Notify.danger(Translator.trans('admin.setting.cloud.upload_cloud_video_watermark_error_hint'));
            },
            success: function(response) {
                response = $.parseJSON(response);
                $("#cloud-video-watermark-container").html('<img style="max-width: 400px;" src="' + response.url + '">');
                $form.find('[name=video_watermark_image]').val(response.path);
                $("#cloud-video-watermark-remove").show();
                Notify.success(Translator.trans('admin.setting.cloud.upload_cloud_video_watermark_success_hint'));
            }
        });

        $("#cloud-video-watermark-remove").on('click', function(){
            if (!confirm(Translator.trans('admin.setting.cloud.delete_cloud_video_watermark_hint'))) return false;
            var $btn = $(this);
            $.post($btn.data('url'), function(){
                $("#cloud-video-watermark-container").html('');
                $form.find('[name=video_watermark_image]').val('');
                $btn.hide();
                Notify.success(Translator.trans('admin.setting.cloud.delete_cloud_video_watermark_success_hint'));
            }).error(function(){
                Notify.danger(Translator.trans('admin.setting.cloud.delete_cloud_video_watermark_fail_hint'));
            });
        });

        var uploader = new Uploader({
            trigger: '#cloud-video-embed-watermark-upload',
            name: 'watermark',
            action: $('#cloud-video-embed-watermark-upload').data('url'),
            data: {'_csrf_token': $('meta[name=csrf-token]').attr('content') },
            accept: 'image/png,image/jpg,image/jpeg,imge/bmp,image/gif',
            error: function(file) {
                Notify.danger(Translator.trans('admin.setting.cloud.upload_cloud_video_embed_watermark_fail_hint'));
            },
            success: function(response) {
                response = $.parseJSON(response);
                $("#cloud-video-embed-watermark-container").html('<img src="' + response.url + '">');
                $form.find('[name=video_embed_watermark_image]').val(response.path);
                $("#cloud-video-embed-watermark-remove").show();
                Notify.success(Translator.trans('admin.setting.cloud.upload_cloud_video_embed_watermark_success_hint'));
            }
        });
        $("#cloud-video-embed-watermark-remove").on('click', function(){
            if (!confirm(Translator.trans('admin.setting.cloud.delete_cloud_video_embed_watermark_hint'))) return false;
            var $btn = $(this);
            $.post($btn.data('url'), function(){
                $("#cloud-video-embed-watermark-container").html('');
                $form.find('[name=video_embed_watermark_image]').val('');
                $btn.hide();
                Notify.success(Translator.trans('admin.setting.cloud.delete_cloud_video_embed_watermark_success_hint'));
            }).error(function(){
                Notify.danger(Translator.trans('admin.setting.cloud.delete_cloud_video_embed_watermark_fail_hint'));
            });
        });


        $('.video-watermark-property-tips')
          .popover({
            html: true,
            placement: 'top',
            trigger: 'hover',
            animation:true,
            container:'body'
        });

        var $uploadPanel = $('#upload-panel');
        var $headLeaderUploader = $uploadPanel.find('#balloon-uploader');
        var headLeaderUploader = null;

        initUploader();

        $uploadPanel.find('.head-leader-edit .edit-btn').on('click', function() {
            $uploadPanel.find('.file-chooser-main').show();
            $uploadPanel.find('.head-leader-edit').hide();

            if (headLeaderUploader) {
                headLeaderUploader.reset();
            }
            initUploader();
        });

        function initUploader()
        {
            if (headLeaderUploader || !$headLeaderUploader.length || $headLeaderUploader.is(':hidden')) {
                return;
            }

            headLeaderUploader = new UploaderSDK({
                id: $headLeaderUploader.attr('id'),
                sdkBaseUri: app.cloudSdkBaseUri,
                disableDataUpload: app.cloudDisableLogReport,
                disableSentry: app.cloudDisableLogReport,
                initUrl: $headLeaderUploader.data('initUrl'),
                finishUrl: $headLeaderUploader.data('finishUrl'),
                accept: $headLeaderUploader.data('accept'),
                process: {
                    video: {
                        videoQuality: 'normal',
                        audioQuality: 'normal'
                    }
                },
                fileSingleSizeLimit: $headLeaderUploader.data('fileSingleSizeLimit'),
                fileNumLimit: 1,
                multiple: false,
                responseError: true,
                ui: 'single',
                locale: document.documentElement.lang
            });

            headLeaderUploader.on('file.finish', function(file) {
                if (file) {
                    var $headLeaderEdit = $uploadPanel.find('.head-leader-edit');
                    $headLeaderEdit.find('[data-role=placeholder]').text(file.name);
                    $headLeaderEdit.find('[data-role=waiting-tip]').show();
                    $uploadPanel.find('.file-chooser-main').hide();
                    $headLeaderEdit.show();
                }
            });

            headLeaderUploader.on('error', onUploadError);
            headLeaderUploader.on('file.error', function(file, error) {
                onUploadError(error);
            });
        }

        function onUploadError(error)
        {
            Notify.danger(error && error.message ? error.message : Translator.trans('uploader.status.error'));
        }

        var $cloudVideoUaBlacklist = $('[name="cloud_video_ua_blacklist"]');
        var validator = new Validator({
          element: $form,
          autoSubmit: false,
          onFormValidated: function(error, results, $form) {
            if (error) {
              validator.query($cloudVideoUaBlacklist).execute();
              return false;
            }

            var updateSupportMobile = $('input[name="support_mobile"]:checked').val();

            if (mobileSupportVal == updateSupportMobile) {
                $('#cloud-video-form-btn').button('submiting').addClass('disabled');
                submitForm();
            } else {
              if (updateSupportMobile == 1) {
                $('#change-normal-modal').modal('show');
              } else {
                $('#delete-video-modal').modal('show');
              } 
              return false;
            }
          }
        });

        Validator.addRule('cloudVideoUaBlacklist', function(options) {
          var keywords = {};
          var lines = $.map($(options.element).val().split(/\r\n|\r|\n/), function(line) {
            line = $.trim(line);
            if (!line || keywords[line.toLowerCase()]) {
              return null;
            }

            keywords[line.toLowerCase()] = true;
            return line;
          });

          if (lines.length > 100) {
            return false;
          }

          for (var i = 0; i < lines.length; i++) {
            if (lines[i].length > 200) {
              return false;
            }
          }

          return true;
        }, $cloudVideoUaBlacklist.data('validationMessage'));

        validator.addItem({
          element: '[name="cloud_video_ua_blacklist"]',
          rule: 'cloudVideoUaBlacklist'
        });

        validator.addItem({
            element: '[name="video_fingerprint_time"]',
            required: true,
            rule: 'decimal min{min:0.1} max{max:100}',
            display:Translator.trans('admin.setting.cloud.validate_old.video_fingerprint_time.display')
        });

      validator.addItem({
        element: '[name="video_fingerprint_opacity"]',
        required: true,
        rule: 'decimal min{min:0} max{max:1}',
        display:Translator.trans('admin.setting.cloud.validate_old.video_fingerprint_opacity.display')
      });

        $('input[name="video_fingerprint"]').change(function(){
            if($(this).val() == 1) {
                validator.addItem({
                    element: '[name="video_fingerprint_time"]',
                    required: true,
                    rule: 'decimal min{min:0.1} max{max:100}',
                    display:Translator.trans('admin.setting.cloud.validate_old.video_fingerprint_time.display')
                });
                $('.js-fingerprint-show').show();
            } else {
                validator.removeItem('[name="video_fingerprint_time"]');
                $('.js-fingerprint-show').hide();
            }
        })

        $('input[name="support_mobile"]').change(function(){
          var val = $(this).val();
          if (val == 1) {
            $('.js-normal-mode-tip').removeClass('hidden');
            $('.js-encryption-mode-tip').addClass('hidden');
            $('.js-delete-video-btn').hide();
          } else {
            $('.js-normal-mode-tip').addClass('hidden');
            $('.js-encryption-mode-tip').removeClass('hidden');
            $('.js-delete-video-btn').show();
          }
        })

        $('#delete-video-modal').on('click', 'button', function(){
          var isDelete = $(this).data('delete');
          
          $form.find('input[name="isDeleteMP4"]').val(isDelete);
          submitForm();
        })

        $('#change-normal-modal').on('click', '.js-confirm-submit', function(response){
          submitForm();
        })

        function submitForm()
        {
          $.post($form.attr('action'), $form.serialize(), function(response){
            window.location.reload();
          }).fail(function(xhr){
            $('#cloud-video-form-btn').button('reset').removeClass('disabled');
            var message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : Translator.trans('site.save_error_hint');
            if (xhr.status === 400 && xhr.responseJSON && xhr.responseJSON.message) {
              var $error = $('.js-cloud-video-ua-blacklist-error');
              $error.empty().append($('<span class="text-danger"></span>').text(message)).show();
              $cloudVideoUaBlacklist.closest('.form-group').addClass('has-error');
            }
            Notify.danger(message);
          });
        }

    }

})

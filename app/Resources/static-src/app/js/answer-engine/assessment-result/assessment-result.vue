<template>
  <div id="app" class="ibs-vue">
    <assessment-result
      :metaActivity="metaActivity"
      :answerReport="answerReport"
      :assessment="assessment"
      :answerRecord="answerRecord"
      :answerScene="answerScene"
			:isDownload="isDownload"
      :showCKEditorData="showCKEditorData"
      :showAttachment="showAttachment"
      :cdnHost="cdnHost"
      :previewAttachmentCallback="previewAttachmentCallback"
      :downloadAttachmentCallback="downloadAttachmentCallback"
      :is-error-correction="isErrorCorrection"
      @previewAttachment="previewAttachment"
      @downloadAttachment="downloadAttachment"
      @error-correction="errorCorrection"
    ></assessment-result>
  </div>
</template>

<script>
import { showReviewSaveError } from 'app/common/review-save-error';
import { requestAttachment } from 'app/common/item-attachment';
  export default {
    data() {
      return {
        questionFavorites:[],
        showCKEditorData: {
          publicPath: $('[name=ckeditor_path]').val(),
          filebrowserImageUploadUrl: $('[name=ckeditor_image_upload_url]').val(),
          filebrowserImageDownloadUrl: $('[name=ckeditor_image_download_url]').val(),
          language: document.documentElement.lang === 'zh_CN' ? 'zh-cn' : document.documentElement.lang,
          jqueryPath: $('[name=jquery_path]').val()
        },
        showAttachment: $('[name=show_attachment]').val(),
        cdnHost: $('[name=cdn_host]').val(),
        isErrorCorrection: $('[name=is_error_correction]').val(),
        fileId: 0,
        metaActivity: {},
        isDownload: JSON.parse($('[name=question_bank_attachment_setting]').val()).enable === '1'
      };
    },
    created() {
        const that = this;
        $.ajax({
          url: '/api/answer_record/'+$("[name='answer_record_id']").val(),
          type: 'GET',
          async:false,
          headers:{
            'Accept':'application/vnd.edusoho.v2+json'
          },
          beforeSend(request) {
            request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
          }
        }).done(function (res) {
          that.metaActivity = res.metaActivity;
          that.assessment = res.assessment;
          that.answerReport = res.answer_report;
          that.answerRecord = res.answer_record;
          that.answerScene = res.answer_scene;
        })
    },
    methods: {
      deleteAttachment(fileId, flag) {
        if (flag) {
          this.fileId = fileId;
        }
      },
      previewAttachment(fileId) {
        this.fileId = fileId;
      },
      downloadAttachment(fileId) {
        this.fileId = fileId;
      },
      previewAttachmentCallback() {
        return requestAttachment(this, 'preview', { answerRecordId: $('[name=answer_record_id]').val() });
      },
      downloadAttachmentCallback() {
        return requestAttachment(this, 'download', { answerRecordId: $('[name=answer_record_id]').val() });
      },
      deleteAttachmentCallback() {
        return requestAttachment(this, 'delete', { answerRecordId: $('[name=answer_record_id]').val() });
      },

      errorCorrection(params, complete) {
        const answerRecordId = $("[name='answer_record_id']").val();

        $.ajax({
          url: `/api/answerRecord/${answerRecordId}/fillAnswer`,
          type: 'POST',
          dataType: 'json',
          timeout: 20000,
          headers: {
            'Accept':'application/vnd.edusoho.v2+json'
          },
          data: params,
          beforeSend(request) {
            request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
          }
        }).done(saved => {
          complete(saved === true);
          if (saved !== true) {
            showReviewSaveError(null, 'testpaper_manage.correction_save_failed');
          }
        }).fail(xhr => {
          complete(false);
          showReviewSaveError(xhr, 'testpaper_manage.correction_save_failed');
        });
      }
    }
  }
</script>

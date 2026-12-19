<template>
  <div id="app" class="ibs-vue">
    <div v-if="loadError" class="alert alert-danger" role="alert">{{ loadError }}</div>
    <item-review
      v-else-if="answerRecord"
      :role="role"
      :activity="activity"
      :isDownload="isDownload"
      :metaActivity="metaActivity"
      :assessment="assessment"
      :answerReport="answerReport"
      :answerRecord="answerRecord"
      :answerScene="answerScene"
      :showCKEditorData="showCKEditorData"
      :showAttachment="showAttachment"
      :cdnHost="cdnHost"
      :previewAttachmentCallback="previewAttachmentCallback"
      :downloadAttachmentCallback="downloadAttachmentCallback"
      :media-type="mediaType"
      :finish-type="finishType"
      :submit-list="submitList"
      @cancel="handleCancel"
      @previewAttachment="previewAttachment"
      @downloadAttachment="downloadAttachment"
      @getReviewData="getReviewData"
      @getReviewDataAagin="getReviewDataAagin"
      @view-historical-result="handleViewHistoricalResult"
    ></item-review>
  </div>
</template>

<script>
import notify from 'common/notify';
import { requestAttachment } from 'app/common/item-attachment';
  export default {
    data() {
      return {
        role: $('[name=role]').val(),
        showCKEditorData: {
          publicPath: $('[name=ckeditor_path]').val(),
          filebrowserImageUploadUrl: $('[name=ckeditor_image_upload_url]').val(),
          filebrowserImageDownloadUrl: $('[name=ckeditor_image_download_url]').val(),
          language: document.documentElement.lang === 'zh_CN' ? 'zh-cn' : document.documentElement.lang,
          jqueryPath: $('[name=jquery_path]').val()
        },
        showAttachment: $('[name=show_attachment]').val(),
        cdnHost: $('[name=cdn_host]').val(),
        fileId: 0,
        mediaType: $('[name=media_type]').val(),
        finishType: $('[name=finishType]').val(),
        loadError: '',
        savingReview: false,
        answerRecord: null,
        answerReport: null,
        answerScene: null,
        assessment: null,
        metaActivity: null,
        activity: {},
        submitList: [],
        isDownload: JSON.parse($('[name=question_bank_attachment_setting]').val()).enable === '1'
      };
    },
    created() {
        const that = this;
        $.ajax({
          url: '/api/answer_record/'+$("[name='answer_record_id']").val(),
          type: 'GET',
          headers:{
            'Accept':'application/vnd.edusoho.v2+json'
          },
          beforeSend(request) {
            request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
          }
        }).done(function (res) {
          if (!res || !res.answer_record) {
            that.loadError = Translator.trans('testpaper_manage.review_load_failed');
            return;
          }
          that.activity = res.activity;
          that.metaActivity = res.metaActivity;
          that.answerRecord = res.answer_record;
          if ('finished' == that.answerRecord.status) {
            location.href = $('[name=success_goto_url]').val();
            return;
          }
          that.assessment = res.assessment;
          that.answerReport = res.answer_report;
          that.answerScene = res.answer_scene;
          that.getAnswerRecord();
        }).fail(function (xhr) {
          that.loadError = Translator.trans([401, 403].indexOf(xhr.status) !== -1
            ? 'testpaper_manage.review_permission_denied'
            : 'testpaper_manage.review_load_failed');
        });
    },
    provide() {
      return {
        modeOrigin: 'do'
      }
    },
    methods: {
      getReviewData(reviewReport) {
        return this.saveReview(reviewReport, 'success_goto_url');
      },
      getReviewDataAagin(reviewReport) {
        return this.saveReview(reviewReport, 'success_continue_goto_url');
      },
      saveReview(reviewReport, destination) {
        if (this.savingReview) {
          return;
        }
        this.savingReview = true;
        return $.ajax({
          dataType: 'json',
          url: $("[name='answer_engine_review_url']").val(),
          contentType: 'application/json;charset=utf-8',
          type: 'post',
          data: JSON.stringify(reviewReport),
          beforeSend(request) {
            request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
          }
        }).done(() => {
          location.href = $('[name=' + destination + ']').val();
        }).fail(() => {
          this.savingReview = false;
          notify('danger', Translator.trans('testpaper_manage.review_save_failed'));
        });
      },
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

      getAnswerRecord() {
        const that = this;
        const answerRecordId = $("[name='answer_record_id']").val();
        $.ajax({
          url: `/api/answerRecord/${answerRecordId}/submitList`,
          type: 'GET',
          headers:{
            'Accept':'application/vnd.edusoho.v2+json'
          },
          beforeSend(request) {
            request.setRequestHeader('X-CSRF-Token', $('meta[name=csrf-token]').attr('content'));
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
          }
        }).done(function (res) {
          that.submitList = res;
        });
      },

      handleViewHistoricalResult(params) {
        window.open(`/homework/result/${params.answer_record_id}/show?action=check`);
      },

      handleCancel() {
        location.href = $('[name=goto_back_url]').val();
      }
    }
  }
</script>

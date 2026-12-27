<template>
  <div id="app" class="ibs-vue">
    <scene-report
        cdnHost="cdnHost"
        :assessment="assessment"
        :answerScene="answerScene"
        :isDownload="isDownload"
        :answerSceneReport="answerSceneReport"
        :showCKEditorData="showCKEditorData"
        @previewAttachment="previewAttachment"
        @downloadAttachment="downloadAttachment"
        :previewAttachmentCallback="previewAttachmentCallback"
        :downloadAttachmentCallback="downloadAttachmentCallback"
      ></scene-report>
  </div>
</template>

<script>
import { requestAttachment } from 'app/common/item-attachment';
  export default {
    data() {
      return {
        showCKEditorData: {
          publicPath: $('[name=ckeditor_path]').val(),
          filebrowserImageUploadUrl: $('[name=ckeditor_image_upload_url]').val(),
          filebrowserImageDownloadUrl: $('[name=ckeditor_image_download_url]').val(),
          language: document.documentElement.lang === 'zh_CN' ? 'zh-cn' : document.documentElement.lang,
          jqueryPath: $('[name=jquery_path]').val()
        },
        cdnHost: $('[name=cdn_host]').val(),
        fileId: 0,
        isDownload: JSON.parse($('[name=question_bank_attachment_setting]').val()).enable === '1'
      };
    },
    created() {
        this.assessment = JSON.parse($('[name=assessment]').val());
        this.answerSceneReport = JSON.parse($('[name=answer_scene_report]').val());
        this.answerScene = JSON.parse($('[name=answer_scene]').val());
    },
    methods: {
      previewAttachment(fileId) {
        this.fileId = fileId;
      },
      downloadAttachment(fileId) {
        this.fileId = fileId;
      },
      previewAttachmentCallback() {
        return requestAttachment(this, 'preview', { answerSceneId: this.answerScene && this.answerScene.id });
      },
      downloadAttachmentCallback() {
        return requestAttachment(this, 'download', { answerSceneId: this.answerScene && this.answerScene.id });
      }
    }
  }
</script>

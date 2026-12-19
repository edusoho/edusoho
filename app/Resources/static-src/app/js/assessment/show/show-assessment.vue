<template>
  <div id="app" class="ibs-vue">
    <assessment-preview
      :assessment="assessment"
      :showCKEditorData="showCKEditorData"
      :previewAttachmentCallback="previewAttachmentCallback"
      :downloadAttachmentCallback="downloadAttachmentCallback"
      @previewAttachment="previewAttachment"
      @downloadAttachment="downloadAttachment"
    ></assessment-preview>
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
        fileId: 0,
      };
    },
    provide() {
      return {
        modeOrigin: 'do'
      }
    },
    created() {
      this.assessment = JSON.parse($('[name=assessment]').val());
      this.previewAttachmentTokens = JSON.parse($('[name=preview_attachment_tokens]').val() || '{}');
    },
    methods: {
      previewAttachment(fileId) {
        this.fileId = fileId;
      },
      downloadAttachment(fileId) {
        this.fileId = fileId;
      },
      previewAttachmentCallback() {
        return requestAttachment(this, 'preview', {
          itemBankId: this.assessment && this.assessment.bank_id,
          previewToken: this.previewAttachmentTokens && this.previewAttachmentTokens[this.fileId]
        });
      },
      downloadAttachmentCallback() {
        return requestAttachment(this, 'download', {
          itemBankId: this.assessment && this.assessment.bank_id,
          previewToken: this.previewAttachmentTokens && this.previewAttachmentTokens[this.fileId]
        });
      }
    }
  }
</script>

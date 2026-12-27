<template>
  <div id="app" class="ibs-vue">
    <item-preview
      :item="item"
      :showCKEditorData="showCKEditorData"
      :showAttachment="showAttachment"
      :cdnHost="cdnHost"
      :isDownload="isDownload"
      :previewAttachmentCallback="previewAttachmentCallback"
      :downloadAttachmentCallback="downloadAttachmentCallback"
      @previewAttachment="previewAttachment"
      @downloadAttachment="downloadAttachment"
    ></item-preview>
  </div>
</template>

<script>
import { requestAttachment } from 'app/common/item-attachment';
  export default {
    data() {
      return {
        item: JSON.parse($('[name=item]').val()),
        showCKEditorData: {
          publicPath: $('[name=ckeditor_path]').val(),
          language: document.documentElement.lang === 'zh_CN' ? 'zh-cn' : document.documentElement.lang,
          jqueryPath: $('[name=jquery_path]').val()
        },
        showAttachment: $('[name=show_attachment]').val(),
        cdnHost: $('[name=cdn_host]').val(),
        fileId: 0,
        isDownload: JSON.parse($('[name=question_bank_attachment_setting]').val()).enable === '1'
      }
    },
    provide() {
      return {
        modeOrigin: 'do'
      }
    },
    methods: {
      previewAttachment(fileId) {
        this.fileId = fileId;
      },
      downloadAttachment(fileId) {

        this.fileId = fileId;
      },
      previewAttachmentCallback() {
        return requestAttachment(this, 'preview', { itemBankId: this.item && this.item.bank_id });
      },
      downloadAttachmentCallback() {
        return requestAttachment(this, 'download', { itemBankId: this.item && this.item.bank_id });
      }
    }
  }
</script>

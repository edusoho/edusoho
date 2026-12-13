<template>
  <admin-container>
    <template #title>{{ 'admin.system.real_name_agreement_setting' | trans }}</template>
    <div class="single-content-sec" v-show="!loading">
      <a-form-model ref="ruleForm" :model="form" :rules="rules" :label-col="{ span: 4 }" :wrapper-col="{ span: 14 }">
        <a-form-model-item :label="'admin.system.real_name_agreement' | trans">
          <a-radio-group v-model="form.enabled">
            <a-radio :value="1">{{ 'decorate.turn_on' | trans }}</a-radio>
            <a-radio :value="0">{{ 'decorate.closure' | trans }}</a-radio>
          </a-radio-group>
        </a-form-model-item>
        <a-form-model-item :label="'admin.system.purchase_agreement.title' | trans">
          <a-input v-model="form.title" />
        </a-form-model-item>
        <a-form-model-item :label="'admin.system.purchase_agreement.content' | trans" prop="content">
          <ckeditor ref="ckeditor" />
        </a-form-model-item>
        <a-form-model-item :wrapper-col="{ span: 14, offset: 4 }">
          <a-button type="primary" :loading="saving" :disabled="loading" @click="onSubmit">
            {{ 'admin.system.purchase_agreement.submit' | trans }}
          </a-button>
        </a-form-model-item>
      </a-form-model>
    </div>
  </admin-container>
</template>

<script>
import AdminContainer from 'app/vue/views/layouts/AdminContainer.vue';
import Ckeditor from 'app/vue/components/Ckeditor.vue';
import { RealNameAgreement } from 'common/vue/service';

export default {
  name: 'RealNameAgreementSettings',
  components: { AdminContainer, Ckeditor },
  data() {
    return {
      loading: true,
      saving: false,
      form: { enabled: 0, title: '', content: '' },
      rules: {
        content: [{ validator: (rule, value, callback) => {
          const plainText = $('<div>').html(value).text().replace(/[\s\u00a0\u200b\ufeff]/g, '');
          const hasMedia = /<(img|video|audio|iframe)\b/i.test(value);
          callback(this.form.enabled && !plainText && !hasMedia ? new Error(Translator.trans('admin.system.real_name_agreement.content_empty')) : undefined);
        } }]
      }
    };
  },
  async mounted() {
    try {
      this.form = await RealNameAgreement.get();
      this.$refs.ckeditor.initCkeditor(this.form.content);
      this.loading = false;
    } catch (error) {
      this.$message.error(Translator.trans('admin.system.real_name_agreement.load_failed'));
    }
  },
  methods: {
    onSubmit() {
      if (this.saving || !this.$refs.ckeditor.editor || this.$refs.ckeditor.editor.status !== 'ready') return;
      this.form.content = this.$refs.ckeditor.getData();
      this.$refs.ruleForm.validate(async valid => {
        if (!valid) return;
        this.saving = true;
        try {
          await RealNameAgreement.update({ data: this.form });
          this.form.title = this.form.title.trim() || '实名认证协议';
          this.$message.success(Translator.trans('admin.system.purchase_agreement.saved_successfully'));
        } catch (error) {
          this.$message.error(Translator.trans('admin.system.purchase_agreement.save_failed'));
        } finally {
          this.saving = false;
        }
      });
    }
  }
};
</script>

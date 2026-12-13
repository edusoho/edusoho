<script setup>
import {computed, nextTick, onBeforeUnmount, onMounted, reactive, ref} from 'vue';
import {message} from 'ant-design-vue';
import {ArrowLeftOutlined, DeleteOutlined, PlusOutlined} from '@ant-design/icons-vue';
import {useRoute, useRouter} from 'vue-router';
import dayjs from 'dayjs';
import fileApi from 'vue3/api/modules/file';
import registrationApi from 'vue3/api/modules/registration';
import {langText, t} from '../../registration/i18n';

const route = useRoute();
const router = useRouter();
const formRef = ref();
const saving = ref(false);
const loading = ref(true);
const language = ref('zh');
const types = ref([]);
const projectId = ref(route.query.id ? Number(route.query.id) : 0);
const coverPreview = ref('');
const editors = {};

const form = reactive({
  typeCode: route.query.typeCode || '',
  slug: '',
  title: {zh: '', en: ''},
  subtitle: {zh: '', en: ''},
  summary: {zh: '', en: ''},
  content: {zh: '', en: ''},
  location: {zh: '', en: ''},
  coverFileId: 0,
  deadline: null,
  quota: 0,
  applyEnabled: true,
  status: 'draft',
  registeredCount: 0,
});

const currentType = computed(() => types.value.find(item => item.typeCode === form.typeCode));
const requiredRules = [{required: true, whitespace: true, message: t('required')}];
const deadlineRules = [{required: true, validator: validateDeadline, trigger: 'change'}];

function validateDeadline(_rule, value) {
  return value && value.isAfter(dayjs())
    ? Promise.resolve()
    : Promise.reject(t('deadlineRequired'));
}

function handleDeadlineChange() {
  if (!formRef.value) {
    return;
  }

  formRef.value.validateFields(['deadline']).catch(() => {});
}

function validateQuota(_rule, value) {
  return Number.isInteger(value) && value >= 0 && value <= 1000000
    ? Promise.resolve()
    : Promise.reject(t('quotaInvalid'));
}

function copyLangText(value) {
  return {zh: value && value.zh ? value.zh : '', en: value && value.en ? value.en : ''};
}

function fillForm(project) {
  form.typeCode = project.typeCode;
  form.slug = project.slug;
  ['title', 'subtitle', 'summary', 'content', 'location'].forEach(key => {
    form[key] = copyLangText(project[key]);
  });
  form.coverFileId = Number(project.coverFileId || 0);
  const deadline = Number(project.deadline || 0);
  form.deadline = deadline > 0 ? dayjs.unix(deadline) : null;
  form.quota = Number(project.quota || 0);
  form.applyEnabled = Boolean(project.applyEnabled);
  form.status = project.status;
  form.registeredCount = Number(project.registeredCount || 0);
  coverPreview.value = project.coverUrl || '';
}

function initEditors() {
  if (!window.CKEDITOR) {
    return;
  }
  const uploadUrlElement = document.getElementById('ckeditor_image_upload_url');
  ['zh', 'en'].forEach(lang => {
    const id = `registration-content-${lang}`;
    editors[lang] = window.CKEDITOR.replace(id, {
      toolbar: [
        {items: ['Bold', 'Italic', 'Underline', 'TextColor', 'RemoveFormat']},
        {items: ['NumberedList', 'BulletedList', 'Link', 'Unlink', 'uploadpictures', 'Source', 'Maximize']},
      ],
      extraPlugins: 'uploadpictures,image2,colorbutton,colordialog,pasteimage',
      filebrowserImageUploadUrl: uploadUrlElement ? uploadUrlElement.value : '',
    });
    editors[lang].setData(form.content[lang]);
    editors[lang].on('change', () => {
      form.content[lang] = editors[lang].getData();
    });
  });
}

function syncEditors() {
  ['zh', 'en'].forEach(lang => {
    if (editors[lang]) {
      form.content[lang] = editors[lang].getData();
    }
  });
}

function projectPayload() {
  syncEditors();
  const payload = {
    title: copyLangText(form.title),
    subtitle: copyLangText(form.subtitle),
    summary: copyLangText(form.summary),
    content: copyLangText(form.content),
    location: copyLangText(form.location),
    coverFileId: Number(form.coverFileId || 0),
    deadline: form.deadline ? form.deadline.unix() : 0,
    quota: Number(form.quota || 0),
    applyEnabled: Boolean(form.applyEnabled),
  };
  if (!projectId.value) {
    payload.typeCode = form.typeCode;
    payload.slug = form.slug.trim();
  }

  return payload;
}

async function saveProject(publishAfter = false) {
  syncEditors();
  try {
    await formRef.value.validate();
  } catch (error) {
    const invalidLangField = (error.errorFields || []).find(item => (
      Array.isArray(item.name) && ['zh', 'en'].includes(item.name[1])
    ));
    if (invalidLangField) {
      language.value = invalidLangField.name[1];
    }
    return;
  }
  saving.value = true;
  try {
    let project;
    if (projectId.value) {
      project = await registrationApi.updateProject(projectId.value, projectPayload());
      message.success(t('projectSaved'));
    } else {
      project = await registrationApi.createProject(projectPayload());
      projectId.value = Number(project.id);
      message.success(t('projectCreated'));
      await router.replace({name: 'project-editor', query: {id: project.id, typeCode: form.typeCode}});
    }
    fillForm(project);
    if (publishAfter) {
      project = await registrationApi.publishProject(projectId.value);
      form.status = project.status;
      message.success(t('projectPublished'));
    }
  } finally {
    saving.value = false;
  }
}

async function uploadCover({file, onSuccess, onError}) {
  if (!['image/jpeg', 'image/png'].includes(file.type)) {
    message.error(t('coverTypeError'));
    onError();
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    message.error(t('coverSizeError'));
    onError();
    return;
  }
  try {
    const data = new FormData();
    data.append('file', file);
    data.append('group', 'system');
    const uploaded = await fileApi.add(data);
    form.coverFileId = Number(uploaded.id);
    coverPreview.value = URL.createObjectURL(file);
    onSuccess(uploaded);
  } catch (error) {
    onError(error);
  }
}

function clearCover() {
  form.coverFileId = 0;
  coverPreview.value = '';
}

function openFormBuilder() {
  router.push({name: 'form-builder', params: {id: projectId.value}, query: {typeCode: form.typeCode}});
}

function goBack() {
  router.push({name: 'projects', query: {typeCode: form.typeCode}});
}

onMounted(async () => {
  try {
    types.value = await registrationApi.searchTypes();
    if (projectId.value) {
      fillForm(await registrationApi.getProject(projectId.value));
    } else if (!form.typeCode) {
      const enabledType = types.value.find(item => item.enabled);
      form.typeCode = enabledType ? enabledType.typeCode : '';
    }
  } finally {
    loading.value = false;
  }
  await nextTick();
  initEditors();
});

onBeforeUnmount(() => {
  Object.keys(editors).forEach(lang => {
    editors[lang].destroy();
    delete editors[lang];
  });
});
</script>

<template>
  <a-form ref="formRef" class="registration-editor" :model="form" layout="vertical">
    <div class="registration-editor__header">
      <div>
        <a-button type="text" class="registration-editor__back" @click="goBack">
          <ArrowLeftOutlined /> {{ t('back') }}
        </a-button>
        <h2>{{ t('projectEditor') }}</h2>
      </div>
      <a-space>
        <a-button v-if="projectId" @click="openFormBuilder">
          {{ form.registeredCount > 0 ? t('viewForm') : t('formBuilder') }}
        </a-button>
        <a-button :loading="saving" @click="saveProject(false)">{{ t('save') }}</a-button>
        <a-button v-if="form.status !== 'published'" type="primary" :loading="saving" :disabled="currentType && !currentType.enabled" @click="saveProject(true)">
          {{ t('saveAndPublish') }}
        </a-button>
      </a-space>
    </div>

    <a-alert v-if="currentType && !currentType.enabled" class="mb-16" type="warning" show-icon :message="t('typeDisabledCreate')" />

    <div v-if="!loading" class="registration-editor__layout">
      <main>
        <section class="registration-editor__section">
          <h3>{{ t('basicInfo') }}</h3>
          <div class="registration-editor__grid">
            <a-form-item name="typeCode" :label="t('projectType')" :rules="[{required: true, message: t('required')}]">
              <a-select v-model:value="form.typeCode" :disabled="Boolean(projectId)">
                <a-select-option v-for="type in types" :key="type.typeCode" :value="type.typeCode" :disabled="!type.enabled">
                  {{ langText(type.name) }}<template v-if="!type.enabled"> ({{ t('disabled') }})</template>
                </a-select-option>
              </a-select>
            </a-form-item>
            <a-form-item name="slug" :label="t('slug')" :rules="[
              {required: true, message: t('required')},
              {pattern: /^[a-z0-9](?:[a-z0-9-]{0,126}[a-z0-9])?$/, message: t('slugInvalid')},
            ]">
              <a-input v-model:value.trim="form.slug" :disabled="Boolean(projectId)" :placeholder="t('slugPlaceholder')" />
            </a-form-item>
          </div>
        </section>

        <section class="registration-editor__section">
          <div class="registration-editor__section-header">
            <h3>{{ t('detailContent') }}</h3>
            <a-radio-group v-model:value="language" button-style="solid">
              <a-radio-button value="zh">{{ t('chinese') }}</a-radio-button>
              <a-radio-button value="en">{{ t('english') }}</a-radio-button>
            </a-radio-group>
          </div>

          <div v-for="lang in ['zh', 'en']" v-show="language === lang" :key="lang">
            <a-form-item :name="['title', lang]" :label="t('title')" :rules="requiredRules" required>
              <a-input v-model:value="form.title[lang]" :maxlength="120" show-count />
            </a-form-item>
            <a-form-item :label="t('subtitle')">
              <a-input v-model:value="form.subtitle[lang]" :maxlength="120" show-count />
            </a-form-item>
            <a-form-item :name="['summary', lang]" :label="t('summary')" :rules="requiredRules" required>
              <a-textarea v-model:value="form.summary[lang]" :maxlength="500" :rows="4" show-count />
            </a-form-item>
            <a-form-item :label="t('location')">
              <a-input v-model:value="form.location[lang]" :maxlength="120" show-count />
            </a-form-item>
            <a-form-item :name="['content', lang]" :label="t('content')" :rules="requiredRules" required>
              <textarea :id="`registration-content-${lang}`" v-model="form.content[lang]" class="registration-editor__content"></textarea>
            </a-form-item>
          </div>
        </section>

        <section class="registration-editor__section">
          <h3>{{ t('cover') }}</h3>
          <div class="registration-editor__cover-row">
            <a-upload accept="image/jpeg,image/png" :show-upload-list="false" :custom-request="uploadCover">
              <div class="registration-editor__cover">
                <img v-if="coverPreview" :src="coverPreview" alt="" />
                <div v-else class="registration-editor__cover-empty">
                  <PlusOutlined />
                  <span>{{ t('uploadCover') }}</span>
                </div>
              </div>
            </a-upload>
            <div>
              <p class="registration-editor__tip">{{ t('coverTip') }}</p>
              <a-tooltip v-if="coverPreview" :title="t('delete')">
                <a-button shape="circle" @click="clearCover"><DeleteOutlined /></a-button>
              </a-tooltip>
            </div>
          </div>
        </section>
      </main>

      <aside class="registration-editor__aside">
        <h3>{{ t('registrationSettings') }}</h3>
        <a-form-item name="deadline" :label="t('deadline')" :rules="deadlineRules" required>
          <a-date-picker v-model:value="form.deadline" show-time format="YYYY-MM-DD HH:mm" :show-now="false" @change="handleDeadlineChange" />
        </a-form-item>
        <a-form-item name="quota" :label="t('quota')" :rules="[{validator: validateQuota}]">
          <a-input-number v-model:value="form.quota" :min="0" :max="1000000" :precision="0" :step="1" />
          <div class="registration-editor__tip">{{ t('quotaTip') }}</div>
        </a-form-item>
        <a-form-item>
          <div class="registration-editor__apply-setting">
            <span>{{ t('applyEnabled') }}</span>
            <a-switch v-model:checked="form.applyEnabled" />
          </div>
          <div class="registration-editor__tip">{{ t('applyEnabledTip') }}</div>
        </a-form-item>
        <a-divider />
        <div class="registration-editor__meta">
          <span>{{ t('status') }}</span>
          <a-tag>{{ form.status === 'published' ? t('published') : (form.status === 'offline' ? t('offlineStatus') : t('draft')) }}</a-tag>
        </div>
        <div v-if="projectId" class="registration-editor__meta">
          <span>{{ t('registeredCount') }}</span>
          <strong>{{ form.registeredCount }}</strong>
        </div>
      </aside>
    </div>
  </a-form>
</template>

<style scoped>
.registration-editor__header,
.registration-editor__section-header,
.registration-editor__meta,
.registration-editor__cover-row {
  display: flex;
  align-items: center;
}

.registration-editor__header {
  justify-content: space-between;
  margin-bottom: 20px;
}

.registration-editor__header h2 {
  display: inline;
  margin: 0 0 0 8px;
  font-size: 18px;
  font-weight: 500;
}

.registration-editor__back {
  padding-left: 0;
}

.registration-editor__layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 280px;
  gap: 24px;
}

.registration-editor__section {
  padding: 0 0 24px;
  margin-bottom: 24px;
  border-bottom: 1px solid #e8e9eb;
}

.registration-editor__section h3,
.registration-editor__aside h3 {
  margin: 0 0 18px;
  font-size: 16px;
  font-weight: 600;
}

.registration-editor__section-header {
  justify-content: space-between;
}

.registration-editor__apply-setting {
  display: flex;
  align-items: center;
  gap: 8px;
}

.registration-editor__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}

.registration-editor__content {
  width: 100%;
  min-height: 220px;
}

.registration-editor__aside {
  align-self: start;
  padding: 20px;
  border: 1px solid #e2e4e7;
  border-radius: 6px;
  background: #fafafa;
}

.registration-editor__aside :deep(.ant-picker),
.registration-editor__aside :deep(.ant-input-number) {
  width: 100%;
}

.registration-editor__meta {
  justify-content: space-between;
  min-height: 36px;
  color: #555a61;
}

.registration-editor__cover-row {
  align-items: flex-start;
  gap: 16px;
}

.registration-editor__cover {
  width: 240px;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  border: 1px dashed #b8bcc2;
  border-radius: 6px;
  background: #fafafa;
}

.registration-editor__cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.registration-editor__cover-empty {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  gap: 8px;
  width: 100%;
  height: 100%;
  color: #72767d;
}

.registration-editor__tip {
  margin: 4px 0 12px;
  color: #8a8e95;
  font-size: 12px;
}

@media (max-width: 960px) {
  .registration-editor__layout,
  .registration-editor__grid {
    grid-template-columns: 1fr;
  }

  .registration-editor__aside {
    order: -1;
  }
}

@media (max-width: 620px) {
  .registration-editor__header,
  .registration-editor__section-header,
  .registration-editor__cover-row {
    align-items: stretch;
    flex-direction: column;
    gap: 12px;
  }

  .registration-editor__cover {
    width: min(100%, 320px);
  }
}
</style>

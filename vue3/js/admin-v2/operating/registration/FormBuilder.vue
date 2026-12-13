<script setup>
import {computed, nextTick, onMounted, ref} from 'vue';
import {message} from 'ant-design-vue';
import {ArrowLeftOutlined, DeleteOutlined, HolderOutlined, PlusOutlined, SwapOutlined, UserAddOutlined} from '@ant-design/icons-vue';
import {useRoute, useRouter} from 'vue-router';
import draggable from 'vuedraggable';
import registrationApi from 'vue3/api/modules/registration';
import {langText, t} from '../../registration/i18n';

const route = useRoute();
const router = useRouter();
const projectId = Number(route.params.id);
const loading = ref(true);
const saving = ref(false);
const project = ref(null);
const schemaHash = ref('');
const baseFields = ref([]);
const customFields = ref([]);
const userFieldTemplates = ref({default: [], custom: []});
const userFieldModalOpen = ref(false);
const userFieldTargetSection = ref('registration');
const selectedProfileSources = ref([]);
const selectedType = ref('text');
const language = ref(window.app.lang === 'en' ? 'en' : 'zh');

const fieldTypes = [
  ['text', 'textField'],
  ['textarea', 'textareaField'],
  ['select', 'selectField'],
  ['radio', 'radioField'],
  ['checkbox', 'checkboxField'],
  ['date', 'dateField'],
  ['datetime', 'datetimeField'],
  ['number', 'numberField'],
  ['file', 'fileField'],
];
const fileCategoryExtensions = {
  document: ['pdf', 'doc', 'docx'],
  image: ['jpg', 'jpeg', 'png'],
  video: ['mp4', 'mov', 'm4v', 'avi', 'mkv', 'webm', 'mpeg', 'mpg', 'wmv', 'flv', '3gp'],
};
const fileCategoryOptions = [
  {value: 'document', label: t('documentFiles')},
  {value: 'image', label: t('imageFiles')},
  {value: 'video', label: t('videoFiles')},
];
const locked = computed(() => project.value && (project.value.formLocked || Number(project.value.registeredCount) > 0));
const allFields = computed(() => [...baseFields.value, ...customFields.value]);
const addedProfileSources = computed(() => {
  const sources = new Set(allFields.value.map(field => field.profileSource).filter(Boolean));
  const templates = [...userFieldTemplates.value.default, ...userFieldTemplates.value.custom];

  return new Set(templates
    .filter(item => sources.has(item.profileSource)
      || (item.profileSourceAliases || []).some(source => sources.has(source)))
    .map(item => item.profileSource));
});
const availableFieldSlots = computed(() => Math.max(0, 30 - allFields.value.filter(field => field.enabled).length));

function deepCopy(value) {
  return JSON.parse(JSON.stringify(value));
}

function fieldSection(field) {
  if (field.section) {
    return field.section;
  }
  if (field.scope === 'base') {
    return 'base';
  }
  return field.type === 'file' ? 'files' : 'registration';
}

function readBaseFields(fields) {
  return deepCopy(fields.filter(field => fieldSection(field) === 'base'));
}

function readCustomFields(fields) {
  return deepCopy(fields.filter(field => fieldSection(field) !== 'base')).map(field => ({...field, enabled: true}));
}

function isProfileField(field) {
  return Boolean(field.profileSource);
}

function isImportedProfileField(field) {
  return field.scope === 'custom' && isProfileField(field);
}

function typeLabel(type, config = {}) {
  if (type === 'email') {
    return t('emailField');
  }
  if (type === 'number' && config.integerOnly) {
    return t('integerField');
  }
  const item = fieldTypes.find(([value]) => value === type);
  return item ? t(item[1]) : type;
}

function stableKey(prefix) {
  const random = Math.random().toString(36).slice(2, 10);
  return `${prefix}_${Date.now().toString(36)}_${random}`.slice(0, 64);
}

function defaultConfig(type) {
  if (type === 'text') {
    return {maxLength: 255};
  }
  if (type === 'textarea') {
    return {maxLength: 5000};
  }
  if (['select', 'radio', 'checkbox'].includes(type)) {
    return {options: []};
  }
  if (type === 'number') {
    return {};
  }
  if (type === 'file') {
    return {accept: [...fileCategoryExtensions.document], maxFiles: 1, maxSizeMb: 10, maxVideoSizeMb: 200};
  }
  return {};
}

async function addField() {
  if (locked.value || allFields.value.filter(field => field.enabled).length >= 30) {
    return;
  }
  const key = stableKey('field');
  customFields.value.push({
    key,
    scope: 'custom',
    section: selectedType.value === 'file' ? 'files' : 'registration',
    type: selectedType.value,
    label: {zh: '', en: ''},
    required: false,
    enabled: true,
    config: defaultConfig(selectedType.value),
  });
  await nextTick();
  const input = document.querySelector(`[data-field-key="${key}"] input[data-lang="${language.value}"]`);
  if (input) {
    input.focus();
  }
}

function removeField(key) {
  baseFields.value = baseFields.value.filter(field => field.key !== key);
  customFields.value = customFields.value.filter(field => field.key !== key);
}

function openUserFieldModal(section) {
  userFieldTargetSection.value = section;
  selectedProfileSources.value = [];
  userFieldModalOpen.value = true;
}

function addSelectedUserFields() {
  const selected = new Set(selectedProfileSources.value.slice(0, availableFieldSlots.value));
  const templates = [...userFieldTemplates.value.default, ...userFieldTemplates.value.custom];
  templates.forEach(item => {
    if (!selected.has(item.profileSource) || addedProfileSources.value.has(item.profileSource)) {
      return;
    }
    const field = deepCopy(item.field);
    field.section = userFieldTargetSection.value;
    if (field.section === 'base') {
      baseFields.value.push(field);
    } else {
      customFields.value.push(field);
    }
  });
  userFieldModalOpen.value = false;
}

function moveProfileField(field, section) {
  removeField(field.key);
  field.section = section;
  if (section === 'base') {
    baseFields.value.push(field);
  } else {
    customFields.value.push(field);
  }
}

function addOption(field) {
  field.config.options.push({
    value: stableKey('option'),
    label: {zh: '', en: ''},
  });
}

function removeOption(field, value) {
  field.config.options = field.config.options.filter(option => option.value !== value);
}

function isDuplicateLabel(field, language) {
  const label = field.label[language].trim().toLocaleLowerCase();
  return label && allFields.value.some(item => item.key !== field.key && item.label[language].trim().toLocaleLowerCase() === label);
}

function isDuplicateOption(field, option, language) {
  const label = option.label[language].trim().toLocaleLowerCase();
  return label && field.config.options.some(item => item.value !== option.value && item.label[language].trim().toLocaleLowerCase() === label);
}

function findFieldIssue(field) {
  for (const lang of ['zh', 'en']) {
    if (!field.label[lang].trim()) {
      return {messageKey: 'fieldNameRequired', language: lang};
    }
    if (isDuplicateLabel(field, lang)) {
      return {messageKey: 'duplicateFieldName', language: lang};
    }
  }

  if (['select', 'radio', 'checkbox'].includes(field.type)) {
    if (!field.config.options.length) {
      return {messageKey: 'optionsRequired'};
    }
    for (const option of field.config.options) {
      for (const lang of ['zh', 'en']) {
        if (!option.label[lang].trim()) {
          return {messageKey: 'optionRequired', language: lang, optionValue: option.value};
        }
        if (isDuplicateOption(field, option, lang)) {
          return {messageKey: 'duplicateOptionName', language: lang, optionValue: option.value};
        }
      }
    }
  }

  if (field.type === 'file' && !selectedFileCategories(field).length) {
    return {messageKey: 'acceptedFilesRequired'};
  }

  if (field.type === 'number'
    && field.config.min !== null && field.config.min !== '' && field.config.min !== undefined
    && field.config.max !== null && field.config.max !== '' && field.config.max !== undefined
    && Number(field.config.min) > Number(field.config.max)) {
    return {messageKey: 'numberRangeInvalid'};
  }

  return null;
}

function fieldNeedsCompletion(field) {
  if (!field.label.zh.trim() || !field.label.en.trim()) {
    return true;
  }
  if (['select', 'radio', 'checkbox'].includes(field.type)) {
    return !field.config.options.length || field.config.options.some(option => !option.label.zh.trim() || !option.label.en.trim());
  }
  return field.type === 'file' && !selectedFileCategories(field).length;
}

function selectedFileCategories(field) {
  const accepted = field.config.accept || [];
  return Object.entries(fileCategoryExtensions)
    .filter(([, extensions]) => extensions.some(extension => accepted.includes(extension)))
    .map(([category]) => category);
}

function fileExtensionsForCategories(categories) {
  return categories.reduce(
    (extensions, category) => extensions.concat(fileCategoryExtensions[category] || []),
    []
  );
}

function setFileCategories(field, categories) {
  field.config.accept = fileExtensionsForCategories(categories);
}

function normalizeField(field) {
  const normalized = deepCopy(field);
  if (normalized.scope === 'custom') {
    normalized.enabled = true;
  }
  if (normalized.type === 'number') {
    ['min', 'max'].forEach(key => {
      if (normalized.config[key] === null || normalized.config[key] === '' || normalized.config[key] === undefined) {
        delete normalized.config[key];
      } else {
        normalized.config[key] = Number(normalized.config[key]);
      }
    });
  }
  if (normalized.type === 'file') {
    normalized.section = 'files';
    const categories = selectedFileCategories(normalized);
    normalized.config.accept = fileExtensionsForCategories(categories);
    normalized.config.maxFiles = 1;
    if (categories.some(category => category !== 'video')) {
      normalized.config.maxSizeMb = Number(normalized.config.maxSizeMb || 10);
    } else {
      delete normalized.config.maxSizeMb;
    }
    if (categories.includes('video')) {
      normalized.config.maxVideoSizeMb = Number(normalized.config.maxVideoSizeMb || 200);
    } else {
      delete normalized.config.maxVideoSizeMb;
    }
  }
  if (['text', 'textarea'].includes(normalized.type)) {
    normalized.config.maxLength = Number(normalized.config.maxLength);
  }
  return normalized;
}

async function saveForm() {
  if (locked.value) {
    return;
  }
  const invalid = customFields.value
    .map(field => ({field, issue: findFieldIssue(field)}))
    .find(item => item.issue);
  if (invalid) {
    if (invalid.issue.language) {
      language.value = invalid.issue.language;
    }
    message.error(t(invalid.issue.messageKey));
    await nextTick();
    const fieldElement = document.querySelector(`[data-field-key="${invalid.field.key}"]`);
    if (fieldElement) {
      fieldElement.scrollIntoView({behavior: 'smooth', block: 'center'});
      const inputSelector = invalid.issue.optionValue
        ? `[data-option-value="${invalid.issue.optionValue}"] input[data-lang="${language.value}"]`
        : `input[data-lang="${language.value}"]`;
      const input = fieldElement.querySelector(inputSelector);
      if (input) {
        input.focus();
      }
    }
    return;
  }
  saving.value = true;
  try {
    const result = await registrationApi.updateProject(projectId, {
      formSchema: {fields: allFields.value.map(normalizeField)},
      schemaHash: schemaHash.value,
    });
    project.value = result;
    schemaHash.value = result.schemaHash;
    baseFields.value = readBaseFields(result.formSchema.fields);
    customFields.value = readCustomFields(result.formSchema.fields);
    message.success(t('formSaved'));
  } catch (error) {
    const code = error && error.response && error.response.data && error.response.data.error
      ? String(error.response.data.error.code)
      : '';
    if (code === '4039411') {
      message.error(t('formChanged'));
    } else if (code === '4039412') {
      project.value.formLocked = true;
      message.error(t('formLocked'));
    }
  } finally {
    saving.value = false;
  }
}

function localizedLabel(value) {
  return value[language.value] || langText(value) || '-';
}

function goBack() {
  const typeCode = typeof route.query.typeCode === 'string'
    ? route.query.typeCode
    : (project.value ? project.value.typeCode : '');
  router.push({name: 'projects', query: typeCode ? {typeCode} : {}});
}

onMounted(async () => {
  try {
    const [projectResult, templateResult] = await Promise.all([
      registrationApi.getProject(projectId),
      registrationApi.searchUserFields(),
    ]);
    project.value = projectResult;
    userFieldTemplates.value = templateResult;
    schemaHash.value = project.value.schemaHash;
    baseFields.value = readBaseFields(project.value.formSchema.fields);
    customFields.value = readCustomFields(project.value.formSchema.fields);
  } finally {
    loading.value = false;
  }
});
</script>

<template>
  <div class="registration-builder">
    <div class="registration-builder__header">
      <div>
        <a-button type="text" class="registration-builder__back" @click="goBack"><ArrowLeftOutlined /> {{ t('back') }}</a-button>
        <h2>{{ t('formTitle') }}</h2>
      </div>
    </div>

    <a-alert v-if="locked" class="mb-16" type="warning" show-icon :message="t('formLocked')" />

    <div v-if="!loading" class="registration-builder__layout">
      <main>
        <section>
          <div class="registration-builder__section-header">
            <h3>{{ t('basicFields') }}</h3>
            <a-button v-if="!locked" :disabled="availableFieldSlots <= 0" @click="openUserFieldModal('base')">
              <UserAddOutlined /> {{ t('addFromUserProfile') }}
            </a-button>
          </div>
          <draggable v-model="baseFields" item-key="key" handle=".registration-builder__handle" :disabled="locked">
            <template #item="{element: field}">
              <article class="registration-builder__field registration-builder__field--base" :data-field-key="field.key">
                <header>
                  <HolderOutlined class="registration-builder__handle" :class="{'is-disabled': locked}" />
                  <strong>{{ localizedLabel(field.label) }}</strong>
                  <a-tag>{{ typeLabel(field.type, field.config) }}</a-tag>
                  <template v-if="isProfileField(field)">
                    <a-tag color="blue">{{ t('userProfileField') }}</a-tag>
                    <a-tag color="green">{{ t('autoPrefill') }}</a-tag>
                  </template>
                  <div v-if="isImportedProfileField(field)" class="registration-builder__field-actions">
                    <label>{{ t('required') }} <a-switch v-model:checked="field.required" size="small" :disabled="locked" /></label>
                    <a-tooltip v-if="!locked" :title="t('moveToRegistration')">
                      <a-button type="text" @click="moveProfileField(field, 'registration')"><SwapOutlined /></a-button>
                    </a-tooltip>
                    <a-tooltip v-if="!locked" :title="t('removeField')">
                      <a-button type="text" danger @click="removeField(field.key)"><DeleteOutlined /></a-button>
                    </a-tooltip>
                  </div>
                  <div v-else class="registration-builder__flags">
                    <label>{{ t('displayed') }} <a-switch v-model:checked="field.enabled" size="small" :disabled="locked" /></label>
                    <label>{{ t('required') }} <a-switch v-model:checked="field.required" size="small" :disabled="locked || !field.enabled" /></label>
                  </div>
                </header>
              </article>
            </template>
          </draggable>
        </section>

        <a-divider />

        <section>
          <div class="registration-builder__section-header">
            <h3>{{ t('customFields') }}</h3>
            <div v-if="!locked" class="registration-builder__add">
              <a-button :disabled="availableFieldSlots <= 0" @click="openUserFieldModal('registration')">
                <UserAddOutlined /> {{ t('addFromUserProfile') }}
              </a-button>
              <a-space-compact class="registration-builder__create-field">
                <a-select v-model:value="selectedType">
                  <a-select-option v-for="item in fieldTypes" :key="item[0]" :value="item[0]">{{ t(item[1]) }}</a-select-option>
                </a-select>
                <a-button type="primary" :aria-label="t('createCustomField')" :disabled="availableFieldSlots <= 0" @click="addField"><PlusOutlined /></a-button>
              </a-space-compact>
            </div>
          </div>

          <draggable v-model="customFields" item-key="key" handle=".registration-builder__handle" :disabled="locked">
            <template #item="{element: field}">
              <article class="registration-builder__field" :class="{'registration-builder__field--profile': isProfileField(field)}" :data-field-key="field.key">
                <header>
                  <HolderOutlined class="registration-builder__handle" :class="{'is-disabled': locked}" />
                  <strong>{{ isProfileField(field) ? localizedLabel(field.label) : typeLabel(field.type, field.config) }}</strong>
                  <template v-if="isProfileField(field)">
                    <a-tag>{{ typeLabel(field.type, field.config) }}</a-tag>
                    <a-tag color="blue">{{ t('userProfileField') }}</a-tag>
                    <a-tag color="green">{{ t('autoPrefill') }}</a-tag>
                  </template>
                  <a-tag v-else-if="fieldNeedsCompletion(field)" color="warning">{{ t('pendingTranslation') }}</a-tag>
                  <div class="registration-builder__field-actions">
                    <label>{{ t('required') }} <a-switch v-model:checked="field.required" size="small" :disabled="locked" /></label>
                    <a-tooltip v-if="!locked && isImportedProfileField(field)" :title="t('moveToBasic')">
                      <a-button type="text" @click="moveProfileField(field, 'base')"><SwapOutlined /></a-button>
                    </a-tooltip>
                    <a-tooltip v-if="!locked" :title="t('removeField')">
                      <a-button type="text" danger @click="removeField(field.key)"><DeleteOutlined /></a-button>
                    </a-tooltip>
                  </div>
                </header>

                <template v-if="!isProfileField(field)">
                  <div class="registration-builder__labels">
                    <a-form-item :label="t('fieldName')" :validate-status="isDuplicateLabel(field, language) ? 'error' : ''" :help="isDuplicateLabel(field, language) ? t('duplicateFieldName') : ''">
                      <a-input v-model:value="field.label[language]" :data-lang="language" :disabled="locked" :maxlength="100" />
                    </a-form-item>
                  </div>

                  <div v-if="['text', 'textarea'].includes(field.type)" class="registration-builder__config-row">
                    <span>{{ t('maxLength') }}</span>
                    <a-input-number v-model:value="field.config.maxLength" :min="1" :max="field.type === 'textarea' ? 5000 : 255" :disabled="locked" />
                  </div>

                  <div v-else-if="field.type === 'number'" class="registration-builder__config-grid">
                    <a-form-item :label="t('minimum')"><a-input-number v-model:value="field.config.min" :disabled="locked" /></a-form-item>
                    <a-form-item :label="t('maximum')"><a-input-number v-model:value="field.config.max" :disabled="locked" /></a-form-item>
                  </div>

                  <div v-else-if="['select', 'radio', 'checkbox'].includes(field.type)" class="registration-builder__options">
                    <div class="registration-builder__options-header">
                      <strong>{{ t('options') }}</strong>
                      <a-button v-if="!locked" type="link" @click="addOption(field)"><PlusOutlined /> {{ t('addOption') }}</a-button>
                    </div>
                    <div v-for="option in field.config.options" :key="option.value" class="registration-builder__option" :data-option-value="option.value">
                      <a-form-item :validate-status="isDuplicateOption(field, option, language) ? 'error' : ''" :help="isDuplicateOption(field, option, language) ? t('duplicateOptionName') : ''">
                        <a-input v-model:value="option.label[language]" :data-lang="language" :placeholder="t('optionName')" :disabled="locked" :maxlength="100" />
                      </a-form-item>
                      <a-tooltip v-if="!locked" :title="t('delete')">
                        <a-button type="text" danger @click="removeOption(field, option.value)"><DeleteOutlined /></a-button>
                      </a-tooltip>
                    </div>
                  </div>

                  <div v-else-if="field.type === 'file'" class="registration-builder__file-config">
                    <a-form-item :label="t('acceptedFiles')">
                      <a-checkbox-group
                        :value="selectedFileCategories(field)"
                        :options="fileCategoryOptions"
                        :disabled="locked"
                        @change="setFileCategories(field, $event)"
                      />
                    </a-form-item>
                    <div class="registration-builder__config-grid">
                      <a-form-item v-if="selectedFileCategories(field).some(category => category !== 'video')" :label="t('documentMaxSize')">
                        <a-input-number v-model:value="field.config.maxSizeMb" :min="1" :max="50" :disabled="locked" />
                      </a-form-item>
                      <a-form-item v-if="selectedFileCategories(field).includes('video')" :label="t('videoMaxSize')">
                        <a-input-number v-model:value="field.config.maxVideoSizeMb" :min="1" :max="2048" :disabled="locked" />
                      </a-form-item>
                    </div>
                  </div>
                </template>
              </article>
            </template>
          </draggable>
        </section>
      </main>

      <aside class="registration-builder__sidebar">
        <div class="registration-builder__sidebar-actions">
          <a-space wrap>
            <a-radio-group v-model:value="language" button-style="solid">
              <a-radio-button value="zh">{{ t('chinese') }}</a-radio-button>
              <a-radio-button value="en">{{ t('english') }}</a-radio-button>
            </a-radio-group>
            <a-button v-if="!locked" type="primary" :loading="saving" @click="saveForm">{{ t('save') }}</a-button>
          </a-space>
        </div>
        <div class="registration-builder__preview">
          <div class="registration-builder__preview-header">
            <h3>{{ t('livePreview') }}</h3>
          </div>
          <template v-for="field in allFields.filter(item => item.enabled)" :key="field.key">
            <a-form-item :label="`${localizedLabel(field.label)}${field.required ? ' *' : ''}`">
              <a-textarea v-if="field.type === 'textarea'" :rows="3" disabled />
              <a-select v-else-if="field.type === 'select'" disabled>
                <a-select-option v-for="option in field.config.options" :key="option.value">{{ localizedLabel(option.label) }}</a-select-option>
              </a-select>
              <a-radio-group v-else-if="field.type === 'radio'" disabled :options="field.config.options.map(option => ({value: option.value, label: localizedLabel(option.label)}))" />
              <a-checkbox-group v-else-if="field.type === 'checkbox'" disabled :options="field.config.options.map(option => ({value: option.value, label: localizedLabel(option.label)}))" />
              <a-date-picker v-else-if="['date', 'datetime'].includes(field.type)" :show-time="field.type === 'datetime'" disabled />
              <a-input-number v-else-if="field.type === 'number'" disabled />
              <a-upload v-else-if="field.type === 'file'" disabled><a-button disabled>{{ t('uploadFile') }}</a-button></a-upload>
              <a-input v-else disabled />
            </a-form-item>
          </template>
        </div>
      </aside>
    </div>

    <a-modal
      v-model:open="userFieldModalOpen"
      :title="t('selectUserFields')"
      :ok-text="t('addSelectedFields')"
      :cancel-text="t('cancel')"
      :ok-button-props="{disabled: !selectedProfileSources.length || selectedProfileSources.length > availableFieldSlots}"
      @ok="addSelectedUserFields"
    >
      <a-checkbox-group v-model:value="selectedProfileSources" class="registration-builder__user-fields">
        <section v-for="group in ['default', 'custom']" :key="group">
          <h4>{{ t(group === 'default' ? 'defaultUserFields' : 'customUserProfileFields') }}</h4>
          <div v-if="userFieldTemplates[group].length">
            <div v-for="item in userFieldTemplates[group]" :key="item.profileSource" class="registration-builder__user-field">
              <a-checkbox :value="item.profileSource" :disabled="addedProfileSources.has(item.profileSource)" />
              <span>{{ localizedLabel(item.field.label) }}</span>
              <a-tag>{{ typeLabel(item.field.type, item.field.config) }}</a-tag>
              <small v-if="addedProfileSources.has(item.profileSource)">{{ t('alreadyAdded') }}</small>
            </div>
          </div>
          <p v-else class="registration-builder__empty-fields">{{ t('noUserFields') }}</p>
        </section>
      </a-checkbox-group>
    </a-modal>
  </div>
</template>

<style scoped>
.registration-builder__header,
.registration-builder__section-header,
.registration-builder__add,
.registration-builder__field header,
.registration-builder__field-actions,
.registration-builder__flags,
.registration-builder__config-row,
.registration-builder__options-header,
.registration-builder__preview-header {
  display: flex;
  align-items: center;
}

.registration-builder__header {
  justify-content: space-between;
  margin-bottom: 20px;
}

.registration-builder__header h2 {
  display: inline;
  margin: 0 0 0 8px;
  font-size: 18px;
  font-weight: 500;
}

.registration-builder__back {
  padding-left: 0;
}

.registration-builder__layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 360px;
  gap: 24px;
}

.registration-builder__sidebar {
  position: sticky;
  top: 84px;
  display: flex;
  align-self: start;
  flex-direction: column;
  gap: 16px;
  max-height: calc(100vh - 108px);
}

.registration-builder__sidebar-actions {
  display: flex;
  flex: none;
  justify-content: flex-end;
}

.registration-builder section > h3,
.registration-builder__section-header h3,
.registration-builder__preview h3 {
  margin: 0;
  font-size: 16px;
  font-weight: 600;
}

.registration-builder section > h3 {
  margin-bottom: 14px;
}

.registration-builder__section-header,
.registration-builder__preview-header {
  justify-content: space-between;
  margin-bottom: 14px;
}

.registration-builder__add {
  gap: 8px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.registration-builder__add .ant-select {
  width: 112px;
}

.registration-builder__create-field {
  display: flex;
}

.registration-builder__field {
  padding: 16px;
  margin-bottom: 12px;
  border: 1px solid #dfe2e6;
  border-radius: 6px;
  background: #fff;
}

.registration-builder__field--base {
  background: #fafafa;
}

.registration-builder__field header {
  gap: 10px;
  min-height: 32px;
  margin-bottom: 12px;
}

.registration-builder__field--base header {
  margin-bottom: 0;
}

.registration-builder__field--profile header {
  margin-bottom: 0;
}

.registration-builder__handle {
  color: #8d9198;
  cursor: grab;
}

.registration-builder__handle.is-disabled {
  cursor: default;
}

.registration-builder__field-actions {
  gap: 12px;
  margin-left: auto;
  color: #555a61;
}

.registration-builder__field-actions label {
  display: flex;
  align-items: center;
  gap: 8px;
}

.registration-builder__config-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}

.registration-builder__flags {
  gap: 28px;
  margin-left: auto;
  color: #555a61;
}

.registration-builder__flags label {
  display: flex;
  align-items: center;
  gap: 8px;
}

.registration-builder__config-row {
  gap: 12px;
  margin-top: 16px;
}

.registration-builder__options,
.registration-builder__file-config {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid #eceef0;
}

.registration-builder__options-header {
  justify-content: space-between;
}

.registration-builder__option {
  display: grid;
  grid-template-columns: 1fr 32px;
  gap: 8px;
  align-items: start;
}

.registration-builder__preview {
  min-height: 0;
  overflow-y: auto;
  padding: 20px;
  border: 1px solid #dfe2e6;
  border-radius: 6px;
  background: #fafafa;
}

.registration-builder__preview :deep(.ant-picker),
.registration-builder__preview :deep(.ant-select),
.registration-builder__preview :deep(.ant-input-number) {
  width: 100%;
}

.registration-builder__user-fields {
  display: block;
  width: 100%;
}

.registration-builder__user-fields section + section {
  margin-top: 20px;
}

.registration-builder__user-fields h4 {
  margin-bottom: 8px;
  font-size: 14px;
  font-weight: 600;
}

.registration-builder__user-field {
  display: grid;
  grid-template-columns: 20px minmax(0, 1fr) auto auto;
  gap: 8px;
  align-items: center;
  min-height: 40px;
  border-bottom: 1px solid #f0f0f0;
}

.registration-builder__user-field small,
.registration-builder__empty-fields {
  color: #8d9198;
}

.registration-builder__empty-fields {
  margin: 8px 0 0;
}

@media (max-width: 1100px) {
  .registration-builder__layout {
    grid-template-columns: 1fr;
  }

  .registration-builder__sidebar {
    position: static;
    order: -1;
    max-height: none;
  }

  .registration-builder__preview {
    overflow-y: visible;
  }
}

@media (max-width: 620px) {
  .registration-builder__header,
  .registration-builder__section-header,
  .registration-builder__add,
  .registration-builder__preview-header {
    align-items: stretch;
    flex-direction: column;
    gap: 10px;
  }

  .registration-builder__config-grid,
  .registration-builder__option {
    grid-template-columns: 1fr;
  }

  .registration-builder__create-field {
    width: 100%;
  }

  .registration-builder__create-field .ant-select {
    flex: 1;
    min-width: 0;
    width: auto;
  }
}
</style>

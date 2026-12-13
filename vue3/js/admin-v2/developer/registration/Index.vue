<script setup>
import {computed, onMounted, reactive, ref} from 'vue';
import {message, Modal} from 'ant-design-vue';
import {ArrowDownOutlined, ArrowUpOutlined, DeleteOutlined, EditOutlined, PlusOutlined} from '@ant-design/icons-vue';
import registrationApi from 'vue3/api/modules/registration';
import {t} from '../../registration/i18n';

const loading = ref(true);
const moduleEnabled = ref(false);
const types = ref([]);
const modalOpen = ref(false);
const saving = ref(false);
const editingCode = ref('');
const typeFormRef = ref();
const typeForm = reactive({
  name: {zh: '', en: ''},
  description: {zh: '', en: ''},
});

const columns = computed(() => [
  {title: t('typeName'), key: 'name', width: 230},
  {title: t('typeCode'), dataIndex: 'typeCode', width: 180},
  {title: t('description'), key: 'description'},
  {title: t('projectCount'), dataIndex: 'projectCount', width: 100},
  {title: t('status'), key: 'enabled', width: 100},
  {title: t('operation'), key: 'operation', width: 230},
]);

async function loadData() {
  loading.value = true;
  try {
    const [setting, typeList] = await Promise.all([
      registrationApi.getSetting(),
      registrationApi.searchTypes(),
    ]);
    moduleEnabled.value = Boolean(setting.enabled);
    types.value = typeList;
  } finally {
    loading.value = false;
  }
}

async function updateModule(enabled) {
  const previous = moduleEnabled.value;
  moduleEnabled.value = enabled;
  try {
    await registrationApi.updateSetting({enabled});
    message.success(t('moduleSaved'));
  } catch (error) {
    moduleEnabled.value = previous;
  }
}

function resetForm(type = null) {
  editingCode.value = type ? type.typeCode : '';
  typeForm.name = {
    zh: type && type.name ? type.name.zh : '',
    en: type && type.name ? type.name.en : '',
  };
  typeForm.description = {
    zh: type && type.description ? type.description.zh : '',
    en: type && type.description ? type.description.en : '',
  };
}

function openCreate() {
  resetForm();
  modalOpen.value = true;
}

function openEdit(type) {
  resetForm(type);
  modalOpen.value = true;
}

async function saveType() {
  await typeFormRef.value.validate();
  saving.value = true;
  try {
    const payload = {
      name: {zh: typeForm.name.zh.trim(), en: typeForm.name.en.trim()},
      description: {zh: typeForm.description.zh.trim(), en: typeForm.description.en.trim()},
    };
    if (editingCode.value) {
      await registrationApi.updateType(editingCode.value, payload);
    } else {
      await registrationApi.createType(payload);
    }
    modalOpen.value = false;
    message.success(t('typeSaved'));
    await loadData();
  } finally {
    saving.value = false;
  }
}

function toggleType(type, enabled) {
  const update = async () => {
    await registrationApi.updateType(type.typeCode, {enabled});
    message.success(t('typeSaved'));
    await loadData();
  };
  if (!enabled && Number(type.publishedProjectCount) > 0) {
    Modal.confirm({
      title: t('confirmDisableType'),
      okText: t('disabled'),
      cancelText: t('cancel'),
      onOk: update,
    });
    return;
  }
  update();
}

async function moveType(index, direction) {
  const target = index + direction;
  if (target < 0 || target >= types.value.length) {
    return;
  }
  const typeCodes = types.value.map(type => type.typeCode);
  [typeCodes[index], typeCodes[target]] = [typeCodes[target], typeCodes[index]];
  await registrationApi.sortTypes(typeCodes);
  message.success(t('typeSorted'));
  await loadData();
}

function deleteType(type) {
  if (Number(type.projectCount) > 0) {
    return;
  }
  Modal.confirm({
    title: t('confirmDeleteType'),
    okText: t('delete'),
    okButtonProps: {danger: true},
    cancelText: t('cancel'),
    async onOk() {
      await registrationApi.deleteType(type.typeCode);
      message.success(t('typeDeleted'));
      await loadData();
    },
  });
}

onMounted(loadData);
</script>

<template>
  <div class="registration-types">
    <div class="registration-types__header">
      <div>
        <h2>{{ t('typeSettings') }}</h2>
        <p>{{ t('moduleEnabledTip') }}</p>
      </div>
      <label class="registration-types__module-switch">
        <span>{{ t('moduleEnabled') }}</span>
        <a-switch :checked="moduleEnabled" @change="updateModule" />
      </label>
    </div>

    <div class="registration-types__toolbar">
      <a-button type="primary" @click="openCreate"><PlusOutlined /> {{ t('addType') }}</a-button>
    </div>

    <a-table :columns="columns" :data-source="types" :row-key="type => type.typeCode" :loading="loading" :pagination="false" :scroll="{x: 1040}">
      <template #bodyCell="{column, record, index}">
        <template v-if="column.key === 'name'">
          <strong>{{ record.name.zh }}</strong>
          <div class="registration-types__secondary">{{ record.name.en }}</div>
        </template>
        <template v-else-if="column.key === 'description'">
          <div>{{ record.description.zh || '-' }}</div>
          <div class="registration-types__secondary">{{ record.description.en }}</div>
        </template>
        <template v-else-if="column.key === 'enabled'">
          <a-switch :checked="record.enabled" @change="enabled => toggleType(record, enabled)" />
        </template>
        <template v-else-if="column.key === 'operation'">
          <a-space :size="4">
            <a-tooltip :title="t('moveUp')"><a-button shape="circle" :disabled="index === 0" @click="moveType(index, -1)"><ArrowUpOutlined /></a-button></a-tooltip>
            <a-tooltip :title="t('moveDown')"><a-button shape="circle" :disabled="index === types.length - 1" @click="moveType(index, 1)"><ArrowDownOutlined /></a-button></a-tooltip>
            <a-tooltip :title="t('edit')"><a-button shape="circle" @click="openEdit(record)"><EditOutlined /></a-button></a-tooltip>
            <a-tooltip :title="record.projectCount > 0 ? t('typeInUse') : t('delete')">
              <span><a-button shape="circle" danger :disabled="record.projectCount > 0" @click="deleteType(record)"><DeleteOutlined /></a-button></span>
            </a-tooltip>
          </a-space>
        </template>
      </template>
    </a-table>

    <a-modal v-model:open="modalOpen" :title="editingCode ? t('editType') : t('addType')" :confirm-loading="saving" :ok-text="t('save')" :cancel-text="t('cancel')" @ok="saveType">
      <a-form ref="typeFormRef" :model="typeForm" layout="vertical">
        <a-form-item v-if="editingCode" :label="t('typeCode')">
          <a-input :value="editingCode" disabled />
        </a-form-item>
        <div class="registration-types__form-grid">
          <a-form-item :label="`${t('typeName')} (${t('chinese')})`" :name="['name', 'zh']" :rules="[{required: true, message: t('nameRequired')}]">
            <a-input v-model:value="typeForm.name.zh" :maxlength="80" show-count />
          </a-form-item>
          <a-form-item :label="`${t('typeName')} (${t('english')})`" :name="['name', 'en']" :rules="[{required: true, message: t('nameRequired')}]">
            <a-input v-model:value="typeForm.name.en" :maxlength="80" show-count />
          </a-form-item>
          <a-form-item :label="`${t('description')} (${t('chinese')})`">
            <a-textarea v-model:value="typeForm.description.zh" :rows="3" :maxlength="300" show-count />
          </a-form-item>
          <a-form-item :label="`${t('description')} (${t('english')})`">
            <a-textarea v-model:value="typeForm.description.en" :rows="3" :maxlength="300" show-count />
          </a-form-item>
        </div>
      </a-form>
    </a-modal>
  </div>
</template>

<style scoped>
.registration-types__header,
.registration-types__toolbar,
.registration-types__module-switch {
  display: flex;
  align-items: center;
}

.registration-types__header {
  justify-content: space-between;
  padding-bottom: 20px;
  border-bottom: 1px solid #e3e5e8;
}

.registration-types__header h2 {
  margin: 0 0 6px;
  font-size: 20px;
}

.registration-types__header p {
  margin: 0;
  color: #777b82;
}

.registration-types__module-switch {
  gap: 12px;
  font-weight: 500;
}

.registration-types__toolbar {
  justify-content: flex-end;
  margin: 20px 0 16px;
}

.registration-types__secondary {
  margin-top: 3px;
  color: #858990;
  font-size: 12px;
}

.registration-types__form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0 16px;
}

@media (max-width: 720px) {
  .registration-types__header {
    align-items: flex-start;
    flex-direction: column;
    gap: 16px;
  }

  .registration-types__form-grid {
    grid-template-columns: 1fr;
  }
}
</style>

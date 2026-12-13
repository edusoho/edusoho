<script setup>
import {computed, onBeforeUnmount, onMounted, reactive, ref} from 'vue';
import {message, Modal} from 'ant-design-vue';
import dayjs from 'dayjs';
import registrationApi from 'vue3/api/modules/registration';
import {langText, t, ti} from '../../registration/i18n';

const mountElement = document.getElementById('app');
const permissions = JSON.parse(mountElement.dataset.permissions || '{}');
const taskStorageKey = 'registration-record-export-token';
const initializing = ref(true);
const loading = ref(false);
const records = ref([]);
const types = ref([]);
const projects = ref([]);
const filters = reactive({typeCode: '', registrationId: undefined, keyword: '', submittedRange: []});
const pagination = reactive({current: 1, pageSize: 20, total: 0});
const selectedRecordNos = ref([]);
const selectedRecords = reactive({});
const detailVisible = ref(false);
const detailLoading = ref(false);
const detail = ref(null);
const exportTask = ref(null);
let pollTimer = null;

const columns = computed(() => [
  {title: t('applicant'), dataIndex: 'applicantName', width: 180},
  {title: t('recordNo'), dataIndex: 'recordNo', width: 190},
  {title: t('projectName'), key: 'project', width: 260},
  {title: t('projectType'), key: 'type', width: 170},
  {title: t('submittedTime'), key: 'createdTime', width: 170},
  {title: t('operation'), key: 'operation', width: 120, fixed: 'right'},
]);

const rowSelection = computed(() => ({
  selectedRowKeys: selectedRecordNos.value,
  preserveSelectedRowKeys: true,
  onChange(keys) {
    selectedRecordNos.value = keys;
    Object.keys(selectedRecords).forEach((recordNo) => {
      if (!keys.includes(recordNo)) {
        delete selectedRecords[recordNo];
      }
    });
  },
  onSelect(record, selected) {
    if (selected) {
      selectedRecords[record.recordNo] = record;
    } else {
      delete selectedRecords[record.recordNo];
    }
  },
  onSelectAll(selected, selectedRows, changedRows) {
    changedRows.forEach((record) => {
      if (selected) {
        selectedRecords[record.recordNo] = record;
      } else {
        delete selectedRecords[record.recordNo];
      }
    });
  },
}));

const selectedAttachmentCount = computed(() => Object.values(selectedRecords).reduce(
  (total, record) => total + Number(record.attachmentCount || 0),
  0
));
const selectedAttachmentBytes = computed(() => Object.values(selectedRecords).reduce(
  (total, record) => total + Number(record.attachmentBytes || 0),
  0
));
const taskPercent = computed(() => {
  if (!exportTask.value) {
    return 0;
  }
  if (exportTask.value.status === 'finished') {
    return 100;
  }
  const progress = exportTask.value.progress;
  const processed = Number(progress.records.processed) + Number(progress.attachments.processed);
  const total = Number(progress.records.total) + Number(progress.attachments.total);

  return total ? Math.floor(processed * 100 / total) : 0;
});

function formatTime(timestamp) {
  return timestamp ? dayjs.unix(Number(timestamp)).format('YYYY-MM-DD HH:mm') : '-';
}

function formatSize(bytes) {
  const value = Number(bytes || 0);
  if (value < 1024) {
    return `${value} B`;
  }
  if (value < 1024 * 1024) {
    return `${(value / 1024).toFixed(1)} KB`;
  }
  if (value < 1024 * 1024 * 1024) {
    return `${(value / 1024 / 1024).toFixed(1)} MB`;
  }

  return `${(value / 1024 / 1024 / 1024).toFixed(2)} GB`;
}

function taskStatusText(status) {
  return {
    pending: t('exportPending'),
    processing: t('exportProcessing'),
    retrying: t('exportRetrying'),
    finished: t('exportFinished'),
    failed: t('exportFailed'),
  }[status] || status;
}

async function loadTypes() {
  types.value = await registrationApi.searchTypes();
}

async function loadProjects() {
  const params = {limit: 100};
  if (filters.typeCode) {
    params.typeCode = filters.typeCode;
  }
  const loaded = [];
  let total = 0;
  let batch = [];
  do {
    params.offset = loaded.length;
    const result = await registrationApi.searchProjects(params);
    batch = result.data;
    loaded.push(...batch);
    total = Number(result.paging.total);
  } while (batch.length && loaded.length < total);
  projects.value = loaded;
  if (filters.registrationId && !projects.value.some(project => project.id === filters.registrationId)) {
    filters.registrationId = undefined;
  }
}

async function loadRecords() {
  loading.value = true;
  try {
    const currentPage = Math.max(1, Number(pagination.current) || 1);
    pagination.current = currentPage;
    const params = {
      offset: (currentPage - 1) * pagination.pageSize,
      limit: pagination.pageSize,
    };
    if (filters.typeCode) {
      params.typeCode = filters.typeCode;
    }
    if (filters.registrationId) {
      params.registrationId = filters.registrationId;
    }
    if (filters.keyword.trim()) {
      params.keyword = filters.keyword.trim();
    }
    if (filters.submittedRange && filters.submittedRange.length === 2) {
      params.startTime = filters.submittedRange[0].startOf('day').unix();
      params.endTime = filters.submittedRange[1].endOf('day').unix();
    }
    const result = await registrationApi.searchRecords(params);
    records.value = result.data;
    pagination.total = Number(result.paging.total);
  } finally {
    loading.value = false;
  }
}

async function changeType() {
  filters.registrationId = undefined;
  pagination.current = 1;
  await loadProjects();
  await loadRecords();
}

async function search() {
  pagination.current = 1;
  await loadRecords();
}

async function reset() {
  filters.typeCode = '';
  filters.registrationId = undefined;
  filters.keyword = '';
  filters.submittedRange = [];
  pagination.current = 1;
  await loadProjects();
  await loadRecords();
}

async function changePage(page, pageSize) {
  pagination.current = Math.max(1, Number(page) || 1);
  pagination.pageSize = pageSize;
  await loadRecords();
}

function clearSelection() {
  selectedRecordNos.value = [];
  Object.keys(selectedRecords).forEach(recordNo => delete selectedRecords[recordNo]);
}

async function showDetail(recordNo) {
  if (!permissions.detail) {
    return;
  }
  detailVisible.value = true;
  detailLoading.value = true;
  detail.value = null;
  try {
    detail.value = await registrationApi.getRecord(recordNo);
  } finally {
    detailLoading.value = false;
  }
}

function createExport() {
  if (!permissions.export || !selectedRecordNos.value.length) {
    return;
  }
  Modal.confirm({
    title: t('exportConfirmTitle'),
    content: ti('exportConfirmContent', {
      records: selectedRecordNos.value.length,
      attachments: selectedAttachmentCount.value,
      size: formatSize(selectedAttachmentBytes.value),
    }),
    okText: t('exportSelected'),
    cancelText: t('cancel'),
    async onOk() {
      exportTask.value = await registrationApi.createRecordExport(selectedRecordNos.value);
      localStorage.setItem(taskStorageKey, exportTask.value.token);
      clearSelection();
      message.success(t('exportTaskCreated'));
      schedulePoll();
    },
  });
}

function schedulePoll() {
  clearTimeout(pollTimer);
  if (!exportTask.value || !['pending', 'processing', 'retrying'].includes(exportTask.value.status)) {
    return;
  }
  pollTimer = setTimeout(pollExportTask, 2000);
}

async function pollExportTask() {
  const token = localStorage.getItem(taskStorageKey);
  if (!token) {
    return;
  }
  try {
    exportTask.value = await registrationApi.getRecordExport(token);
    if (Number(exportTask.value.expiredTime) <= dayjs().unix()) {
      localStorage.removeItem(taskStorageKey);
      exportTask.value = null;
      return;
    }
    schedulePoll();
  } catch (error) {
    localStorage.removeItem(taskStorageKey);
    exportTask.value = null;
  }
}

function downloadExport() {
  if (!exportTask.value || !exportTask.value.result || !exportTask.value.result.downloadUrl) {
    return;
  }
  window.location.href = exportTask.value.result.downloadUrl;
}

onMounted(async () => {
  try {
    await Promise.all([loadTypes(), loadProjects()]);
    await loadRecords();
    if (localStorage.getItem(taskStorageKey)) {
      await pollExportTask();
    }
  } finally {
    initializing.value = false;
  }
});

onBeforeUnmount(() => clearTimeout(pollTimer));
</script>

<template>
  <div class="registration-records">
    <div class="registration-records__header">
      <h2>{{ t('recordList') }}</h2>
      <div class="registration-records__selection">
        <span>{{ ti('selectedRecords', {count: selectedRecordNos.length}) }}</span>
        <a-button type="link" :disabled="!selectedRecordNos.length" @click="clearSelection">{{ t('clearSelection') }}</a-button>
        <a-tooltip v-if="!permissions.export" :title="t('exportPermissionDenied')">
          <span><a-button type="primary" disabled>{{ t('exportSelected') }}</a-button></span>
        </a-tooltip>
        <a-button v-else type="primary" :disabled="!selectedRecordNos.length" @click="createExport">
          {{ t('exportSelected') }}
        </a-button>
      </div>
    </div>

    <div v-if="exportTask" class="registration-records__task">
      <div>
        <strong>{{ t('exportTask') }}：{{ taskStatusText(exportTask.status) }}</strong>
        <span v-if="exportTask.error" class="registration-records__task-error">{{ exportTask.error.message }}</span>
      </div>
      <a-progress :percent="taskPercent" :status="exportTask.status === 'failed' ? 'exception' : undefined" />
      <a-button v-if="exportTask.status === 'finished'" type="primary" @click="downloadExport">{{ t('downloadZip') }}</a-button>
    </div>

    <div v-if="initializing" class="registration-records__initializing">
      <a-spin />
    </div>

    <a-empty v-else-if="!types.length" :description="t('contactAdministratorForTypes')">
      <template v-if="permissions.configureTypes" #description>
        <a href="/admin/v2/setting_alias/developer/registration">{{ t('configureRegistrationTypes') }}</a>
      </template>
    </a-empty>

    <template v-else>
      <div class="registration-records__filters">
        <a-select v-model:value="filters.typeCode" :placeholder="t('allTypes')" @change="changeType">
          <a-select-option value="">{{ t('allTypes') }}</a-select-option>
          <a-select-option v-for="type in types" :key="type.typeCode" :value="type.typeCode">
            {{ langText(type.name) }}
          </a-select-option>
        </a-select>
        <a-select
          v-model:value="filters.registrationId"
          allow-clear
          show-search
          option-filter-prop="label"
          :placeholder="t('allProjects')"
        >
          <a-select-option v-for="project in projects" :key="project.id" :value="project.id" :label="langText(project.title)">
            {{ langText(project.title) }}
          </a-select-option>
        </a-select>
        <a-input v-model:value="filters.keyword" allow-clear :placeholder="t('recordKeywordPlaceholder')" @pressEnter="search" />
        <a-range-picker v-model:value="filters.submittedRange" />
        <a-button type="primary" ghost @click="search">{{ t('search') }}</a-button>
        <a-button @click="reset">{{ t('reset') }}</a-button>
      </div>

      <a-table
        :columns="columns"
        :data-source="records"
        :row-key="record => record.recordNo"
        :row-selection="rowSelection"
        :loading="loading"
        :pagination="false"
        :scroll="{x: 1090}"
      >
        <template #bodyCell="{column, record}">
          <template v-if="column.key === 'project'">{{ langText(record.projectTitle) || '-' }}</template>
          <template v-else-if="column.key === 'type'">{{ langText(record.typeName) || record.typeCode || '-' }}</template>
          <template v-else-if="column.key === 'createdTime'">{{ formatTime(record.createdTime) }}</template>
          <template v-else-if="column.key === 'operation'">
            <a-button type="link" :disabled="!permissions.detail" @click="showDetail(record.recordNo)">
              {{ t('viewDetail') }}
            </a-button>
          </template>
        </template>
      </a-table>

      <div class="registration-records__pagination">
        <a-pagination
          v-model:current="pagination.current"
          v-model:pageSize="pagination.pageSize"
          :total="pagination.total"
          :page-size-options="['20', '50', '100']"
          show-size-changer
          show-quick-jumper
          @change="changePage"
        />
      </div>
    </template>

    <a-modal
      v-model:open="detailVisible"
      :title="t('recordDetail')"
      :width="900"
      :footer="null"
      :body-style="{maxHeight: 'calc(100vh - 180px)', overflowY: 'auto'}"
      centered
    >
      <div v-if="detailLoading" class="registration-records__modal-loading">{{ t('loading') }}...</div>
      <div v-else-if="detail" class="registration-records__detail">
        <a-descriptions class="registration-records__descriptions" :column="1" bordered size="small">
          <a-descriptions-item :label="t('recordNo')">{{ detail.recordNo }}</a-descriptions-item>
          <a-descriptions-item :label="t('projectName')">{{ langText(detail.projectTitle) }}</a-descriptions-item>
          <a-descriptions-item :label="t('projectType')">{{ langText(detail.typeName) || detail.typeCode }}</a-descriptions-item>
          <a-descriptions-item :label="t('submittedTime')">{{ formatTime(detail.createdTime) }}</a-descriptions-item>
        </a-descriptions>

        <h3>{{ t('basicInfo') }}</h3>
        <a-descriptions class="registration-records__descriptions" :column="1" bordered size="small">
          <a-descriptions-item v-for="field in detail.baseFields" :key="field.key" :label="field.label">
            {{ field.value || '-' }}
          </a-descriptions-item>
        </a-descriptions>

        <h3>{{ t('registrationInfo') }}</h3>
        <a-empty v-if="!detail.customFields.length" :description="t('noCustomFields')" />
        <a-descriptions v-else class="registration-records__descriptions" :column="1" bordered size="small">
          <a-descriptions-item v-for="field in detail.customFields" :key="field.key" :label="field.label">
            {{ field.value || '-' }}
          </a-descriptions-item>
        </a-descriptions>

        <h3>{{ t('attachmentMaterials') }}</h3>
        <a-empty v-if="!detail.attachments.length" :description="t('noAttachments')" />
        <div v-else class="registration-records__attachments">
          <div v-for="file in detail.attachments" :key="file.fieldKey" class="registration-records__attachment">
            <div>
              <strong>{{ file.label }}</strong>
              <span>{{ file.name }} · {{ formatSize(file.size) }}</span>
            </div>
            <a-button v-if="permissions.download" type="link" :href="file.downloadUrl">{{ t('download') }}</a-button>
          </div>
        </div>
      </div>
    </a-modal>
  </div>
</template>

<style scoped>
.registration-records {
  min-width: 0;
}

.registration-records__header,
.registration-records__selection,
.registration-records__filters,
.registration-records__task,
.registration-records__pagination,
.registration-records__attachment {
  display: flex;
  align-items: center;
}

.registration-records__header {
  justify-content: space-between;
  margin-bottom: 16px;
}

.registration-records__header h2 {
  margin: 0;
  font-size: 18px;
  font-weight: 500;
}

.registration-records__initializing {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 240px;
}

.registration-records__selection {
  gap: 8px;
}

.registration-records__task {
  gap: 16px;
  margin-bottom: 16px;
  padding: 12px 16px;
  border-left: 3px solid #46c37b;
  background: #f5f8f6;
}

.registration-records__task > div:first-child {
  flex: 0 0 220px;
}

.registration-records__task .ant-progress {
  flex: 1;
  margin: 0;
}

.registration-records__task-error {
  display: block;
  margin-top: 4px;
  color: #d4380d;
  font-size: 12px;
}

.registration-records__filters {
  gap: 12px;
  margin-bottom: 16px;
}

.registration-records__filters .ant-select:first-child {
  width: 160px;
}

.registration-records__filters .ant-select:nth-child(2) {
  width: 240px;
}

.registration-records__filters .ant-input-affix-wrapper {
  width: 240px;
}

.registration-records__pagination {
  justify-content: flex-end;
  margin-top: 20px;
}

.registration-records__modal-loading {
  padding: 48px 0;
  color: #7a7e85;
  text-align: center;
}

.registration-records__detail h3 {
  margin: 24px 0 10px;
  font-size: 16px;
  font-weight: 600;
  line-height: 24px;
}

.registration-records__descriptions :deep(.ant-descriptions-item-label) {
  width: 136px;
  color: #535963;
  white-space: nowrap;
}

.registration-records__descriptions :deep(.ant-descriptions-item-content) {
  min-width: 0;
  word-break: break-word;
}

.registration-records__attachments {
  overflow: hidden;
  border: 1px solid #f0f0f0;
  border-radius: 6px;
}

.registration-records__attachment {
  justify-content: space-between;
  min-height: 64px;
  padding: 10px 16px;
  border-bottom: 1px solid #f0f0f0;
}

.registration-records__attachment:last-child {
  border-bottom: 0;
}

.registration-records__attachment > div {
  min-width: 0;
}

.registration-records__attachment strong,
.registration-records__attachment span {
  display: block;
}

.registration-records__attachment span {
  margin-top: 4px;
  color: #7a7e85;
  font-size: 12px;
  word-break: break-word;
}

.registration-records__attachment .ant-btn {
  flex: none;
  margin-left: 16px;
}

@media (max-width: 1200px) {
  .registration-records__header,
  .registration-records__filters {
    align-items: flex-start;
    flex-wrap: wrap;
  }
}
</style>

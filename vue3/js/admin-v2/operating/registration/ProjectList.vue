<script setup>
import {computed, onMounted, reactive, ref} from 'vue';
import {message, Modal} from 'ant-design-vue';
import {useRoute, useRouter} from 'vue-router';
import {CaretDownOutlined} from '@ant-design/icons-vue';
import dayjs from 'dayjs';
import registrationApi from 'vue3/api/modules/registration';
import {langText, t} from '../../registration/i18n';

const route = useRoute();
const router = useRouter();
const initializing = ref(true);
const loading = ref(false);
const types = ref([]);
const projects = ref([]);
const activeTypeCode = ref(typeof route.query.typeCode === 'string' ? route.query.typeCode : '');
const filters = reactive({keyword: '', status: ''});
const pagination = reactive({current: 1, pageSize: 20, total: 0});

const columns = computed(() => [
  {title: t('projectName'), key: 'name', width: 280},
  {title: t('status'), key: 'status', width: 110},
  {title: t('registeredCount'), dataIndex: 'registeredCount', width: 110},
  {title: t('deadline'), key: 'deadline', width: 170},
  {title: t('applyEnabled'), key: 'applyEnabled', width: 130},
  {title: t('operation'), key: 'operation', width: 120, fixed: 'right'},
]);

const activeType = computed(() => types.value.find(item => item.typeCode === activeTypeCode.value));
const canCreate = computed(() => activeType.value && activeType.value.enabled);

function statusText(status) {
  return {draft: t('draft'), published: t('published'), offline: t('offlineStatus')}[status] || status;
}

function statusColor(status) {
  return {draft: 'default', published: 'success', offline: 'warning'}[status] || 'default';
}

function formatTime(timestamp) {
  return timestamp ? dayjs.unix(Number(timestamp)).format('YYYY-MM-DD HH:mm') : '-';
}

async function loadTypes() {
  types.value = await registrationApi.searchTypes();
  if (!activeTypeCode.value || !types.value.some(item => item.typeCode === activeTypeCode.value)) {
    activeTypeCode.value = types.value.length ? types.value[0].typeCode : '';
  }
}

async function loadProjects() {
  if (!activeTypeCode.value) {
    projects.value = [];
    pagination.total = 0;
    return;
  }
  loading.value = true;
  try {
    const currentPage = Math.max(1, Number(pagination.current) || 1);
    pagination.current = currentPage;
    const params = {
      typeCode: activeTypeCode.value,
      offset: (currentPage - 1) * pagination.pageSize,
      limit: pagination.pageSize,
    };
    if (filters.keyword.trim()) {
      params.keyword = filters.keyword.trim();
    }
    if (filters.status) {
      params.status = filters.status;
    }
    const result = await registrationApi.searchProjects(params);
    projects.value = result.data;
    pagination.total = Number(result.paging.total);
  } finally {
    loading.value = false;
  }
}

async function selectType() {
  pagination.current = 1;
  await router.replace({name: 'projects', query: {typeCode: activeTypeCode.value}});
  await loadProjects();
}

async function search() {
  pagination.current = 1;
  await loadProjects();
}

async function reset() {
  filters.keyword = '';
  filters.status = '';
  await search();
}

function createProject() {
  router.push({name: 'project-editor', query: {typeCode: activeTypeCode.value}});
}

function editProject(id) {
  router.push({name: 'project-editor', query: {id, typeCode: activeTypeCode.value}});
}

function editForm(record) {
  router.push({name: 'form-builder', params: {id: record.id}, query: {typeCode: activeTypeCode.value}});
}

async function publishProject(record) {
  await registrationApi.publishProject(record.id);
  message.success(t('projectPublished'));
  await loadProjects();
}

function offlineProject(record) {
  Modal.confirm({
    title: t('confirmOfflineProject'),
    okText: t('offline'),
    cancelText: t('cancel'),
    async onOk() {
      await registrationApi.offlineProject(record.id);
      message.success(t('projectOffline'));
      await loadProjects();
    },
  });
}

function deleteProject(record) {
  Modal.confirm({
    title: t('confirmDeleteProject'),
    okText: t('delete'),
    okButtonProps: {danger: true},
    cancelText: t('cancel'),
    async onOk() {
      await registrationApi.deleteProject(record.id);
      message.success(t('projectDeleted'));
      await loadProjects();
    },
  });
}

async function toggleApply(record, enabled) {
  const previous = record.applyEnabled;
  record.applyEnabled = enabled;
  try {
    await registrationApi.updateProject(record.id, {applyEnabled: enabled});
  } catch (error) {
    record.applyEnabled = previous;
  }
}

async function changePage(page, pageSize) {
  pagination.current = Math.max(1, Number(page) || 1);
  pagination.pageSize = pageSize;
  await loadProjects();
}

onMounted(async () => {
  try {
    await loadTypes();
    await loadProjects();
  } finally {
    initializing.value = false;
  }
});
</script>

<template>
  <div class="registration-projects">
    <div class="registration-projects__header">
      <h2>{{ t('projectList') }}</h2>
      <a-button type="primary" :disabled="!canCreate" @click="createProject">
        {{ t('newProject') }}
      </a-button>
    </div>

    <div v-if="initializing" class="registration-projects__initializing">
      <a-spin />
    </div>

    <a-empty v-else-if="!types.length" :description="t('noAvailableType')" />

    <template v-else>
      <a-tabs v-model:activeKey="activeTypeCode" @change="selectType">
        <a-tab-pane v-for="type in types" :key="type.typeCode">
          <template #tab>
            <span>{{ langText(type.name) }}</span>
            <a-tag v-if="!type.enabled" class="ml-8">{{ t('disabled') }}</a-tag>
          </template>
        </a-tab-pane>
      </a-tabs>

      <a-alert v-if="activeType && !activeType.enabled" class="mb-16" type="warning" show-icon :message="t('typeDisabledCreate')" />

      <div class="registration-projects__filters">
        <a-input v-model:value="filters.keyword" allow-clear :placeholder="t('keywordPlaceholder')" @pressEnter="search" />
        <a-select v-model:value="filters.status" :placeholder="t('status')">
          <a-select-option value="">{{ t('all') }}</a-select-option>
          <a-select-option value="draft">{{ t('draft') }}</a-select-option>
          <a-select-option value="published">{{ t('published') }}</a-select-option>
          <a-select-option value="offline">{{ t('offlineStatus') }}</a-select-option>
        </a-select>
        <a-button type="primary" ghost @click="search">{{ t('search') }}</a-button>
        <a-button @click="reset">{{ t('reset') }}</a-button>
      </div>

      <a-table
        :columns="columns"
        :data-source="projects"
        :row-key="record => record.id"
        :loading="loading"
        :pagination="false"
        :scroll="{x: 930}"
      >
        <template #bodyCell="{column, record}">
          <template v-if="column.key === 'name'">
            <div class="registration-projects__name">{{ langText(record.title) || '-' }}</div>
            <div class="registration-projects__subtitle">{{ langText(record.subtitle) }}</div>
          </template>
          <template v-else-if="column.key === 'status'">
            <a-tag :color="statusColor(record.status)">{{ statusText(record.status) }}</a-tag>
          </template>
          <template v-else-if="column.key === 'deadline'">
            {{ formatTime(record.deadline) }}
          </template>
          <template v-else-if="column.key === 'applyEnabled'">
            <a-switch :checked="record.applyEnabled" @change="enabled => toggleApply(record, enabled)" />
          </template>
          <template v-else-if="column.key === 'operation'">
            <a-dropdown-button :trigger="['click']" @click="editProject(record.id)">
              {{ t('edit') }}
              <template #overlay>
                <a-menu>
                  <a-menu-item key="form" @click="editForm(record)">
                    {{ record.formLocked ? t('viewForm') : t('formBuilder') }}
                  </a-menu-item>
                  <a-menu-item
                    v-if="record.status !== 'published'"
                    key="publish"
                    :disabled="!activeType || !activeType.enabled"
                    @click="publishProject(record)"
                  >
                    {{ record.status === 'offline' ? t('republish') : t('publish') }}
                  </a-menu-item>
                  <a-menu-item v-else key="offline" @click="offlineProject(record)">{{ t('offline') }}</a-menu-item>
                  <a-menu-item key="delete" danger :disabled="record.status === 'published'" @click="deleteProject(record)">
                    {{ t('delete') }}
                  </a-menu-item>
                </a-menu>
              </template>
              <template #icon><CaretDownOutlined /></template>
            </a-dropdown-button>
          </template>
        </template>
      </a-table>

      <div class="registration-projects__pagination">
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
  </div>
</template>

<style scoped>
.registration-projects {
  min-width: 0;
}

.registration-projects__header,
.registration-projects__filters,
.registration-projects__pagination {
  display: flex;
  align-items: center;
}

.registration-projects__header {
  justify-content: space-between;
  margin-bottom: 16px;
}

.registration-projects__header h2 {
  margin: 0;
  font-size: 18px;
  font-weight: 500;
}

.registration-projects__initializing {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 240px;
}

.registration-projects__filters {
  gap: 12px;
  margin-bottom: 16px;
}

.registration-projects__filters .ant-input-affix-wrapper {
  width: 320px;
}

.registration-projects__filters .ant-select {
  width: 150px;
}

.registration-projects__name {
  overflow: hidden;
  color: #24262b;
  font-weight: 500;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.registration-projects__subtitle {
  overflow: hidden;
  margin-top: 4px;
  color: #7a7e85;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.registration-projects__pagination {
  justify-content: flex-end;
  margin-top: 20px;
}

@media (max-width: 820px) {
  .registration-projects__header,
  .registration-projects__filters {
    align-items: stretch;
    flex-direction: column;
  }

  .registration-projects__filters .ant-input-affix-wrapper,
  .registration-projects__filters .ant-select {
    width: 100%;
  }
}
</style>

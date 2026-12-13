<script setup>
import {SearchOutlined} from '@ant-design/icons-vue';
import {ref, watch} from 'vue';
import Api from '../../../../../../api';

const modalVisible = defineModel();
const emit = defineEmits(['ok']);

const nickname = ref('');

const teachers = ref([]);
const table = {
  columns: [
    {
      key: 'nickname',
      dataIndex: 'nickname',
      title: '讲师',
      width: '40%',
      ellipsis: true,
    },
    {
      key: 'title',
      dataIndex: 'title',
      title: '头衔',
      width: '40%',
      ellipsis: true,
    },
    {
      key: 'operation',
      title: '选择',
      width: '20%',
    },
  ],
  loading: false,
};

const pagination = {
  current: 1,
  total: 0,
  pageSize: 10,
  onChange: (page, pageSize) => {
    pagination.current = page;
    pagination.pageSize = pageSize;
    onSearch();
  },
};

async function onSearch() {
  table.loading = true;
  try {
    const params = {
      nickname: nickname.value,
      limit: pagination.pageSize,
      offset: (pagination.current - 1) * pagination.pageSize
    };
    const {data, paging} = await Api.teacher.search(params);
    pagination.total = paging.total;
    teachers.value = data;
  } finally {
    table.loading = false;
  }
}

function onSelect(uuid, nickname, title, avatar) {
  const params = {
    userId: uuid,
    userName: nickname,
    title,
    avatar
  };
  emit('ok', params);
  closeModal();
}

function clear() {
  nickname.value = '';
  pagination.current = 1;
  pagination.total = 0;
  teachers.value = [];
}

function closeModal() {
  clear();
  modalVisible.value = false;
}

watch(() => [nickname.value, modalVisible.value], ([newNickname, newModalVisible]) => {
  if (newModalVisible) {
    onSearch();
  }
});
</script>

<template>
  <a-modal
    v-model:open="modalVisible"
    title="选择名师"
    :centered="true"
    :width="734"
    :footer="null"
    @cancel="closeModal"
  >
    <div class="flex flex-col pt-24 gap-16 h-500 justify-between">
      <div class="flex flex-col gap-16">
        <a-input v-model:value.trim="nickname" placeholder="搜索名师" @change="onSearch" class="w-372">
          <template #suffix>
            <SearchOutlined class="text-[#d9d9d9]"/>
          </template>
        </a-input>
        <a-table
          :columns="table.columns"
          :data-source="teachers"
          :row-key="record => record.id"
          :pagination="false"
          :loading="table.loading"
          :scroll="{ y: 325 }"
          :locale="{ emptyText: '暂无数据' }"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'nickname'">
              <div class="flex items-center gap-16">
                <a-avatar :size="32" :src="record.avatar.small" class="shrink-0"></a-avatar>
                <div class="truncate">{{ record.nickname }}</div>
              </div>
            </template>
            <template v-if="column.key === 'title'">
              <div class="truncate">{{ record.title === '' ? '-' : record.title }}</div>
            </template>
            <template v-if="column.key === 'operation'">
              <a-button type="link" size="small" @click="onSelect(record.uuid, record.nickname, record.title, record.avatar.large)">选择
              </a-button>
            </template>
          </template>
        </a-table>
      </div>
      <div class="flex justify-center">
        <a-pagination
          v-model:current="pagination.current"
          :total="pagination.total"
          :page-size="pagination.pageSize"
          show-less-items
          :show-size-changer="false"
          @change="pagination.onChange"
        />
      </div>
    </div>
  </a-modal>
</template>

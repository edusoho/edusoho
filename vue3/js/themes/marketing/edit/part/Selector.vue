<script setup>
import {SearchOutlined} from '@ant-design/icons-vue';
import {reactive, ref, watch} from 'vue';
import Api from '../../../../../api';
import draggable from 'vuedraggable';
import {TreeSelect} from 'ant-design-vue';
import {isFree} from '../../../../common';
import { message } from 'ant-design-vue';

const props = defineProps({
  selectedIndex: Number,
  homepageSetting: Object,
  originCategories: Array,
  type: String
});

const componentNameMap = {
  'course': '课程',
  'classroom': '班级',
  'itemBankExercise': '题库练习',
  'openCourse': '公开课',
}

const selectorDrawerVisible = defineModel('selectorDrawerVisible', { type: Boolean })
function closeSelectorDrawer() {
  clear();
  selectorDrawerVisible.value = false
}

const goodsList = ref([]);
const selectedGoodsList = ref([]);
const title = ref();
const categoryIds = ref([]);

const pagination = reactive({
  current: 1,
  total: 100,
  pageSize: 10,
  onChange: (page, pageSize) => {
    pagination.current = page;
    pagination.pageSize = pageSize;
    getGoodsList();
  },
});

async function getGoodsList() {
  const params = {
    offset: (pagination.current - 1) * pagination.pageSize,
    limit: pagination.pageSize,
    title: title.value,
    categoryIds: categoryIds.value.map(item => item.value),
    sort: '-createdTime'
  };
  let res = {}
  if (props.type === 'course') {
    res = await Api.courseSet.search(params);
  } else if (props.type === 'classroom') {
    res = await Api.classroom.search(params);
  } else if (props.type === 'openCourse') {
    res = await Api.openCourse.search(params);
  } else if (props.type === 'itemBankExercise') {
    res = await Api.itemBankExercise.search(params);
  }
  goodsList.value = res.data;
  pagination.total = res.paging.total;
}

async function onSearch() {
  pagination.current = 1;
  await getGoodsList();
}

watch(() => [title.value, categoryIds.value, props.type], async () => {
  await onSearch();
}, { immediate: true, deep: true })

watch(() => props.originCategories, () => {
  categories.value = props.originCategories;
})

function toggleSelectedGoods(goods) {
  if (selectedGoodsList.value.length >= 12) {
    message.warning(`最多只能选择12个${componentNameMap[props.type]}`);
    return;
  }
  if (!selectedGoodsList.value.some(item => item.id === goods.id)) {
    selectedGoodsList.value.push(goods)
  } else {
    selectedGoodsList.value = selectedGoodsList.value.filter(item => item.id !== goods.id)
  }
}

function clear() {
  title.value = '';
  categoryIds.value = [];
  selectedGoodsList.value = [];
}

const emit = defineEmits(['finish']);

function finishSelect() {
  emit('finish', {
    selectedIds: selectedGoodsList.value.map(item => item.id)
  });
  console.log('finishSelect', selectedGoodsList.value.map(item => item.id));
  selectedGoodsList.value = [];
  closeSelectorDrawer()
}

watch(() => selectorDrawerVisible.value, async (newVal) => {
  if (!newVal) return;
  if (props.homepageSetting.content[props.selectedIndex].data.displayData.length > 0) {
    const params = {
      ids: props.homepageSetting.content[props.selectedIndex].data.displayData,
      limit: 12
    }
    let res = {};
    if (props.type === 'course') {
      res = await Api.courseSet.search(params);
    } else if (props.type === 'classroom') {
      res = await Api.classroom.search(params);
    } else if (props.type === 'openCourse') {
      res = await Api.openCourse.search(params);
    } else if (props.type === 'itemBankExercise') {
      res = await Api.itemBankExercise.search(params);
    }
    selectedGoodsList.value = res.data;
  }
}, { immediate: true, deep: true })

const categories = ref([]);

watch(() => categoryIds.value, (newVal) => {
  if (newVal && newVal.length >= 10) {
    disableUnselectedNodes(categories.value, newVal);
  } else {
    enableAllNodes(categories.value);
  }
}, { deep: true });

function disableUnselectedNodes(nodes, selectedValues) {
  nodes.forEach(node => {
    if (!selectedValues.map(item => item.value).includes(node.value)) {
      node.disabled = true;
    }
    if (node.children && node.children.length > 0) {
      disableUnselectedNodes(node.children, selectedValues);
    }
  });
}

function enableAllNodes(nodes) {
  nodes.forEach(node => {
    node.disabled = false;
    if (node.children && node.children.length > 0) {
      enableAllNodes(node.children);
    }
  });
}

function removeSelectedGoods(goods) {
  selectedGoodsList.value = selectedGoodsList.value.filter(item => item.id !== goods.id)
}
</script>

<template>
  <a-drawer
    v-model:open="selectorDrawerVisible"
    :body-style="{ padding: 0 }"
    :width="926"
    :closable="false"
    :title="componentNameMap[type]"
    placement="right"
    :maskClosable="false"
  >
    <div class="flex h-full">
      <div class="flex w-592 flex-col">
        <div class="flex grow flex-col">
          <div class="flex gap-16 px-16 py-12 bg-[#F5F5F5]">
            <a-input class="flex-1 max-w-272" v-model:value="title" :placeholder="`搜索${componentNameMap[type]}`">
              <template #suffix>
                <SearchOutlined class="text-[#F5F5F5]"/>
              </template>
            </a-input>
            <a-tree-select
              class="flex-1 max-w-272"
              v-model:value="categoryIds"
              :dropdown-style="{ maxHeight: '400px', overflow: 'auto' }"
              :placeholder="`请选择/搜索${componentNameMap[type]}分类`"
              treeCheckStrictly
              :max-tag-count="1"
              allow-clear
              tree-checkable
              tree-default-expand-all
              :tree-data="categories"
              tree-node-filter-prop="label"
              :show-checked-strategy="TreeSelect.SHOW_ALL"
            >
            </a-tree-select>
          </div>
          <div v-if="goodsList.length > 0" class="p-20 grid gap-12 grid-cols-2">
            <div v-for="(goods, index) in goodsList" :key="index"
                 class="rounded-[6px]  p-12 flex gap-8 border border-solid bg-white"
                 :class="{ 'border-[#F0F0F0]': !selectedGoodsList.map(item => item.id).includes(goods.id), 'border-[#165DFF]': selectedGoodsList.map(item => item.id).includes(goods.id), 'cursor-pointer': selectedGoodsList.length < 12, 'cursor-not-allowed': selectedGoodsList.length >= 12 }"
                 @click="toggleSelectedGoods(goods)"
            >
              <img v-if="type === 'course'" class="w-120 h-68 rounded-[4px]" :src="goods?.cover?.middle" alt="">
              <img v-else-if="['classroom', 'itemBankExercise'].includes(type)" class="w-120 h-68 rounded-[4px]" :src="goods?.cover?.middle" alt="">
              <img v-else-if="type === 'openCourse'" class="w-120 h-68 rounded-[4px]" :src="goods?.middlePicture" alt="">
              <div class="flex flex-col justify-between">
                <div class="text-[#272E3B] text-[14px] font-normal leading-[22px] overflow-hidden text-ellipsis line-clamp-2 h-44 break-all w-full">{{ goods?.title }}</div>
                <div v-if="type === 'course'" class="text-[#FF6838] text-[12px] font-normal leading-[18px]">{{ isFree(goods.course.price) ? '免费' : `¥${ goods.course.price }` }}</div>
                <div v-if="['classroom', 'itemBankExercise'].includes(type)" class="text-[#FF6838] text-[12px] font-normal leading-[18px]">{{ isFree(goods.price) ? '免费' : `¥${ goods.price }` }}</div>
              </div>
            </div>
          </div>
          <div v-else class="flex justify-center items-center h-full">
            <a-empty/>
          </div>
        </div>
        <div class="px-20 py-16 flex justify-center">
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
      <a-divider type="vertical" class="mx-0 h-full"></a-divider>
      <div class="flex flex-col w-334 h-full relative">
        <div class="absolute left-0 top-0 flex flex-col gap-8 p-20 w-full">
          <div class="flex justify-between items-center">
            <div class="text-[#272E3B] text-[14px] font-medium leading-[22px]">已选列表</div>
            <div class="text-[#6B7785] text-[14px] font-normal leading-[22px] cursor-pointer" @click="clear">清空</div>
          </div>
          <div class="text-[#86909C] text-[14px] font-normal leading-[22px]">首页将按下方顺序展示，可拖动排序</div>
        </div>
        <div class="h-[calc(100%-137px)] mt-72 mb-65 p-20 min-h-0 overflow-y-auto">
          <draggable
            class="flex flex-col gap-12 min-h-full"
            v-model="selectedGoodsList"
            group="selectedGoods"
            item-key="id"
            v-if="selectedGoodsList.length > 0"
          >
            <template #item="{ element: goods }">
              <div class="flex items-center gap-8 p-12 border border-solid border-[#F0F0F0] cursor-move rounded-[6px] bg-white group">
                <img class="size-16" src="../../../../../img/themes/marketing/move.svg" alt="">
                <img v-if="type === 'course'" class="w-120 h-68 rounded-[4px]" :src="goods?.cover?.middle" alt="">
                <img v-else-if="['classroom', 'itemBankExercise'].includes(type)" class="w-120 h-68 rounded-[4px]" :src="goods?.cover?.middle" alt="">
                <img v-else-if="type === 'openCourse'" class="w-120 h-68 rounded-[4px]" :src="goods?.middlePicture" alt="">
                <div class="flex flex-col justify-between grow">
                  <div class="text-[#272E3B] text-[14px] font-normal leading-[22px] overflow-hidden text-ellipsis line-clamp-2 h-44 break-all w-full">{{goods?.title }}</div>
                  <div v-if="type === 'course'" class="text-[#FF6838] text-[12px] font-normal leading-[18px]">{{isFree(goods.course.price) ? '免费' : `¥${goods.course.price}` }}</div>
                  <div v-if="['classroom', 'itemBankExercise'].includes(type)" class="text-[#FF6838] text-[12px] font-normal leading-[18px]">{{isFree(goods.price) ? '免费' : `¥${goods.price}` }}</div>
                </div>
                <img class="size-20 p-3 bg-white z-10 cursor-pointer hidden group-hover:block" src="../../../../../img/themes/marketing/gray-remove.svg" alt="" @click="removeSelectedGoods(goods)">
              </div>
            </template>
          </draggable>
          <div v-else class="flex justify-center items-center h-full">
            <a-empty/>
          </div>
        </div>
        <div class="absolute left-0 bottom-0 flex flex-col w-full">
          <a-divider class="my-0"></a-divider>
          <div class="h-64 w-full px-20 py-16 flex justify-end bg-white relative z-10">
            <div class="flex gap-12">
              <a-button @click="closeSelectorDrawer">取消</a-button>
              <a-button type="primary" @click="finishSelect">完成</a-button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </a-drawer>
</template>

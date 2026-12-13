<script setup>
import {onMounted, ref, watch} from 'vue';
import Api from '../../../../api';
import {getDecimalPart, getIntegerPart, isFree} from '../../../common';
import Operation from './Operation.vue';
import {flattenCategories, initDisplayedCategories} from '../index.js';

const props = defineProps({
  index: Number,
  selectedIndex: Number,
  content: Object,
  contentLength: Number,
  color: String,
  goods: Object,
});

const emit = defineEmits(['edit', 'up', 'down', 'remove']);

function edit() {
  emit('edit', {index: props.index});
}

function up() {
  emit('up');
}

function down() {
  emit('down');
}

function remove() {
  emit('remove');
}

onMounted(async () => {
  await getCategories();
  displayedCategories.value = initDisplayedCategories(props.content.data.categories, categories.value);
  if (['-createdTime', '-studentNum'].includes(props.content.data.displayType)
    && props.content.data.displayCategory
    && displayedCategories.value.length > 0) {
    selectedCategoryId.value = displayedCategories.value[0].value;
  }
});

const classroomList = ref([]);
const categories = ref([]);
const displayedCategories = ref([]);
const selectedCategoryId = ref('');

async function getCategories() {
  const res = await Api.category.get('classroom');
  categories.value = flattenCategories(res);
}

function selectCategory(value) {
  selectedCategoryId.value = value;
}

watch(() => [
  props.content.data.displayCategory,
  props.content.data.categories,
], async ([newDisplayCategory, newCategory]) => {
  if (newDisplayCategory && ['-createdTime', '-studentNum', '-recommendedSeq'].includes(props.content.data.displayType)) {
    displayedCategories.value = initDisplayedCategories(props.content.data.categories, categories.value);
    if (displayedCategories.value.length > 0) {
      selectedCategoryId.value = displayedCategories.value[0].value;
    } else {
      selectedCategoryId.value = '';
    }
  } else if (!newDisplayCategory && ['-createdTime', '-studentNum', '-recommendedSeq'].includes(props.content.data.displayType)) {
    selectedCategoryId.value = '';
    const res = await Api.classroom.search({
      sort: props.content.data.displayType,
      offset: 0,
      limit: props.content.data.displayNum,
    });
    classroomList.value = res.data;
  }
});

watch(() => selectedCategoryId.value, async (newVal) => {
  const baseParams = {
    sort: props.content.data.displayType,
    offset: 0,
    limit: props.content.data.displayNum,
  };
  const res = await Api.classroom.search(newVal === '' ? baseParams : {
    ...baseParams,
    categoryId: newVal
  });
  classroomList.value = res.data;
});

watch(() => [
  props.content.data.displayNum,
  props.content.data.displayType,
  props.content.data.displayData,
], async ([newDisplayNum, newDisplayType, newDisplayData]) => {
  if (['-createdTime', '-studentNum'].includes(newDisplayType)) {
    const params = {
      sort: newDisplayType || '-createdTime',
      offset: 0,
      limit: newDisplayNum || '4'
    };
    const res = await Api.classroom.search(selectedCategoryId.value === '' ? params : {
      ...params,
      categoryId: selectedCategoryId.value
    });
    classroomList.value = res.data;
  } else if (newDisplayType === '-recommendedSeq') {
    const params = {
      sort: '-recommendedSeq',
      offset: 0,
      limit: newDisplayNum || '4'
    };
    const res = await Api.classroom.search(params);
    classroomList.value = res.data;
  } else if (newDisplayType === 'custom') {
    if (newDisplayData.length > 0) {
      const params = {
        ids: newDisplayData,
        limit: newDisplayNum || '4'
      };
      const res = await Api.classroom.search(params);
      classroomList.value = res.data.slice(0, newDisplayNum || '4');
    } else {
      classroomList.value = [];
    }
  }
}, {immediate: true});
</script>

<template>
  <div class="flex justify-center bg-white relative" @click="edit">
    <div v-if="index === selectedIndex">
      <div
        class="absolute top-0 left-0 w-full h-full border-2 border-dashed border-[#165DFF] bg-[#165DFF]/10 z-50"></div>
      <Operation
        :index="index"
        :content="content"
        :content-length="contentLength"
        @up="up"
        @down="down"
        @remove="remove"/>
    </div>
    <div class="w-1200 flex flex-col py-44 gap-24">
      <div class="flex justify-between items-center gap-24">
        <div class="text-[24px] text-[rgba(0,0,0,0.88)] leading-[32px] font-medium text-nowrap min-w-0 max-w-350 truncate">
          {{ content?.data?.name ? content.data.name : '班级' }}
        </div>
        <div
          v-if="['-createdTime', '-studentNum'].includes(content.data.displayType) && content.data.displayCategory && displayedCategories.length > 0"
          class="grow flex gap-24 relative z-[60] overflow-y-auto no-scrollbar">
          <transition-group>
            <div v-for="item in displayedCategories" :key="item.value"
                 class="transition-all duration-500 cursor-pointer relative font-normal text-nowrap"
                 @click="selectCategory(item.value)">
              <div class="text-[16px] leading-[28px]"
                   :class="{ 'text-[--primary-color]': selectedCategoryId === item.value, 'text-[rgba(0,0,0,0.65)]': !selectedCategoryId === item.value }"
                   :style="{ '--primary-color': color }">{{ item.label }}
              </div>
              <div v-if="selectedCategoryId === item.value"
                   class="flex w-full justify-center absolute left-0 -bottom-0 h-fit z-60">
                <div class="bg-[--primary-color] w-24 h-3 rounded-[999px]" :style="{ '--primary-color': color }"></div>
              </div>
            </div>
          </transition-group>
        </div>
        <div class="flex items-center gap-4 cursor-pointer">
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] leading-[22px] font-normal text-nowrap">更多</div>
          <img class="size-16" src="../../../../img/themes/marketing/gray-right-arrow.svg" alt="">
        </div>
      </div>
      <div v-if="classroomList.length > 0" class="grid gap-20 grid-cols-4">
        <div v-for="classroom in classroomList" class="flex flex-col mt-27 rounded-[12px] cursor-pointer card">
          <div class="relative h-160">
            <img class="relative w-full h-160 rounded-t-[12px] z-30" :src="classroom.cover.middle" alt=""/>
            <div class="absolute -top-17 left-12 w-261 h-177 bg-[--primary-color] opacity-20 z-10 rounded-t-[10px]"
                 :style="{ '--primary-color': color }"></div>
            <div class="absolute -top-27 left-24 w-237 h-187 bg-[--primary-color] opacity-[.08] rounded-t-[8px]"
                 :style="{ '--primary-color': color }"></div>
            <div v-if="classroom.vipLevelId != 0"
                 class="flex items-center rounded-[999px] px-4 bg-[rgba(0,0,0,0.60)] gap-4 absolute right-8 top-8 z-40"
                 style="backdrop-filter: blur(6px);">
              <img class="size-12" src="../../../../img/themes/marketing/vip-free.png" alt="">
              <div class="text-white text-[12px] leading-[20px] font-medium">会员免费</div>
            </div>
          </div>
          <div class="flex p-16 flex-col">
            <div class="flex flex-col">
              <div class="text-[rgba(0,0,0,0.88)] text-[16px] leading-[28px] font-medium break-words"
                   :class="{ 'overflow-hidden text-ellipsis line-clamp-2 h-56': classroom.service.length === 0, 'truncate mb-10': classroom.service.length > 0 }">
                {{ classroom.title }}
              </div>
              <div v-if="classroom.service.length > 0" class="flex gap-6">
                <div v-for="service in classroom.service.slice(0, 2)" :key="service.code"
                     class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[20px] font-normal"
                     style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">{{ service.fullName }}
                </div>
                <a-popover placement="bottomLeft">
                  <template #content>
                    <div class="max-w-[204px] block space-y-6">
                      <div v-for="service in classroom.service" :key="service.code"
                           class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[20px] font-normal text-nowrap w-fit inline-block mr-6"
                           style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">
                        {{ service.fullName }}
                      </div>
                    </div>
                  </template>
                  <div v-if="classroom.service.length > 2"
                       class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[20px] font-normal cursor-pointer"
                       style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">...
                  </div>
                </a-popover>
              </div>
              <div class="mt-16 text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `共 ${classroom.courseNum} 门课程` }}
              </div>
            </div>
            <a-divider class="mt-20 mb-16 bg-[#F0F0F0]" style="border-color: #F0F0F0"/>
            <div class="flex justify-between">
              <div v-if="isFree(classroom.price)" class="text-[#F65F55] text-[18px] leading-[26px] font-semibold">免费
              </div>
              <div v-else class="text-[#F65F55] flex items-end">
                <span class="text-[12px] leading-[20px] font-medium mr-2">¥</span>
                <span class="text-[18px] leading-[26px] font-semibold">{{ getIntegerPart(classroom.price) }}</span>
                <span v-if="!getDecimalPart(classroom.price) == 0"
                      class="text-[18px] leading-[26px] font-semibold">.</span>
                <span v-if="!getDecimalPart(classroom.price) == 0"
                      class="text-[18px] leading-[26px] font-semibold">{{ getDecimalPart(classroom.price) }}</span>
              </div>
              <div v-if="goods.show_number_data === 'join'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `${classroom.studentNum} 人加入` }}
              </div>
              <div v-if="goods.show_number_data === 'visitor'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `${classroom.hitNum} 人浏览` }}
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-else class="h-375 flex items-center justify-center">
        <a-empty :image-style="{ width: '184px', height: '152px' }">
          <template #description>
            <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无数据</div>
          </template>
        </a-empty>
      </div>
    </div>
  </div>
</template>

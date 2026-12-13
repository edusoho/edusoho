<script setup>
import {onMounted, ref, watch} from 'vue';
import Api from '../../../../api';
import {formatDate, translateHexToRgb} from '../../../common';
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

const openCourseList = ref([]);
const categories = ref([]);
const displayedCategories = ref([]);
const selectedCategoryId = ref('');

async function getCategories() {
  const res = await Api.category.get('course');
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
    const res = await Api.openCourse.search({
      sort: props.content.data.displayType,
      offset: 0,
      limit: props.content.data.displayNum,
    });
    openCourseList.value = res.data;
  }
});

watch(() => selectedCategoryId.value, async (newVal) => {
  const baseParams = {
    sort: props.content.data.displayType,
    offset: 0,
    limit: props.content.data.displayNum,
  };
  const res = await Api.openCourse.search(newVal === '' ? baseParams : {
    ...baseParams,
    categoryId: newVal
  });
  openCourseList.value = res.data;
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
    const res = await Api.openCourse.search(selectedCategoryId.value === '' ? params : {
      ...params,
      categoryId: selectedCategoryId.value
    });
    openCourseList.value = res.data;
  } else if (newDisplayType === '-recommendedSeq') {
    const params = {
      sort: '-recommendedSeq',
      offset: 0,
      limit: newDisplayNum || '4'
    };
    const res = await Api.openCourse.search(params);
    openCourseList.value = res.data;
  } else if (newDisplayType === 'custom') {
    if (newDisplayData.length > 0) {
      const params = {
        ids: newDisplayData,
        limit: newDisplayNum || '4'
      };
      const res = await Api.openCourse.search(params);
      openCourseList.value = res.data.slice(0, newDisplayNum || '4');
    } else {
      openCourseList.value = [];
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
        <div class="text-[rgba(0,0,0,0.88)] text-[24px] font-medium leading-[32px] min-w-0 max-w-350 truncate">
          {{ content?.data?.name ? content.data.name : '公开课' }}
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
      <div v-if="openCourseList.length > 0" class="grid gap-20 grid-cols-4">
        <div v-for="openCourse in openCourseList" class="flex flex-col rounded-[12px] card cursor-pointer">
          <img class="w-full h-160 rounded-t-[12px]" :src="openCourse.middlePicture" alt="">
          <div class="flex flex-col gap-32 p-16">
            <div class="flex flex-col gap-10">
              <div
                class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[22px] overflow-hidden text-ellipsis line-clamp-2 h-44">
                {{ openCourse.title }}
              </div>
              <div class="h-28">
                <div v-if="Math.floor(Date.now() / 1000) < openCourse.lesson?.startTime"
                     class="flex gap-4 items-center px-8 py-3 w-fit rounded-b-[6px] rounded-r-[6px]"
                     :style="{ backgroundColor: translateHexToRgb(color, 0.10) }">
                  <svg class="text-[--primary-color] shrink-0" :style="{ '--primary-color': color }"
                       xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none">
                    <g clip-path="url(#clip0_1914_12099)">
                      <circle cx="7.99967" cy="8.00016" r="6.66667" stroke="currentColor" stroke-width="1.71429"/>
                      <path d="M7.35254 5.4707V9.13737H10.0192" stroke="currentColor" stroke-width="1.71429"
                            stroke-linecap="round" stroke-linejoin="round"/>
                    </g>
                    <defs>
                      <clipPath id="clip0_1914_12099">
                        <rect width="16" height="16" fill="white"/>
                      </clipPath>
                    </defs>
                  </svg>
                  <div class="text-[--primary-color] text-[14px] font-semibold leading-[22px]"
                       :style="{ '--primary-color': color }">
                    {{ formatDate(openCourse.lesson?.startTime, 'MM月DD日 HH:mm') }}
                  </div>
                </div>
                <div
                  v-else-if="Math.floor(Date.now() / 1000) >= openCourse.lesson?.startTime && Math.floor(Date.now() / 1000) <= openCourse.lesson?.endTime"
                  class="flex gap-4 items-center px-8 py-3 w-fit rounded-b-[6px] rounded-r-[6px] bg-[--primary-color]"
                  :style="{ '--primary-color': color }">
                  <img class="size-16" src="../../../../img/themes/marketing/living.png" alt="">
                  <div class="text-white text-[12px] font-semibold leading-[22px]">正在直播</div>
                </div>
                <div v-else-if="openCourse.lesson?.replayStatus === 'generated'"
                     class="flex gap-4 items-center px-8 py-3 w-fit rounded-b-[6px] rounded-r-[6px] bg-[rgba(0,0,0,0.06)]">
                  <img class="size-16" src="../../../../img/themes/marketing/replay.png" alt="">
                  <div class="text-[rgba(0,0,0,0.65)] text-[12px] font-semibold leading-[22px]">回放</div>
                </div>
              </div>
            </div>
            <div class="flex items-center"
                 :class="{ 'justify-end': openCourse.teachers.length === 0, 'justify-between': openCourse.teachers.length > 0 }">
              <div v-if="openCourse.teachers.length > 0" class="flex gap-6 items-center">
                <a-avatar :src="openCourse.teachers[0].avatar.small" :size="30"/>
                <div class="max-w-160 truncate text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">
                  {{ openCourse.teachers[0].nickname }}
                </div>
              </div>
              <div v-if="goods.show_number_data === 'join'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `${openCourse.studentNum} 人加入` }}
              </div>
              <div v-if="goods.show_number_data === 'visitor'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `${openCourse.hitNum} 人浏览` }}
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-else class="h-347 flex items-center justify-center">
        <a-empty :image-style="{ width: '184px', height: '152px' }">
          <template #description>
            <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无数据</div>
          </template>
        </a-empty>
      </div>
    </div>
  </div>
</template>

<script setup>
import {getDecimalPart, getIntegerPart, isFree} from '../../../common';
import {onMounted, ref, watch} from 'vue';
import Api from '../../../../api';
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

const itemBanKExerciseList = ref([]);
const categories = ref([]);
const displayedCategories = ref([]);
const selectedCategoryId = ref('');

async function getCategories() {
  const res = await Api.category.get('itemBankExercise');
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
    const res = await Api.itemBankExercise.search({
      sort: props.content.data.displayType,
      offset: 0,
      limit: 5,
    });
    itemBanKExerciseList.value = res.data;
  }
});

watch(() => selectedCategoryId.value, async (newVal) => {
  const baseParams = {
    sort: props.content.data.displayType,
    offset: 0,
    limit: 5,
  };
  const res = await Api.itemBankExercise.search(newVal === '' ? baseParams : {
    ...baseParams,
    categoryId: newVal
  });
  itemBanKExerciseList.value = res.data;
});

watch(() => [
  props.content.data.displayType,
  props.content.data.displayData,
], async ([newDisplayType, newDisplayData]) => {
  if (['-createdTime', '-studentNum'].includes(newDisplayType)) {
    const params = {
      sort: newDisplayType || '-createdTime',
      offset: 0,
      limit: 5
    };
    const res = await Api.itemBankExercise.search(selectedCategoryId.value === '' ? params : {
      ...params,
      categoryId: selectedCategoryId.value
    });
    itemBanKExerciseList.value = res.data;
  } else if (newDisplayType === '-recommendedSeq') {
    const params = {
      sort: '-recommendedSeq',
      offset: 0,
      limit: 5
    };
    const res = await Api.itemBankExercise.search(params);
    itemBanKExerciseList.value = res.data;
  } else if (newDisplayType === 'custom') {
    if (newDisplayData.length > 0) {
      const params = {
        ids: newDisplayData,
        limit: 5
      };
      const res = await Api.itemBankExercise.search(params);
      itemBanKExerciseList.value = res.data.slice(0, 5);
    } else {
      itemBanKExerciseList.value = [];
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
    <div class="w-1200 flex flex-col gap-24 py-44">
      <div class="flex justify-between items-center gap-24">
        <div class="text-[rgba(0,0,0,0.88)] text-[24px] font-medium leading-[32px] min-w-0 max-w-350 truncate">
          {{ content?.data?.name ? content.data.name : '题库练习' }}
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
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] leading-[22px] font-normal">更多</div>
          <img class="size-16" src="../../../../img/themes/marketing/gray-right-arrow.svg" alt="">
        </div>
      </div>
      <div v-if="itemBanKExerciseList.length > 0" class="flex">
        <div class="relative cursor-pointer shadow-[0_0_10px_4px_rgba(0,0,0,0.04)] rounded-[12px]">
          <img class="w-498 h-full rounded-[12px]" :src="itemBanKExerciseList[0]?.cover.large" alt="">
          <div
            class="absolute left-0 bottom-0 rounded-b-[12px] flex flex-col gap-4 px-20 py-8 justify-between bg-[rgba(0,0,0,0.30)] w-498 box-border"
            style="backdrop-filter: blur(12px);">
            <div class="truncate text-white font-medium text-[16px] leading-[24px] min-w-0 w-452">
              {{ itemBanKExerciseList[0]?.title }}
            </div>
            <div class="flex justify-between items-center">
              <div v-if="isFree(itemBanKExerciseList[0]?.price)"
                   class="text-white text-[18px] leading-[26px] font-medium">免费
              </div>
              <div v-else class="text-[#F65F55] flex items-end">
                <span class="text-[12px] leading-[20px] font-medium mr-2">¥</span>
                <span class="text-[18px] leading-[26px] font-medium">{{
                    getIntegerPart(itemBanKExerciseList[0]?.price ? itemBanKExerciseList[0]?.price : '0.00')
                  }}</span>
                <span
                  v-if="!getDecimalPart(itemBanKExerciseList[0]?.price ? itemBanKExerciseList[0]?.price : '0.00') == 0"
                  class="text-[18px] leading-[26px] font-medium">.</span>
                <span
                  v-if="!getDecimalPart(itemBanKExerciseList[0]?.pric ? itemBanKExerciseList[0]?.price : '0.00') == 0"
                  class="text-[18px] leading-[26px] font-medium">{{
                    getDecimalPart(itemBanKExerciseList[0]?.price ? itemBanKExerciseList[0]?.price : '0.00')
                  }}</span>
              </div>
              <div class="text-white text-[14px] font-normal leading-[22px] text-nowrap">
                {{ `${itemBanKExerciseList[0]?.studentNum} 人加入` }}
              </div>
            </div>
          </div>
          <div class="absolute top-12 left-12 flex gap-8">
            <img v-if="itemBanKExerciseList[0]?.assessmentTypes.includes('aiPersonality')" class="h-22"
                 src="../../../../img/themes/marketing/personality-test.png" alt="">
            <div v-if="itemBanKExerciseList[0]?.assessmentTypes.includes('random')"
                 class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] font-normal leading-[22px]"
                 style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">随机卷
            </div>
          </div>
        </div>
        <div class="grow ml-24 grid gap-24 grid-cols-2 grid-rows-2">
          <div v-for="itemBankExercise in itemBanKExerciseList.slice(1, 5)"
               class="flex flex-col px-24 py-20 gap-8 rounded-[12px] bg-white hover:bg-[--primary-color] group relative cursor-pointer transition-all duration-500 shadow-[0_0_10px_4px_rgba(0,0,0,0.04)]"
               :style="{ '--primary-color': color }">
            <img class="h-72 absolute top-27 right-0" src="../../../../img/themes/marketing/item-bank-exercise-bg.png"
                 alt="">
            <div class="truncate text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px] group-hover:text-white">
              {{ itemBankExercise.title }}
            </div>
            <div class="flex gap-8 h-22">
              <img v-if="itemBankExercise?.assessmentTypes.includes('aiPersonality')" class="h-22"
                   src="../../../../img/themes/marketing/personality-test.png" alt="">
              <div v-if="itemBankExercise?.assessmentTypes.includes('random')"
                   class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] font-normal leading-[22px]"
                   style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">随机卷
              </div>
            </div>
            <div class="flex justify-between items-center">
              <div v-if="isFree(itemBankExercise?.price)"
                   class="text-[#F65F55] text-[18px] leading-[26px] font-medium group-hover:text-white">免费
              </div>
              <div v-else class="text-[#F65F55] flex items-end">
                <span class="text-[12px] leading-[20px] font-medium mr-2 group-hover:text-white">¥</span>
                <span class="text-[18px] leading-[26px] font-medium group-hover:text-white">{{
                    getIntegerPart(itemBankExercise?.price)
                  }}</span>
                <span v-if="!getDecimalPart(itemBankExercise?.price) == 0"
                      class="text-[18px] leading-[26px] font-medium group-hover:text-white">.</span>
                <span v-if="!getDecimalPart(itemBankExercise?.price) == 0"
                      class="text-[18px] leading-[26px] font-medium group-hover:text-white">{{
                    getDecimalPart(itemBankExercise?.price)
                  }}</span>
              </div>
              <div
                class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px] text-nowrap group-hover:text-white">
                {{ `${itemBankExercise?.studentNum} 人加入` }}
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-else class="h-280 flex items-center justify-center">
        <a-empty :image-style="{ width: '184px', height: '152px' }">
          <template #description>
            <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无数据</div>
          </template>
        </a-empty>
      </div>
    </div>
  </div>
</template>

<script setup>
import {ref, watch} from 'vue';
import Api from '../../../../api';
import Operation from './Operation.vue';

const props = defineProps({
  index: Number,
  selectedIndex: Number,
  content: Object,
  contentLength: Number,
  color: String,
});

const categories = ref([]);
const categoriesDetailPageVisible = ref(false);
let hideTimeout = null;
const selectedCategory = ref();

function showCategoryDetailPage(index) {
  if (hideTimeout) {
    clearTimeout(hideTimeout);
    hideTimeout = null;
  }
  if (categories.value[index]?.children.length > 0) {
    selectedCategory.value = categories.value[index];
    categoriesDetailPageVisible.value = true;
  } else if (index === undefined) {
    categoriesDetailPageVisible.value = true;
  } else {
    categoriesDetailPageVisible.value = false;
  }
}

function hideCategoryDetailPage() {
  if (hideTimeout) {
    clearTimeout(hideTimeout);
  }
  hideTimeout = setTimeout(() => {
    categoriesDetailPageVisible.value = false;
    hideTimeout = null;
  }, 200);
}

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

watch(() => props.content.data.displayType || 'course', async (newType) => {
  categories.value = await Api.category.get(newType);
}, {immediate: true});
</script>

<template>
  <div class="relative h-440 bg-[#EEE]" @click="edit">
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
    <a-carousel autoplay class="bg-[#EEE]">
      <div v-for="item in content.data.content" class="h-440 w-full text-white outline-none">
        <img class="h-full object-cover object-center overflow-hidden max-w-full cursor-pointer" :src="item.uri"
             alt="">
      </div>
      <div v-if="content.data.content.length === 0" class="mt-140">
        <img class="size-160" src="../../../../img/themes/marketing/banner-empty.png" alt="">
      </div>
    </a-carousel>
    <div class="flex justify-center absolute left-0 top-0 w-full">
      <div class="w-1200 relative">
        <div v-if="content.data.displayCategory"
             class="bg-white w-260 h-400 p-8 rounded-[8px] flex flex-col absolute z-[60] left-0 top-20 box-border shadow-[0_4px_20px_0_rgba(0,0,0,0.10)]">
          <div class="p-8 text-[14px] leading-[22px] text-[rgba(0,0,0,0.45)]">
            {{ content.data.displayType === 'course' ? '全部课程' : '全部班级' }}
          </div>
          <div v-if="categories.length > 0" class="flex flex-col h-full overflow-y-scroll no-scrollbar">
            <div v-for="(category, index) in categories" :key="category.id" class="flex flex-col">
              <div class="px-8 py-12 flex flex-col group relative gap-8" @mouseenter="showCategoryDetailPage(index)"
                   @mouseleave="hideCategoryDetailPage">
                <div
                  class="bg-[--primary-color] opacity-5 absolute left-0 top-0 w-full h-full rounded-[6px] hidden group-hover:block"
                  :style="{ '--primary-color': color }"></div>
                <div class="flex justify-between items-center z-10 gap-16"
                     :class="{ 'mb-30': category.children.length === 0 }">
                  <div
                    class="text-[#37393D] text-[14px] leading-[22px] font-medium cursor-pointer truncate group-hover:text-[--primary-color] w-fit"
                    :style="{ '--primary-color': color }">
                    {{ category.name }}
                  </div>
                  <svg class="text-[rgba(0,0,0,0.25)] group-hover:text-[--primary-color] shrink-0"
                       :style="{ '--primary-color': color }" xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                       viewBox="0 0 16 16" fill="none">
                    <path
                      d="M8.78126 8.00004L5.48144 4.70017L6.42425 3.75737L10.6669 8.00004L6.42425 12.2427L5.48145 11.2999L8.78126 8.00004Z"
                      fill="currentColor"/>
                  </svg>
                </div>
                <div v-if="category.children.length > 0"
                     class="gap-16 block truncate whitespace-nowrap max-w-full text-[#919399] z-10">
                  <div v-for="secondLevelItem in category.children" :key="secondLevelItem.id"
                       class="inline text-[#919399] text-[14px] leading-[22px] font-normal flex-shrink-0 max-w-fit mr-16 cursor-pointer"
                  >
                    {{ secondLevelItem.name }}
                  </div>
                </div>
              </div>
              <div v-if="index  < categories.length - 1"
                   class="w-full border-solid border-[#F2F3F5] border border-t-0"></div>
            </div>
          </div>
          <div v-else class="h-full flex items-center justify-center">
            <a-empty :image-style="{ width: '184px', height: '152px' }">
              <template #description>
                <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无分类数据</div>
              </template>
            </a-empty>
          </div>
        </div>
        <transition>
          <div v-if="categoriesDetailPageVisible"
               class="transition-all duration-200 ease-in-out bg-white w-494 h-400 p-8 box-border rounded-[8px] flex flex-col absolute z-[60] left-264 top-20 px-24 py-18 gap-16 overflow-y-scroll no-scrollbar shadow-[2px_10px_20px_0_rgba(0,0,0,0.15)]"
               @mouseenter="showCategoryDetailPage(undefined)" @mouseleave="hideCategoryDetailPage">
            <div
              class="text-[#1D2129] text-[16px] leading-[24px] truncate font-medium hover:text-[--primary-color] cursor-pointer w-fit max-w-446"
            >
              {{ selectedCategory.name }}
            </div>
            <div class="flex flex-col gap-16">
              <div v-for="secondLevelItem in selectedCategory.children" :key="secondLevelItem.id"
                   class="flex flex-col gap-8">
                <div
                  class="text-[#1D2129] text-[14px] leading-[22px] font-medium hover:text-[--primary-color] cursor-pointer w-fit"
                  :style="{ '--primary-color': color }">{{ secondLevelItem.name }}
                </div>
                <div class="block">
                  <span v-for="thirdLevelItem in secondLevelItem.children"
                        class="text-[#4E5969] text-[14px] leading-[24px] font-normal hover:text-[--primary-color] cursor-pointer hover:font-medium mr-24"
                        :style="{ '--primary-color': color }">{{ thirdLevelItem.name }}</span>
                </div>
              </div>
            </div>
          </div>
        </transition>
      </div>
    </div>
  </div>
</template>

<style scoped lang="less">
:deep(.slick-slide) {
  display: flex !important;
  justify-content: center !important;
  align-items: center !important;
}
</style>

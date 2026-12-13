<script setup>
import Operation from './Operation.vue';
import {isObjectArray, isStringArray} from '../index.js';
import {ref, watch} from 'vue';
import Api from '../../../../api';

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

const articleList = ref([]);

async function onSearch(params) {
  const {data} = await Api.article.search(params);
  articleList.value = data;
}

const getFullYear = (dataString) => {
  const date = new Date(dataString);
  return date.getFullYear();
};

const getMonth = (dataString) => {
  const date = new Date(dataString);
  const month = date.getMonth() + 1;
  if (month < 10) {
    return '0' + month;
  }
  return month;
};

const getDate = (dataString) => {
  const date = new Date(dataString);
  const day = date.getDate();
  if (day < 10) {
    return '0' + day;
  }
  return day;
};

watch(() => [
  props.content.data.categories,
  props.content.data.displayNum,
  props.content.data.displayType,
], ([newCategories, newDisplayNum, newDisplayType]) => {
  let categoryIds = [];
  if (isStringArray(newCategories)) {
    categoryIds = newCategories;
  } else if (isObjectArray(newCategories)) {
    categoryIds = newCategories.map(item => item.value);
  } else {
    categoryIds = [];
  }
  const params = {
    categoryIds: categoryIds.length > 0 ? categoryIds.join(',') : null,
    start: 0,
    limit: newDisplayNum
  };
  if (newDisplayType === 'published') {
    Object.assign(params, {
      sort: 'published'
    });
  } else if (newDisplayType === 'sticky') {
    Object.assign(params, {
      sticky: '1'
    });
  } else if (newDisplayType === 'featured') {
    Object.assign(params, {
      featured: '1'
    });
  } else if (newDisplayType === 'promoted') {
    Object.assign(params, {
      promoted: '1'
    });
  }
  onSearch((params));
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
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[24px] leading-[32px] font-medium min-w-0 max-w-350 truncate">
          {{ content.data.name ? content.data.name : '资讯' }}
        </div>
        <div class="flex items-center gap-4 cursor-pointer">
          <div class="text-[rgba(0,0,0,0.65))] text-[14px] leading-[22px] font-normal text-nowrap">更多</div>
          <img class="size-16" src="../../../../img/themes/marketing/gray-right-arrow.svg" alt="">
        </div>
      </div>
      <div v-if="articleList.length > 0">
        <div class="grid grid-cols-2 gap-x-48 gap-y-0">
          <div v-for="(article, index) in articleList" class="flex flex-col">
            <div class="flex justify-between items-center">
              <div class="w-66 h-82 bg-[#F5F5F5] rounded-t-[12px] rounded-l-[12px] flex justify-center items-center">
                <div class="flex flex-col justify-center items-center">
                  <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-semibold leading-[24px] w-fit">
                    {{ `${getMonth(article.publishedTime)}.${getDate(article.publishedTime)}` }}
                  </div>
                  <a-divider class="w-16 min-w-0 my-6 mx-12"/>
                  <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-medium leading-[22px] w-fit">
                    {{ getFullYear(article.publishedTime) }}
                  </div>
                </div>
              </div>
              <div class="flex flex-col justify-between h-full">
                <div
                  class="w-354 h-48 text-[rgba(0,0,0,0.88)] text-[16px] font-normal leading-[24px] overflow-hidden text-ellipsis line-clamp-2 break-words">
                  {{ article.title }}
                </div>
                <div class="w-354 text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[24px] truncate">
                  {{ article.categoryName }}
                </div>
              </div>
              <div class="w-120 h-68 bg-white rounded-[10px] flex justify-center items-center">
                <img v-if="article.thumb !== ''" class="w-full rounded-[6px]" :src="article.thumb" alt="">
              </div>
            </div>
            <a-divider v-if="index < (articleList.length - 2)" class="my-20 ml-76 w-500 min-w-0"/>
          </div>
        </div>
      </div>
      <div v-else class="flex justify-center items-center h-375">
        <a-empty :image-style="{ width: '184px', height: '152px' }">
          <template #description>
            <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无数据</div>
          </template>
        </a-empty>
      </div>

    </div>
  </div>
</template>

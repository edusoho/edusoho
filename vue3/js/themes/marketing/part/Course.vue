<script setup>
import {
  getDecimalPart,
  getIntegerPart,
  isFree,
} from '../../../common';
import {onMounted, onUnmounted, ref, watch} from 'vue';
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
  await Promise.all([
    getVideoQualityLabelSetting(),
    getCategories(),
  ]);
  displayedCategories.value = initDisplayedCategories(props.content.data.categories, categories.value);
  if (['-createdTime', '-studentNum'].includes(props.content.data.displayType)
    && props.content.data.displayCategory
    && displayedCategories.value.length > 0) {
    selectedCategoryId.value = displayedCategories.value[0].value;
  }
});

const courseSetList = ref([]);
const videoQualityLabelEnabled = ref(1);
const categories = ref([]);
const displayedCategories = ref([]);
const selectedCategoryId = ref('');

async function getCategories() {
  const res = await Api.category.get('course');
  categories.value = flattenCategories(res);
}

async function getVideoQualityLabelSetting() {
  try {
    const res = await Api.setting.get('course');
    videoQualityLabelEnabled.value = Number(res.video_quality_label_enabled ?? 1);
  } catch (error) {
    videoQualityLabelEnabled.value = 1;
  }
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
    const res = await Api.courseSet.search({
      sort: props.content.data.displayType,
      offset: 0,
      limit: props.content.data.displayNum,
    });
    clearAllCountdowns();
    courseSetList.value = res.data;
    startAllCountdowns();
  }
});

watch(() => selectedCategoryId.value, async (newVal) => {
  const baseParams = {
    sort: props.content.data.displayType,
    offset: 0,
    limit: props.content.data.displayNum,
  };
  const res = await Api.courseSet.search(newVal === '' ? baseParams : {...baseParams, categoryId: newVal});
  clearAllCountdowns();
  courseSetList.value = res.data;
  startAllCountdowns();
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
    const res = await Api.courseSet.search(selectedCategoryId.value === '' ? params : {
      ...params,
      categoryId: selectedCategoryId.value
    });
    clearAllCountdowns();
    courseSetList.value = res.data;
    startAllCountdowns();
  } else if (newDisplayType === '-recommendedSeq') {
    const params = {
      sort: '-recommendedSeq',
      offset: 0,
      limit: newDisplayNum || '4'
    };
    const res = await Api.courseSet.search(params);
    clearAllCountdowns();
    courseSetList.value = res.data;
    startAllCountdowns();
  } else if (newDisplayType === 'custom') {
    if (newDisplayData.length > 0) {
      const params = {
        ids: newDisplayData,
        limit: newDisplayNum || '4'
      };
      const res = await Api.courseSet.search(params);
      clearAllCountdowns();
      courseSetList.value = res.data.slice(0, newDisplayNum || '4');
      startAllCountdowns();
    } else {
      courseSetList.value = [];
    }
  }
}, {immediate: true});

const countdownTimers = ref(new Map());

function calculateCountdown(courseSet) {
  const endTimestamp = parseInt(courseSet.discountEndtime);

  const now = Math.floor(Date.now() / 1000);
  const diff = endTimestamp - now;

  if (diff <= 0) {
    return {
      days: '0',
      hours: '00',
      minutes: '00',
      seconds: '00',
      expired: true
    };
  }

  const days = Math.floor(diff / (24 * 60 * 60));
  const hours = Math.floor((diff % (24 * 60 * 60)) / (60 * 60));
  const minutes = Math.floor((diff % (60 * 60)) / 60);
  const seconds = Math.floor(diff % 60);

  const formatNumber = (num) => num.toString().padStart(2, '0');

  return {
    days: days.toString(),
    hours: formatNumber(hours),
    minutes: formatNumber(minutes),
    seconds: formatNumber(seconds),
    expired: false
  };
}

function startCountdownForCourse(courseSetId, courseSet) {
  if (countdownTimers.value.has(courseSetId)) {
    clearInterval(countdownTimers.value.get(courseSetId));
  }

  courseSet.countdown = calculateCountdown(courseSet);

  const timer = setInterval(() => {
    const courseSetIndex = courseSetList.value.findIndex(item => item.id === courseSetId);
    if (courseSetIndex !== -1) {
      courseSetList.value[courseSetIndex].countdown = calculateCountdown(courseSetList.value[courseSetIndex]);

      if (courseSetList.value[courseSetIndex].countdown.expired) {
        clearInterval(timer);
        countdownTimers.value.delete(courseSetId);
      }
    } else {
      clearInterval(timer);
      countdownTimers.value.delete(courseSetId);
    }
  }, 1000);

  countdownTimers.value.set(courseSetId, timer);
}

function startAllCountdowns() {
  courseSetList.value.forEach(courseSet => {
    if (Number(courseSet.discount) < 10) {
      startCountdownForCourse(courseSet.id, courseSet);
    }
  });
}

function clearAllCountdowns() {
  countdownTimers.value.forEach(timer => {
    clearInterval(timer);
  });
  countdownTimers.value.clear();
}

onUnmounted(() => {
  clearAllCountdowns();
});
</script>

<template>
  <div class="flex justify-center bg-[#FAFAFA] relative" @click="edit">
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
    <div class="w-1200 my-44 flex flex-col gap-24 box-border">
      <div class="flex justify-between items-center gap-24">
        <div class="text-[rgba(0,0,0,0.88)] text-[24px] font-medium leading-[32px] text-nowrap min-w-0 max-w-350 truncate">
          {{ content?.data?.name ? content.data.name : '课程' }}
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
      <div v-if="courseSetList.length > 0" class="grid gap-20 grid-cols-4">
        <div v-for="courseSet in courseSetList" :key="courseSet.id"
             class="rounded-[12px] flex flex-col bg-white relative cursor-pointer card">
          <div v-if="courseSet.course.vipLevelId && courseSet.course.vipLevelId > 0"
               class="flex items-center rounded-[999px] px-4 bg-[rgba(0,0,0,0.60)] gap-4 absolute right-8 top-8"
               style="backdrop-filter: blur(6px);">
            <img class="size-12" src="../../../../img/themes/marketing/vip-free.png" alt="">
            <div class="text-white text-[12px] leading-[20px] font-medium">会员免费</div>
          </div>
          <div v-if="courseSet.course.tryLookLength != 0 && courseSet.course.vipLevelId == 0"
               class="flex items-center rounded-[999px] px-4 bg-[rgba(0,0,0,0.60)] gap-4 absolute right-8 top-8"
               style="backdrop-filter: blur(6px);">
            <img class="size-12" src="../../../../img/themes/marketing/try-look-icon.png" alt="">
            <div class="text-white text-[12px] leading-[20px] font-medium">试看</div>
          </div>
          <div class="flex gap-4 absolute left-8 top-8">
            <div v-if="courseSet.course.type === 'live'"
                 class="text-white text-[12px] leading-[20px] font-medium rounded-[4px] px-4 bg-[rgba(0,0,0,0.60)]"
                 style="backdrop-filter: blur(6px);">直播课
            </div>
            <div v-if="videoQualityLabelEnabled !== 0 && courseSet.course.videoMaxLevel === '4k'"
                 class="text-white text-[12px] leading-[20px] font-medium rounded-[4px] px-4 bg-[rgba(0,0,0,0.60)]"
                 style="backdrop-filter: blur(6px);">4k 臻享
            </div>
            <div v-if="videoQualityLabelEnabled !== 0 && courseSet.course.videoMaxLevel === '2k'"
                 class="text-white text-[12px] leading-[20px] font-medium rounded-[4px] px-4 bg-[rgba(0,0,0,0.60)]"
                 style="backdrop-filter: blur(6px);">2K 优享
            </div>
          </div>
          <div v-if="Number(courseSet.discount) < 10" class="absolute top-124 left-0 px-12 py-8 text-white flex justify-between w-full items-center" style="background: linear-gradient(270deg, #FF9F5D 0%, #FF2C0B 100%);">
            <img class="absolute bottom-0 left-0 h-26" src="~/vue3/img/themes/marketing/course-discount-bg.png" alt="">
            <div class="text-white text-[12px] leading-[20px] font-semibold">限时 {{ courseSet.discount }} 折</div>
            <div class="flex gap-4 items-center">
              <span class="w-20 h-20 text-center rounded-[2px] bg-[rgba(255,255,255,0.25)] backdrop-blur-lg text-[12px] leading-[20px]">{{ courseSet.countdown.days }}</span>
              <span class="text-white text-[12px] font-medium leading-[18px] tracking-wide">天</span>
              <span class="w-20 h-20 text-center rounded-[2px] bg-[rgba(255,255,255,0.25)] backdrop-blur-lg text-[12px] leading-[20px]">{{ courseSet.countdown.hours }}</span>
              <span class="text-white text-[12px] font-medium leading-[18px] tracking-wide">:</span>
              <span class="w-20 h-20 text-center rounded-[2px] bg-[rgba(255,255,255,0.25)] backdrop-blur-lg text-[12px] leading-[20px]">{{ courseSet.countdown.minutes }}</span>
              <span class="text-white text-[12px] font-medium leading-[18px] tracking-wide">:</span>
              <span class="w-20 h-20 text-center rounded-[2px] bg-[rgba(255,255,255,0.25)] backdrop-blur-lg text-[12px] leading-[20px]">{{ courseSet.countdown.seconds }}</span>
            </div>
          </div>
          <img class="w-full rounded-t-[12px] h-160" :src="courseSet.cover.middle" alt="">
          <div class="flex flex-col p-12">
            <div class="flex gap-8">
              <img v-if="courseSet.course.agentEnable == 1"
                   class="h-22 mt-3 rounded-[999px]"
                   style="box-shadow: 0 4px 12px 0 rgba(52, 130, 255, 0.20), 0.5px 0 4px 0 #FFF inset, -0.5px 0 4px 0 #FFF inset, 0 -0.5px 4px 0 #FFF inset, 0 0.5px 4px 0 #FFF inset; background: linear-gradient(120deg, #9832FF 15.35%, #323CFF 53.77%, #32C8FF 92.92%);"
                   src="../../../../img/themes/marketing/ai-company.png"
                   alt=""
              >
              <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium break-words"
                   :class="{ 'overflow-hidden text-ellipsis line-clamp-2 h-56 leading-[28px]': courseSet.course.services.length === 0, 'truncate mb-10 leading-[24px]': courseSet.course.services.length > 0 }">
                {{ courseSet.title }}
              </div>
            </div>
            <div v-if="courseSet.course.services.length > 0" class="flex gap-6">
              <div v-for="service in courseSet.course.services.slice(0, 2)" :key="service.code"
                   class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[22px] font-normal"
                   style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">
                <span v-if="service === 'homeworkReview'">24小时作业批阅</span>
                <span v-if="service === 'testpaperReview'">24小时阅卷点评</span>
                <span v-if="service === 'teacherAnswer'">提问必答</span>
                <span v-if="service === 'liveAnswer'">一对一在线答疑</span>
              </div>
              <a-popover placement="bottomLeft">
                <template #content>
                  <div class="max-w-[204px] block space-y-6">
                    <div v-for="service in courseSet.course.services"
                         class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[20px] font-normal text-nowrap w-fit inline-block mr-6"
                         style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">
                      <span v-if="service === 'homeworkReview'">24小时作业批阅</span>
                      <span v-if="service === 'testpaperReview'">24小时阅卷点评</span>
                      <span v-if="service === 'teacherAnswer'">提问必答</span>
                      <span v-if="service === 'liveAnswer'">一对一在线答疑</span>
                    </div>
                  </div>
                </template>
                <div v-if="courseSet.course.services.length > 2"
                     class="px-4 rounded-[4px] text-[#8C5A1C] text-[12px] leading-[20px] font-normal cursor-pointer"
                     style="background: linear-gradient(91deg, #FDF4E0 6.62%, #FDF4E1 98.04%);">...
                </div>
              </a-popover>
            </div>
            <div class="mt-16 flex items-center"
                 :class="{ 'justify-end': courseSet.teachers.length === 0, 'justify-between': courseSet.teachers.length > 0 }">
              <div v-if="courseSet.teachers.length > 0" class="flex gap-6 items-center">
                <a-avatar :src="courseSet.teachers[0].avatar.small" :size="30"/>
                <div class="max-w-160 truncate text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">
                  {{ courseSet.teachers[0].nickname }}
                </div>
              </div>
              <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">{{
                  `${courseSet.course.taskNum} 课时`
                }}
              </div>
            </div>
            <a-divider class="mt-20 mb-16 bg-[#F0F0F0]" style="border-color: #F0F0F0"/>
            <div class="flex justify-between">
              <div v-if="isFree(courseSet.course.price)" class="text-[#F65F55] text-[18px] leading-[26px] font-semibold">免费
              </div>
              <div v-else class="text-[#F65F55] flex items-end">
                <span class="text-[12px] leading-[20px] font-medium mr-2">¥</span>
                <span class="text-[18px] leading-[26px] font-semibold">{{ getIntegerPart(courseSet.course.price) }}</span>
                <span v-if="!getDecimalPart(courseSet.course.price) == 0"
                      class="text-[18px] leading-[26px] font-semibold">.</span>
                <span v-if="!getDecimalPart(courseSet.course.price) == 0"
                      class="text-[18px] leading-[26px] font-semibold">{{ getDecimalPart(courseSet.course.price) }}</span>
              </div>
              <div v-if="goods.show_number_data === 'join'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">
                {{ `${courseSet.course.studentNum} 人加入` }}
              </div>
              <div v-if="goods.show_number_data === 'visitor'"
                   class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">{{
                  `${courseSet.course.hitNum} 人浏览`
                }}
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-else class="h-342 flex items-center justify-center">
        <a-empty :image-style="{ width: '184px', height: '152px' }">
          <template #description>
            <div class="text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.45)]">暂无数据</div>
          </template>
        </a-empty>
      </div>
    </div>
  </div>
</template>

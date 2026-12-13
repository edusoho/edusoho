<script setup>
import Operation from './Operation.vue';
import {nextTick, ref, watch} from 'vue';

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

const currentIndex = ref(0);
const displayStartIndex = ref(0);
const displayEndIndex = ref(0);
const teacherPerPage = 6;
const interval = 4000;
const autoPlayTimer = ref();

function switchTeacher(teacherIndex) {
  currentIndex.value = teacherIndex;
  changeDisplayIndex();
}

function onMouseenter(teacherIndex) {
  stopTeacherCarousel();
  switchTeacher(teacherIndex);
}

function onMouseleave() {
  startTeacherCarousel();
}

function nextTeacher() {
  stopTeacherCarousel();
  startTeacherCarousel();

  const teacherCount = props.content.data.content.length;
  currentIndex.value = (currentIndex.value + 1) % teacherCount;
  changeDisplayIndex();
}

function prevTeacher() {
  stopTeacherCarousel();
  startTeacherCarousel();

  const teacherCount = props.content.data.content.length;
  currentIndex.value = (currentIndex.value - 1 + teacherCount) % teacherCount;
  changeDisplayIndex();
}

function changeDisplayIndex() {
  const currentPageIndex = Math.floor(currentIndex.value / teacherPerPage);
  const teacherCount = props.content.data.content.length;
  displayStartIndex.value = currentPageIndex * teacherPerPage;
  displayEndIndex.value = Math.min(teacherCount, displayStartIndex.value + teacherPerPage - 1);
}

function startTeacherCarousel() {
  stopTeacherCarousel();

  autoPlayTimer.value = setInterval(() => {
    nextTeacher();
  }, interval);
}

function stopTeacherCarousel() {
  if (!autoPlayTimer.value) return;

  clearTimeout(autoPlayTimer.value);
  autoPlayTimer.value = null;
}

watch(() => props.content.data.content.length, (newTeacherCount) => {
  if (newTeacherCount === 0 || newTeacherCount === 1) {
    return;
  }
  nextTick(() => {
    currentIndex.value = 0;
    displayStartIndex.value = 0;
    displayEndIndex.value = Math.min(newTeacherCount, displayStartIndex.value + teacherPerPage - 1);
    startTeacherCarousel();
  });
}, {immediate: true});
</script>

<template>
  <div class="flex justify-center bg-[#002633] relative" @click="edit">
    <img class="w-full h-582 absolute top-0 left-0 z-0" src="../../../../img/themes/marketing/teacher-bg.png" alt="">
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
    <div class="w-1200 my-48 flex flex-col gap-24 box-border relative z-10">
      <div class="flex justify-between items-center">
        <div class="text-white text-[24px] leading-[32px] font-medium min-w-0 max-w-350 truncate">{{
            content.data.name ? content.data.name : '名师'
          }}
        </div>
        <div class="flex items-center gap-4 cursor-pointer">
          <div class="text-white text-[14px] leading-[22px] font-normal text-nowrap">更多</div>
          <img class="size-16" src="../../../../img/themes/marketing/white-right-arrow.svg" alt="">
        </div>
      </div>
      <div
        class="w-full h-430 rounded-[25px] px-42 py-40 flex justify-between items-center bg-[--primary-color] relative"
        :style="{ '--primary-color': color }"
      >
        <img class="w-full h-full absolute top-0 left-0" src="../../../../img/themes/marketing/teacher-bg-decorate.png" alt="">
        <div
          class="size-350 flex rounded-[20px] bg-[#F0F0F0] justify-center items-center shadow-[0_20px_44px_0_rgba(0,77,67,0.24)] cursor-pointer ">
          <img v-if="content.data.content[currentIndex].avatar === ''" class="size-242"
               src="../../../../img/themes/marketing/teacher-empty-avatar.png" alt="">
          <img v-else class="w-full h-full rounded-[20px]" :src="content.data.content[currentIndex].avatar" alt="">
        </div>
        <div class="flex flex-col justify-between h-310 w-716 relative z-10">
          <div class="flex flex-col">
            <div class="mb-12 text-white font-semibold text-[32px] leading-[40px] cursor-pointer">
              {{
                content.data.content[currentIndex].userName === '' ? '姓名' : content.data.content[currentIndex].userName
              }}
            </div>
            <div class="mb-20 pl-8 pr-12 py-4 flex gap-6 rounded-[999px] bg-[#FDF4E1] w-fit">
              <img class="size-22" src="../../../../img/themes/marketing/teacher-title-icon.png" alt="">
              <div class="text-[#B16406] text-[14px] font-normal leading-[22px]">
                {{
                  content.data.content[currentIndex].title === '' ? '头衔' : content.data.content[currentIndex].title
                }}
              </div>
            </div>
            <div class="text-white text-[14px] font-normal leading-[24px]">
              {{
                content.data.content[currentIndex].introduce === '' ? '自我介绍' : content.data.content[currentIndex].introduce
              }}
            </div>
          </div>
          <div class="flex gap-20">
            <div
              v-if="content.data.content.length >= 6"
              class="flex justify-center items-center h-80 w-38 rounded-[8px] bg-[rgba(0,0,0,0.15)] cursor-pointer hover:bg-[rgba(0,0,0,0.25)]"
              @click="prevTeacher"
            >
              <img src="../../../../img/themes/marketing/teacher-white-left-arrow.svg" alt="">
            </div>
            <div
              v-for="(teacher, index) in content.data.content"
              :key="index"
              class="size-80 bg-[#F0F0F0] justify-center items-center shadow-[0_12px_32px_rgba(0,0,0,0.20)] border border-solid rounded-[8px] border-white"
              :class="{
                'opacity-100': index === currentIndex,
                'opacity-70': index !== currentIndex,
                'tw-hidden': index < displayStartIndex || index > displayEndIndex,
                'flex': index >= displayStartIndex && index <= displayEndIndex
              }"
              @mouseenter="onMouseenter(index)"
              @mouseleave="onMouseleave"
            >
              <img v-if="teacher.avatar === ''" class="size-50"
                   src="../../../../img/themes/marketing/teacher-empty-avatar.png" alt="">
              <img v-else class="w-full h-full rounded-[8px]" :src="teacher.avatar" alt="">
            </div>
            <div
              v-if="content.data.content.length >= 6"
              class="flex justify-center items-center h-80 w-38 rounded-[8px] bg-[rgba(0,0,0,0.15)] cursor-pointer hover:bg-[rgba(0,0,0,0.25)]"
              @click="nextTeacher"
            >
              <img src="../../../../img/themes/marketing/teacher-white-right-arrow.svg" alt="">
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

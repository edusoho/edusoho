<script setup>
import {
  RightOutlined,
} from '@ant-design/icons-vue';
import Operation from './Operation.vue';

const props = defineProps({
  index: Number,
  selectedIndex: Number,
  content: Object,
  contentLength: Number,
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
</script>

<template>
  <div class="flex justify-center bg-white relative" @click="edit">
    <div v-if="index === selectedIndex">
      <div
        class="absolute top-0 left-0 w-full h-full border-2 border-dashed border-[#165DFF] z-50 bg-[#165DFF]/10"></div>
      <Operation
        :index="index"
        :content="content"
        :content-length="contentLength"
        @up="up"
        @down="down"
        @remove="remove"/>
    </div>
    <div class="w-full md:w-1200 flex flex-col gap-24 py-24 md:py-44 px-16 md:px-0">
      <div class="text-[rgba(0,0,0,0.88)] text-[18px] md:text-[24px] font-medium leading-[26px] md:leading-[32px] min-w-0 max-w-350 truncate">
        {{ content.data.name ? content.data.name : '会员中心' }}
      </div>
      <div
        class="py-46 rounded-[12px] flex flex-col md:flex-row md:justify-between items-center relative gap-24 md:gap-0 px-26 md:px-46"
        :class="{ 'golden-background': content.data.color === '#EEBA59', 'red-background': content.data.color === '#FF3B3B' }">
        <img class="hidden md:block w-1200 absolute left-0 top-0" src="../../../../img/themes/marketing/vip-bg.png"
             alt="">
        <div class="flex flex-col justify-center md:justify-start gap-4 md:gap-8 z-10">
          <div class="flex gap-4 md:gap-8 items-center">
            <img v-if="content.data.color === '#EEBA59'" class="size-40"
                 src="../../../../img/themes/marketing/vip-golden-icon.svg" alt="">
            <img v-if="content.data.color === '#FF3B3B'" class="size-40"
                 src="../../../../img/themes/marketing/vip-red-icon.svg" alt="">
            <div class="text-[20px] md:text-[28px] font-bold leading-[28px] md:leading-[36px]"
                 :class="{ 'text-[rgba(0,0,0,0.88)]': content.data.color === '#EEBA59', 'text-white': content.data.color === '#FF3B3B' }">
              会员中心
            </div>
          </div>
          <div class="text-[14px] font-normal leading-[22px]"
               :class="{ 'text-[rgba(0,0,0,0.65)]': content.data.color === '#EEBA59', 'text-[rgba(255,255,255,0.85)]': content.data.color === '#FF3B3B' }">
            加入会员，解锁专属权益
          </div>
        </div>
        <div class="flex flex-col md:flex-row gap-24 z-10 w-full md:w-fit">
          <div class="flex w-full md:w-292 h-120 justify-center items-center bg-white rounded-[8px] relative">
            <div class="flex items-center gap-20">
              <img v-if="content.data.color === '#EEBA59'" class="size-70"
                   src="../../../../img/themes/marketing/vip-golden-course-icon.png" alt="">
              <img v-if="content.data.color === '#FF3B3B'" class="size-70"
                   src="../../../../img/themes/marketing/vip-red-course-icon.png" alt="">
              <div class="flex flex-col gap-8">
                <div class="text-[18px] font-medium leading-[22px]"
                     :class="{ 'text-[rgba(0,0,0,0.88)]': content.data.color === '#EEBA59', 'text-[#B41B1B]': content.data.color === '#FF3B3B' }">
                  更多课程
                </div>
                <div class="text-[14px] font-normal leading-[22px]"
                     :class="{ 'text-[rgba(0,0,0,0.65)]': content.data.color === '#EEBA59', 'text-[rgba(123,0,0,0.60)]': content.data.color === '#FF3B3B' }">
                  解锁会员专属课程
                </div>
              </div>
            </div>
            <div
              class="absolute right-0 top-0 rounded-bl-[8px] rounded-tr-[8px] px-6 py-2 text-white text-[12px] leading-[20px] font-medium"
              :class="{ 'bg-[#444143]': content.data.color === '#EEBA59', 'bg-[#A72729]': content.data.color === '#FF3B3B' }">
              会员专属
            </div>
          </div>
          <div class="flex w-full md:w-292 h-120 justify-center items-center bg-white rounded-[8px] relative">
            <div class="flex items-center gap-20">
              <img v-if="content.data.color === '#EEBA59'" class="size-70"
                   src="../../../../img/themes/marketing/vip-golden-classroom-icon.png" alt="">
              <img v-if="content.data.color === '#FF3B3B'" class="size-70"
                   src="../../../../img/themes/marketing/vip-red-classroom-icon.png" alt="">
              <div class="flex flex-col gap-8">
                <div class="text-[18px] font-medium leading-[22px]"
                     :class="{ 'text-[rgba(0,0,0,0.88)]': content.data.color === '#EEBA59', 'text-[#B41B1B]': content.data.color === '#FF3B3B' }">
                  全新班级
                </div>
                <div class="text-[14px] font-normal leading-[22px]"
                     :class="{ 'text-[rgba(0,0,0,0.65)]': content.data.color === '#EEBA59', 'text-[rgba(123,0,0,0.60)]': content.data.color === '#FF3B3B' }">
                  解锁会员专属班级
                </div>
              </div>
            </div>
            <div
              class="absolute right-0 top-0 rounded-bl-[8px] rounded-tr-[8px] bg-[#444143] px-6 py-2 text-white text-[12px] leading-[20px] font-medium">
              会员专属
            </div>
          </div>
        </div>
        <div
          class="flex gap-4 items-center px-20 py-10 w-fit rounded-[999px] border border-white border-solid cursor-pointer z-10"
          :class="{ 'golden-button-background': content.data.color === '#EEBA59', 'red-button-background': content.data.color === '#FF3B3B' }"
        >
          <div class="text-[14px] leading-[22px] font-medium"
               :class="{ 'text-white': content.data.color === '#EEBA59', 'text-[#B41B1B]': content.data.color === '#FF3B3B' }">
            立即成为会员
          </div>
          <RightOutlined class="size-10"
                         :class="{ 'text-white': content.data.color === '#EEBA59', 'text-[#B41B1B]': content.data.color === '#FF3B3B' }"/>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped lang="less">
.golden-background {
  background: linear-gradient(108deg, #FEE4B6 9.5%, #FDCD79 51.4%, #F8D48C 80.26%);
  box-shadow: 16px 0 18px 0 rgba(255, 255, 255, 0.25) inset, -16px 0 18px 0 rgba(255, 255, 255, 0.25) inset, 0 -16px 18px 0 rgba(255, 255, 255, 0.25) inset, 0 16px 18px 0 rgba(255, 255, 255, 0.25) inset;
}

.red-background {
  background: linear-gradient(108deg, #FA5555 9.5%, #FA7B7B 51.4%, #FF3B3B 80.26%);
  box-shadow: 16px 0 18px 0 rgba(255, 255, 255, 0.25) inset, -16px 0 18px 0 rgba(255, 255, 255, 0.25) inset, 0 -16px 18px 0 rgba(255, 255, 255, 0.25) inset, 0 16px 18px 0 rgba(255, 255, 255, 0.25) inset;
}

.golden-button-background {
  background: linear-gradient(273deg, #444143 10.03%, rgba(68, 65, 67, 0.66) 98.96%);
}

.red-button-background {
  background: linear-gradient(273deg, #FFF 10.03%, rgba(255, 255, 255, 0.66) 98.96%);
}
</style>

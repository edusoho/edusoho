<script setup>
import Operation from './Operation.vue';

const props = defineProps({
  index: Number,
  selectedIndex: Number | null,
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
  <div class="flex justify-center bg-white relative border-[#F2F3F5] border-b border-t-0 border-x-0 border-solid"
       @click="edit">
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
    <div class="w-1200 flex justify-between items-center py-12 gap-24">
      <div class="flex items-center max-w-full min-w-0">
        <img v-if="content.data.logo === ''" class="h-48" src="../../../../img/themes/marketing/logo.jpg" alt="">
        <img v-else class="h-48" :src="content.data.logo" alt="">
        <a-divider v-if="content.data.slogan !== ''" type="vertical" class="mr-16 ml-16"/>
        <div class="truncate text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">{{
            content.data.slogan
          }}
        </div>
      </div>
      <div class="rounded-[6px] h-36 bg-[#F2F2F2] min-w-400"></div>
    </div>
  </div>
</template>

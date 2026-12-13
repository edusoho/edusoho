<script setup>
import {
  PlusOutlined,
} from '@ant-design/icons-vue';
import {ref} from 'vue';

const isDragover = ref(false);
function dragover() {
  isDragover.value = true;
}
function dragleave() {
  isDragover.value = false;
}
</script>

<template>
  <div class="flex justify-center py-20 gap-4 items-center"
       :class="{ 'bg-[#DCF5DE]': isDragover, 'bg-[#E6F1FF]': !isDragover }"
       @dragover="dragover"
       @dragleave="dragleave"
  >
    <PlusOutlined :class="{ 'text-[#00B42A]': isDragover, 'text-[#165DFF]': !isDragover }"/>
    <div class="text-[14px] leading-[22px] font-normal"
         :class="{ 'text-[#00B42A]': isDragover, 'text-[#165DFF]': !isDragover }">组件放置区域
    </div>
  </div>
</template>

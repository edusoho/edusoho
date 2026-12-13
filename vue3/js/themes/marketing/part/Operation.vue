<script setup>
const props = defineProps({
  index: Number,
  content: Object,
  contentLength: Number,
});

const emit = defineEmits(['up', 'down', 'remove']);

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
  <div class="absolute -bottom-64 left-1/2 z-50" style="transform: translateX(-50%);">
    <div v-if="!['globalNavigation', 'footer'].includes(content.type)"
         class="p-16 shadow-[0_4px_40px_0_rgba(0,0,0,0.11)] flex items-center rounded-b-[12px] bg-white">
      <a-tooltip placement="top">
        <template #title>上移</template>
        <img v-if="index !== 1" class="size-32 p-4 cursor-pointer rounded-[6px] hover:bg-[rgba(0,0,0,0.06)]"
             src="../../../../img/themes/marketing/up.png" alt="" @click="up">
      </a-tooltip>
      <a-divider v-if="index !== 1" type="vertical" class="mx-12"/>
      <a-tooltip placement="top">
        <template #title>下移</template>
        <img v-if="index !== contentLength - 1"
             class="size-32 p-4 cursor-pointer rounded-[6px] hover:bg-[rgba(0,0,0,0.06)]"
             src="../../../../img/themes/marketing/down.png" alt="" @click="down">
      </a-tooltip>
      <a-divider v-if="index !== contentLength - 1" type="vertical" class="mx-12"/>
      <a-popconfirm
        placement="bottom"
        title="确认删除？"
        ok-text="删除"
        cancel-text="取消"
        @confirm="remove"
      >
        <img class="size-32 p-4 cursor-pointer rounded-[6px] hover:bg-[rgba(0,0,0,0.06)]"
             src="../../../../img/themes/marketing/remove.png" alt=""/>
      </a-popconfirm>
    </div>
  </div>
</template>

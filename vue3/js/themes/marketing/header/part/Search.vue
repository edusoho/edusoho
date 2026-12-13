<script setup>
import {ref} from 'vue';
import {goto} from '../../../../common';

const keywords = ref('');
function search() {
  if (keywords.value.trim() === '') {
    return;
  }
  goto(`/search?q=${keywords.value}`);
}
</script>

<template>
  <div class="items-center px-8 py-4 border border-solid border-[#E5E6EB] gap-8 rounded-[9999px] tw-hidden md:flex">
    <a-input class="w-204 custom-input" v-model:value.trim="keywords" size="small" :bordered="false" placeholder="搜索"/>
    <img class="size-16 cursor-pointer" src="../../../../../img/themes/marketing/search.svg" alt="" @click="search">
  </div>
</template>

<style scoped lang="less">
.custom-input {
  border: none;
  &:focus {
    box-shadow: none;
  }
}
</style>

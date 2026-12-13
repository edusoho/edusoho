<script setup>
import {onMounted, ref} from 'vue';
import {goto} from '../../../../common';
import {DownOutlined} from '@ant-design/icons-vue';

const props = defineProps({
  navigations: Object,
});

const openedNavigations = ref([]);
function filterOpenedNavigations(navigations) {
   return Object.values(navigations)
    .filter(item => item.isOpen === "1");
}

const navTreeData = ref();
function convertNavigations(navigations) {
  const result = [];
  navigations.forEach(navigation => {
    const children = Array.isArray(navigation.children)
      ? navigation.children.map(child => ({
        key: child.id,
        title: child.name,
        children: Array.isArray(child.children) ? convertNavigations(child.children) : undefined,
        url: child.url,
      }))
      : undefined;
    result.push({
      key: navigation.id,
      title: navigation.name,
      children: children,
      url: navigation.url,
    });
  });
  return result;
}

const onOpenChange = (event, node) => {
  goto(node.url);
};

const navDrawerVisible = ref(false)
function openNavDrawer() {
  navDrawerVisible.value = true
}
function closeNavDrawer() {
  navDrawerVisible.value = false
}

const keywords = ref('');
function search() {
  if (keywords.value.trim() === '') {
    return;
  }
  goto(`/search?q=${keywords.value}`);
}

onMounted(() => {
  openedNavigations.value = filterOpenedNavigations(props.navigations);
  navTreeData.value = convertNavigations(openedNavigations.value);
  navTreeData.value.unshift({
    key: '-1',
    title: '首页',
    children: undefined,
    url: '/',
  })
})
</script>

<template>
  <img class="size-24 md:tw-hidden cursor-pointer" src="../../../../../img/themes/marketing/nav-btn.svg" alt="" @click="openNavDrawer">
  <a-drawer
    placement="top"
    :open="navDrawerVisible"
    @close="closeNavDrawer"
    :mask="false"
    :autofocus="false"
    height="100vh"
  >
    <div class="flex flex-col relative bg-white">
      <div class="items-center px-16 py-9 border border-solid border-[#F5F5F5] gap-8 rounded-[9999px] bg-[#F5F5F5] w-full flex mb-12">
        <a-input class="grow" v-model:value.trim="keywords" size="small" :bordered="false" placeholder="搜索" />
        <img class="size-20 cursor-pointer" src="../../../../../img/themes/marketing/search.svg" alt="" @click="search">
      </div>
      <a-tree
        class="mt-navigation-tree-style"
        draggable
        block-node
        :tree-data="navTreeData"
        default-expand-all
        @click="onOpenChange"
      >
        <template #switcherIcon="{ switcherCls }"><down-outlined :class="switcherCls" /></template>
      </a-tree>
    </div>
  </a-drawer>
</template>

<style lang="less">
.mt-navigation-tree-style {
  .ant-tree-switcher {
    padding: 8px 0;
  }
  .ant-tree-node-content-wrapper {
    padding: 8px 16px !important;
    font-size: 16px !important;
    line-height: 24px !important;
  }
}
</style>

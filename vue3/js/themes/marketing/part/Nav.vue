<script setup>
import Operation from './Operation.vue';
import {ref, watch} from 'vue';
import Api from '../../../../api';

const props = defineProps({
  index: Number,
  selectedIndex: Number,
  content: Object,
  contentLength: Number,
  color: String,
  synchronizationNav: {
    type: Boolean,
    default: false
  },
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

const navigations = ref([]);
watch(() => props.synchronizationNav, async () => {
  navigations.value = await Api.navigation.get('top');
}, {immediate: true})
</script>

<template>
  <div class="w-full bg-[--primary-color] justify-center tw-hidden md:flex relative" @click="edit"
       :style="{ '--primary-color': color }">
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
    <div class="w-1200 flex flex-wrap gap-x-24 items-center">
      <div
        class="px-12 py-16 text-[--primary-color] bg-white text-[16px] leading-[24px] font-semibold whitespace-nowrap"
        :style="{ '--primary-color': color }">首页
      </div>
      <div
        v-for="navigation in navigations.slice(0, content.data.displayNum ? content.data.displayNum : navigations.length)"
        :key="navigation.id">
        <a-dropdown v-if="navigation?.children" placement="bottom">
          <div class="flex items-center px-12 py-16 cursor-pointer">
            <div class="text-white text-[16px] leading-[24px] font-normal whitespace-nowrap">{{ navigation.name }}</div>
            <img src="../../../../img/themes/marketing/white-down-arrow.svg" class="size-22 ml-8 cursor-pointer"
                 alt=""/>
          </div>
          <template #overlay>
            <a-menu class="max-h-400 overscroll-y-auto">
              <a-menu-item v-for="secondNavigation in navigation.children">
                <div class="cursor-pointer">
                  {{ secondNavigation.name }}
                </div>
              </a-menu-item>
            </a-menu>
          </template>
        </a-dropdown>
        <div v-else class="flex items-center px-12 py-16 cursor-pointer">
          <div class="text-white text-[16px] leading-[24px] font-normal whitespace-nowrap">{{ navigation.name }}</div>
        </div>
      </div>
      <a-dropdown placement="bottom">
        <img src="../../../../img/themes/marketing/white-down-arrow.svg"
             v-if="navigations.length > content.data.displayNum && content.data.displayNum !== null"
             class="size-22 cursor-pointer" alt=""/>
        <template #overlay>
          <a-menu>
            <div
              v-for="navigation in navigations.slice(content.data.displayNum)"
              :key="navigation.id">
              <div v-if="navigation?.children">
                <a-sub-menu :title="navigation.name">
                  <a-menu-item v-for="secondNavigation in navigation.children">
                    <div class="cursor-pointer">
                      {{ secondNavigation.name }}
                    </div>
                  </a-menu-item>
                </a-sub-menu>
              </div>
              <div v-else>
                <a-menu-item>
                  <div class="cursor-pointer">
                    {{ navigation.name }}
                  </div>
                </a-menu-item>
              </div>
            </div>
          </a-menu>
        </template>
      </a-dropdown>
    </div>
  </div>
</template>

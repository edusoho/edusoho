<script setup>
import {open} from '../../../../common';
import Api from '../../../../../api';

const props = defineProps({
  selectedIndex: Number,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

async function synchronizationNav() {
  const res = await Api.navigation.get('top');
  homepageSetting.value.content.forEach(item => {
    if (item.type === 'navigationContent') {
      item.data.navigations = [...res];
    }
  });
  emit('synchronizationNav');
}
</script>

<template>
  <div class="flex flex-col gap-24 p-20">
    <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-medium leading-[24px]">导航栏</div>
    <div class="flex flex-col gap-8">
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">导航内容配置</div>
        <div class="rounded-[4px] flex items-center gap-5 p-3 hover:bg-[rgba(0,0,0,0.06)] cursor-pointer" @click="synchronizationNav">
          <img class="size-16" src="../../../../../img/themes/marketing/reset-icon.png" alt="">
          <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">同步</div>
        </div>
      </div>
      <a-button type="primary" ghost class="border-dashed" @click="open('/admin/v2/setting/navigation?type=top')">去配置</a-button>
    </div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">导航个数显示</div>
      <div class="flex items-center gap-10">
        <a-input-number v-model:value.trim="homepageSetting.content[selectedIndex].data.displayNum" placeholder="请输入" max="40" min="1" class="grow"/>
        <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">个导航后收起</div>
      </div>
    </div>
  </div>
</template>

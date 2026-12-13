<script setup>
const props = defineProps({
  selectedIndex: Number,
  type: String,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

function handleBlur() {
  if (homepageSetting.value.content[props.selectedIndex].data.name === '') {
    homepageSetting.value.content[props.selectedIndex].data.name = '会员中心'
  }
}

const bgColor = [
  '#EEBA59',
  '#FF3B3B',
]

function selectColor(color) {
  homepageSetting.value.content[props.selectedIndex].data.color = color
}
</script>

<template>
  <div class="p-20 flex flex-col">
    <div class="flex flex-col gap-24">
      <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px]">会员中心</div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">组件名称</div>
        <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.name" placeholder="请输入" show-count :maxlength="30" class="w-full" @blur="handleBlur"/>
      </div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">主题色配置</div>
        <div class="flex gap-12">
          <div v-for="color in bgColor" class="aspect-square h-58 w-58 rounded-[999px] border border-solid border-[#F0F0F0] cursor-pointer bg-[var(--my-color)] relative" :style="{ '--my-color': color }" @click="selectColor(color)">
            <div v-if="homepageSetting.content[selectedIndex].data.color === color" class="absolute left-0 top-0 w-full h-full flex items-center justify-center">
              <img class="size-24" src="../../../../../img/themes/marketing/white-selected.png" alt="">
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>


<script setup>
const homepageSetting = defineModel('homepageSetting', { type: Object, default: {} })

const maincolor = [
  'color-v2-blue',
  'color-v2-indigo',
  'color-v2-fuchsia',
  'color-v2-purple',
  'color-v2-pink',
  'color-v2-red',
  'color-v2-orange',
  'color-v2-yellow',
  'color-v2-green',
  'color-v2-teal',
]

const maincolorMap = {
  'color-v2-blue': '#1777FF',
  'color-v2-indigo': '#5A54F9',
  'color-v2-fuchsia': '#9E339F',
  'color-v2-purple': '#9030DD',
  'color-v2-pink': '#ED4292',
  'color-v2-red': '#E0282E',
  'color-v2-orange': '#F4801B',
  'color-v2-yellow': '#F2BD27',
  'color-v2-green': '#02B96B',
  'color-v2-teal': '#00BEA4',
}

function selectColor(color) {
  homepageSetting.value.maincolor = color
}
</script>

<template>
  <div class="flex flex-col gap-16">
    <div class="flex gap-4 items-center">
      <img class="size-18" src="../../../../../img/themes/marketing/drawing-board.png" alt="">
      <div>主题配色</div>
    </div>
    <div class="grid gap-12 grid-cols-3">
      <div v-for="color in maincolor" class="aspect-square h-full rounded-[999px] border border-solid border-[#F0F0F0] cursor-pointer bg-[var(--my-color)] relative" :style="{ '--my-color': maincolorMap[color] }" @click="selectColor(color)">
        <div v-if="homepageSetting.maincolor === color" class="absolute left-0 top-0 w-full h-full flex items-center justify-center">
          <img class="size-24" src="../../../../../img/themes/marketing/white-selected.png" alt="">
        </div>
      </div>
    </div>
  </div>
</template>

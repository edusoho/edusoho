<script setup>
import Operation from './Operation.vue';
import Api from '../../../../api';
import {computed, onMounted, ref, watch} from 'vue';

const props = defineProps({
  index: Number,
  selectedIndex: Number,
  content: Object,
  contentLength: Number,
  color: String,
  synchronizationFriendlyLink: {
    type: Boolean,
    default: false
  },
  synchronizationQualifications: {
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

const isDark = computed(() => props.content.data.color === '#021D43');

const friendlyLink = ref([]);
const qualifications = ref([]);

async function synchronizationFriendlyLink() {
  friendlyLink.value = await Api.navigation.get('friendlyLink');
}

async function synchronizationQualifications() {
  qualifications.value = await Api.setting.get('qualifications');
}

watch(() => props.synchronizationFriendlyLink, () => {
  synchronizationFriendlyLink();
});

watch(() => props.synchronizationQualifications, () => {
  synchronizationQualifications();
});

onMounted(() => {
  synchronizationFriendlyLink();
  synchronizationQualifications();
});
</script>

<template>
  <div class="flex justify-center relative"
       :class="{ 'bg-[#021D43]': isDark, 'bg-white': !isDark }"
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
    <div class="w-1200 my-44 flex flex-col gap-68 box-border">
      <div class="flex justify-between">
        <img v-if="content.data.brandUri !== ''" class="object-contain size-240 rounded-[6px]" :src="content.data.brandUri" alt="">
        <div class="flex gap-20">
          <div class="flex gap-20">
            <div v-for="(contentItem, _) in content.data.customizeContent" class="flex flex-col gap-23">
              <div class="w-110 h-24 truncate text-[16px] font-medium leading-[24px]"
                   :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">
                {{ contentItem.name === '' ? '' : contentItem.name }}
              </div>
              <div v-for="(linkItem, _) in contentItem.link" class="flex flex-col gap-12">
                <div v-if="linkItem.name !== ''" class="w-110 h-22 truncate text-[14px] font-medium leading-[22px]"
                     :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
                  {{ linkItem.name }}
                </div>
              </div>
            </div>
          </div>
          <div v-if="content.data.displayContactInfo" class="flex flex-col gap-23">
            <div class="text-[16px] font-medium leading-[22px]"
                 :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">
              关于我们
            </div>
            <div class="flex flex-col gap-20">
              <div v-if="content.data.email !== '' || content.data.phone !== '' || content.data.address !== ''"
                   class="flex flex-col gap-12">
                <div v-if="content.data.email !== ''" class="flex gap-12">
                  <div class="text-[14px] font-medium leading-[22px]"
                       :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
                    邮箱
                  </div>
                  <div class="text-[14px] font-medium leading-[22px] max-w-238 w-fit"
                       :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">
                    {{ content.data.email }}
                  </div>
                </div>
                <div v-if="content.data.phone !== ''" class="flex gap-12">
                  <div class="text-[14px] font-medium leading-[22px]"
                       :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
                    电话
                  </div>
                  <div class="text-[14px] font-medium leading-[22px] max-w-238 w-fit"
                       :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">
                    {{ content.data.phone }}
                  </div>
                </div>
                <div v-if="content.data.address !== ''" class="flex gap-12">
                  <div class="text-[14px] font-medium leading-[22px]"
                       :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
                    地址
                  </div>
                  <div class="text-[14px] font-medium leading-[22px] max-w-238 w-fit"
                       :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">
                    {{ content.data.address }}
                  </div>
                </div>
              </div>
              <div class="flex gap-16">
                <div v-for="(qrCodeItem, _) in content.data.qrCode" class="flex flex-col items-center gap-3">
                  <img v-if="qrCodeItem.uri !== ''" class="size-84 object-contain rounded-[6px]" :src="qrCodeItem.uri"
                       alt="">
                  <div v-else class="size-84 bg-[#F0F0F0] rounded-[6px] flex justify-center items-center">
                    <img class="size-42" src="../../../../img/themes/marketing/qr-code-empty-icon.png" alt="">
                  </div>
                  <div v-if="qrCodeItem.name !== ''"
                       class="text-[14px] font-medium leading-[22px] w-fit max-w-84 truncate"
                       :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
                    {{ qrCodeItem.name }}
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="flex flex-col">
        <div v-if="friendlyLink.length > 0" class="flex gap-23">
          <div class="text-[14px] font-normal leading-[22px]"
               :class="{ 'text-white': isDark, 'text-[rgba(0,0,0,0.88)]': !isDark }">友情链接
          </div>
          <div v-for="(friendlyLinkItem) in friendlyLink" class="flex gap-12">
            <div class="text-[14px] font-normal leading-[22px] cursor-pointer"
                 :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">
              {{ friendlyLinkItem.name }}
            </div>
          </div>
        </div>
        <a-divider v-if="friendlyLink.length > 0 && (qualifications.recordCode !== '' || qualifications.icp !== '')"
                   class="my-24" :class="{ 'bg-[rgba(255,255,255,0.10)]': isDark, 'bg-[#F0F0F0]': !isDark }"/>
        <div class="flex gap-24">
          <div v-if="qualifications.recordCode !== ''" class="flex gap-8 items-center">
            <img class="size-20" :src="qualifications.recordPicture" alt="">
            <div class="text-[14px] font-normal leading-[22px]"
                 :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">浙公网安备
              <span class="cursor-pointer">{{
                  qualifications.recordCode
                }}</span></div>
          </div>
          <div v-if="qualifications.icp" class="text-[14px] font-normal leading-[22px]"
               :class="{ 'text-[rgba(255,255,255,0.60)]': isDark, 'text-[rgba(0,0,0,0.45)]': !isDark }">浙ICP备<span
            class="cursor-pointer">
            {{ qualifications.icp }}
          </span></div>
        </div>
      </div>
    </div>
  </div>
</template>

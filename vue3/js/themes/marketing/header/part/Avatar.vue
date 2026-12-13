<script setup>
import {ref} from 'vue';
import {goto} from '../../../../common';

const props = defineProps({
  avatarSrc: String,
  appUser: Object,
  myOrdersHref: String,
  settingHref: String,
  logoutHref: String,
  adminHref: String,
  myHref: String,
  myCoursesLearningHref: String,
  hasPermission: Number,
  isTeacher: Number,
  notificationHref: String,
  messageHref: String,
  vipLevel: String,
  balance: Number,
});

const avatarCardVisible = ref(false);
const isMobile = window.innerWidth < 1024;
</script>

<template>
  <a-popover v-model:open="avatarCardVisible" :placement="isMobile ? 'bottomRight' : 'bottom'" trigger="click">
    <template #content v-if="isMobile">
      <div class="flex flex-col gap-16">
        <div class="w-136 truncate text-[rgba(0,0,0,0.45)] text-[14px] leading-[22px]">{{ appUser?.nickname }}</div>
        <div class="flex flex-col gap-12">
          <div class="flex items-center h-32 cursor-pointer" @click="goto(myOrdersHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/account.svg" alt="">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">账户中心</div>
          </div>
          <div class="flex items-center h-32 cursor-pointer" @click="goto(settingHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/setting.svg" alt="">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">个人设置</div>
          </div>
          <div v-if="hasPermission == 1" class="flex items-center h-32 cursor-pointer" @click="goto(adminHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/manage.svg" alt="">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">管理后台</div>
          </div>
          <div v-if="isTeacher == 1" class="flex items-center h-32 cursor-pointer" @click="goto(myHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/teach.svg" alt="">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">我的教学</div>
          </div>
          <div class="flex items-center h-32 cursor-pointer" @click="goto(myCoursesLearningHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/my.svg" alt="">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">我的学习</div>
          </div>
          <div class="flex items-center h-32 cursor-pointer" @click="goto(notificationHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/notification.svg" alt="">
            <a-badge :count="Number(appUser?.newNotificationNum)" :offset="[5, 0]">
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">通知</div>
            </a-badge>
          </div>
          <div class="flex items-center h-32 cursor-pointer" @click="goto(messageHref)">
            <img class="w-20 mr-8" src="../../../../../img/themes/marketing/message.svg" alt="">
            <a-badge :count="Number(appUser?.newMessageNum)" :offset="[5, 0]">
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">私信</div>
            </a-badge>
          </div>
        </div>
        <a-button type="primary" ghost @click="goto(logoutHref)">退出登录</a-button>
      </div>
    </template>
    <template #content v-else>
      <div class="flex flex-col gap-16">
        <div class="flex items-center gap-20">
          <a :href="`/user/${appUser?.uuid}`">
            <a-avatar :src="avatarSrc" :size="73"/>
          </a>
          <div class="flex flex-col gap-2">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px] w-115 truncate">{{ appUser?.nickname }}</div>
            <div v-if="vipLevel" class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">{{ vipLevel }}</div>
            <div v-if="balance" class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">积分<span class="ml-6 text-[--primary-color]">{{ balance }}</span></div>
          </div>
        </div>
        <div class="flex gap-12">
          <div class="flex flex-1">
            <a-button class="w-full" @click="goto(myOrdersHref)">账户中心</a-button>
          </div>
          <div class="flex flex-1">
            <a-button class="w-full" @click="goto(settingHref)">个人设置</a-button>
          </div>
        </div>
        <a-button type="primary" ghost @click="goto(logoutHref)">退出登录</a-button>
      </div>
    </template>
    <a-avatar :src="avatarSrc" :size="32"/>
  </a-popover>
</template>

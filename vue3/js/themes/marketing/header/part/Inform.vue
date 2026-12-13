<script setup>
import { ref } from 'vue';
import Api from '../../../../../api';
import { Empty } from 'ant-design-vue';
import {goto, open} from '../../../../common';
const simpleImage = Empty.PRESENTED_IMAGE_SIMPLE;

const props = defineProps({
  appUser: Object,
  notificationHref: String,
  messageHref: String,
});

const activeTab = ref('notification');

const newNotifications = ref([]);
const newConversations = ref([]);
async function getNewNotifications() {
  newNotifications.value = await Api.newNotification.search({theme: 'marketing'});
}
async function getConversations() {
  newConversations.value = await Api.conversation.search({theme: 'marketing'});
}

getNewNotifications();
getConversations();
</script>

<template>
  <a-popover class="tw-hidden md:flex" placement="bottom" overlayClassName="inform-popover">
    <template #content>
      <div class="flex flex-col gap-12">
        <a-tabs class="w-full" v-model:activeKey="activeTab">
          <a-tab-pane class="flex flex-1" key="notification">
            <template #tab>
              <div class="w-104 flex justify-center">
                <a-badge :count="Number(appUser?.newNotificationNum)" :offset="[15, 10]">
                  <div class="text-[14px] leading-[22px] font-normal text-[rgba(0,0,0,0.88)]">通知</div>
                </a-badge>
              </div>
            </template>
            <div class="w-208 h-284 mx-16 overflow-y-auto no-scrollbar">
              <a-empty v-if="Number(appUser?.newNotificationNum) === 0" :image="simpleImage" :description="'暂无通知'"/>
              <div v-else class="flex flex-col gap-12">
                <div v-for="notification in newNotifications" :key="notification.id" @click="open(`/notification?id=${notification.id}`)" v-html="notification.message"></div>
              </div>
            </div>
          </a-tab-pane>
          <a-tab-pane class="flex flex-1" key="message">
            <template #tab>
              <div class="w-104 flex justify-center">
                <a-badge :count="Number(appUser?.newMessageNum)" :offset="[15, 10]">
                  <div class="text-[14px] leading-[22px] font-normal text-[rgba(0,0,0,0.88)]">私信</div>
                </a-badge>
              </div>
            </template>
            <div class="w-208 h-284 mx-16 overflow-y-auto no-scrollbar">
              <a-empty v-if="Number(appUser?.newMessageNum) === 0" :image="simpleImage" :description="'暂无私信'"/>
              <div v-else class="flex flex-col gap-12">
                <div v-for="conversation in newConversations" :key="conversation.id" @click="open(`/message/conversation/${conversation.id}`)" class="flex gap-12 cursor-pointer">
                  <a-avatar class="shrink-0" :src="conversation.user.avatar.middle" :size="45"/>
                  <div class="flex flex-col min-w-0 max-w-full gap-2">
                    <div class="w-full truncate text-[rgba(0,0,0,0.45)] text-[14px] leading-[22px]">{{ conversation.user.nickname }}</div>
                    <div class="w-full truncate text-[rgba(0,0,0,0.88)] text-[14px] leading-[22px]">{{ conversation.latestMessageContent }}</div>
                  </div>
                </div>
              </div>
            </div>
          </a-tab-pane>
        </a-tabs>
        <div class="flex px-16 pb-16">
          <a-button v-if="activeTab === 'notification'" class="w-full" type="primary" ghost @click="goto(notificationHref)">全部通知</a-button>
          <a-button v-if="activeTab === 'message'" class="w-full" type="primary" ghost @click="goto(messageHref)">全部私信</a-button>
        </div>
      </div>
    </template>
    <a-badge :count="Number(appUser?.newNotificationNum) + Number(appUser?.newMessageNum)" :offset="[-8, 3]">
      <img class="w-20 p-6 rounded-[6px] hover:bg-[rgba(0,0,0,0.06)] box-content" src="../../../../../img/themes/marketing/inform.svg" alt="">
    </a-badge>
  </a-popover>
</template>

<style lang="less">
.inform-popover {
  .ant-popover-content {
    .ant-popover-inner {
      padding: 0 !important;
    }
  }
}

.ant-tabs-nav-wrap {
  width: 100%;
}
</style>

<script setup>
import Search from './part/Search.vue';
import Login from './part/Login.vue';
import Avatar from './part/Avatar.vue';
import AntConfigProvider from '../../../components/AntConfigProvider.vue';
import UserRoleManage from './part/UserRoleManage.vue';
import Inform from './part/Inform.vue';
import NavMobile from './part/NavMobile.vue';

const props = defineProps({
  siteLogo: String,
  siteLogoAsset: String,
  siteName: String,
  appUser: Object,
  loginHref: String,
  registerHref: String,
  messageSetting: Object,
  avatarSrc: String,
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
  navigations: Object,
  vipLevel: String,
  balance: Number,
});
</script>

<template>
  <AntConfigProvider>
    <div class="flex w-full md:w-fit gap-24 items-center justify-between">
      <NavMobile
        :navigations="navigations"
      />
      <img v-if="siteLogo" class="max-w-86 max-h-32 object-contain md:tw-hidden" :src="siteLogoAsset" alt=""/>
      <div class="flex items-center gap-16">
        <Search/>
        <div v-if="appUser" class="flex items-center gap-16">
          <div class="flex items-center gap-8">
            <Inform
              :app-user="appUser"
              :notification-href="notificationHref"
              :message-href="messageHref"
            />
          </div>
          <Avatar
            :avatar-src="avatarSrc"
            :app-user="appUser"
            :my-orders-href="myOrdersHref"
            :setting-href="settingHref"
            :logout-href="logoutHref"
            :admin-href="adminHref"
            :my-href="myHref"
            :my-courses-learning-href="myCoursesLearningHref"
            :has-permission="hasPermission"
            :is-teacher="isTeacher"
            :notification-href="notificationHref"
            :message-href="messageHref"
            :vip-level="vipLevel"
            :balance="balance"
          />
          <UserRoleManage
            :app-user="appUser"
            :admin-href="adminHref"
            :my-href="myHref"
            :my-courses-learning-href="myCoursesLearningHref"
            :has-permission="hasPermission"
            :is-teacher="isTeacher"
          />
        </div>
        <div v-else class="flex items-center gap-24">
          <Login
            :login-href="loginHref"
            :register-href="registerHref"
          />
        </div>
      </div>
    </div>
  </AntConfigProvider>
</template>

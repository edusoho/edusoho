<script setup>
import {goto} from '../../../../common';
import {
  DownOutlined,
} from '@ant-design/icons-vue';

const props = defineProps({
  appUser: Object,
  adminHref: String,
  myHref: String,
  myCoursesLearningHref: String,
  hasPermission: Number,
  isTeacher: Number,
});

const manage = ({ key }) => {
  if (key === 'admin') {
    goto(props.adminHref)
  } else if (key === 'my') {
    goto(props.myHref)
  } else if (key === 'myCoursesLearning') {
    goto(props.myCoursesLearningHref)
  }
};
</script>

<template>
  <div v-if="hasPermission == 1 || appUser?.roles.includes('ROLE_TEACHER') || appUser?.roles.includes('ROLE_TEACHER_ASSISTANT')" class="tw-hidden md:flex">
    <a-dropdown>
      <template #overlay>
        <a-menu @click="manage">
          <a-menu-item key="admin" v-if="hasPermission == 1">
            管理后台
          </a-menu-item>
          <a-menu-item key="my" v-if="isTeacher == 1">
            我的教学
          </a-menu-item>
          <a-menu-item key="myCoursesLearning">
            我的学习
          </a-menu-item>
        </a-menu>
      </template>
      <a-button>
          <span v-if="hasPermission == 1">管理后台</span>
          <span v-else-if="appUser?.roles.includes('ROLE_TEACHER') || appUser?.roles.includes('ROLE_TEACHER_ASSISTANT')">我的教学</span>
          <DownOutlined />
      </a-button>
    </a-dropdown>
  </div>
  <a-button v-else class="tw-hidden md:flex" @click="goto(myCoursesLearningHref)">我的学习</a-button>
</template>

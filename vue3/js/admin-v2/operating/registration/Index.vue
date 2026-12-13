<script setup>
import AntConfigProvider from 'vue3/js/components/AntConfigProvider.vue';
import TypeSettings from '../../developer/registration/Index.vue';
import RecordList from './RecordList.vue';
import {t} from '../../registration/i18n';

const mountElement = document.getElementById('app');
const view = mountElement.dataset.view;
const isTypeSettings = view === 'types';
const isRecordList = view === 'records';
const activeSection = isRecordList ? 'records' : 'projects';

function switchSection(section) {
  const url = section === 'records' ? mountElement.dataset.recordUrl : mountElement.dataset.projectUrl;
  if (url && window.location.pathname !== url) {
    window.location.href = url;
  }
}
</script>

<template>
  <ant-config-provider>
    <type-settings v-if="isTypeSettings" />
    <div v-else class="registration-page">
      <a-tabs :active-key="activeSection" @change="switchSection">
        <a-tab-pane key="projects" :tab="t('projectList')" />
        <a-tab-pane key="records" :tab="t('recordList')" />
      </a-tabs>
      <record-list v-if="isRecordList" />
      <router-view v-else />
    </div>
  </ant-config-provider>
</template>

<style scoped>
.registration-page {
  padding: 24px;
}
</style>

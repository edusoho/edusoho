<script setup>
import {PlusOutlined, LoadingOutlined} from '@ant-design/icons-vue';
import {message} from 'ant-design-vue';
import Api from '../../../../../api';
import {ref} from 'vue';

const props = defineProps({
  selectedIndex: Number,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

const loading = ref(false);

const beforeUpload = file => {
  const isJpgOrPngOrGif = file.type === 'image/jpeg' || file.type === 'image/png' || file.type === 'image/gif';
  if (!isJpgOrPngOrGif) {
    message.error('图片格式不支持，请重试');
    return false;
  }
  const isLt2M = file.size / 1024 / 1024 < 2;
  if (!isLt2M) {
    message.error('图片过大，请重试');
    return false;
  }
  return true;
};

function handleChange(info) {
  if (info.file.status === 'uploading') {
    loading.value = true;
    return;
  }
  if (info.file.status === 'done') {
    const reader = new FileReader();
    reader.readAsDataURL(info.file.originFileObj);
    reader.onload = async (event) => {
      const formData = new FormData();
      formData.append('file', event.target.result);
      formData.append('group', 'system');
      try {
        const res  = await Api.file.add(formData);
        homepageSetting.value.content[props.selectedIndex].data.logo = res.uri;
      } finally {
        loading.value = false;
      }
    };
  }
  if (info.file.status === 'error') {
    message.error('上传失败，请重试');
    loading.value = false;
  }
}
</script>

<template>
  <div class="flex flex-col gap-24 p-20">
    <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-medium leading-[24px]">全局导航</div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">网校 Logo</div>
      <a-upload
        accept="image/jpeg,image/png,image/gif"
        list-type="picture-card"
        :max-count="1"
        class="marketing-theme-logo-uploader"
        :show-upload-list="false"
        :before-upload="beforeUpload"
        @change="handleChange"
      >
        <img v-if="homepageSetting.content[selectedIndex].data.logo !== ''" :src="homepageSetting.content[selectedIndex].data.logo" alt=""/>
        <div v-else>
          <LoadingOutlined v-if="loading"></LoadingOutlined>
          <PlusOutlined v-else></PlusOutlined>
          <div class="ant-upload-text">上传</div>
        </div>
      </a-upload>
      <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">支持jpg, gif, png格式的图片，建议尺寸不超过220×50px，大小不超过2MB</div>
    </div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">网校宣传语</div>
      <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.slogan" placeholder="请输入" show-count :maxlength="30" class="w-full"/>
      <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">同网站副标题，设置后将自动同步</div>
    </div>
  </div>
</template>

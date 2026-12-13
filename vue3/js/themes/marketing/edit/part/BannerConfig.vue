<script setup>
import {h, ref, watch} from 'vue';
import {PlusOutlined, LoadingOutlined} from '@ant-design/icons-vue';
import {message} from 'ant-design-vue';
import Api from '../../../../../api';

const props = defineProps({
  selectedIndex: Number,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

const loadings = ref([]);

const displayTypeOptions = [
  { label: '课程分类', value: 'course' },
  { label: '班级分类', value: 'classroom' },
];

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

function handleChange(info, index) {
  if (info.file.status === 'uploading') {
    loadings.value[index] = true;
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
        const res = await Api.file.add(formData)
        homepageSetting.value.content[props.selectedIndex].data.content[index].uri = res.uri;
      } finally {
        loadings.value[index] = false;
      }
    };
  }
  if (info.file.status === 'error') {
    message.error('上传失败，请重试');
    loadings.value[index] = false;
  }
}

function onAdd() {
  homepageSetting.value.content[props.selectedIndex].data.content.push({
    uri: '',
    url: '',
  });
  loadings.value.push(false);
}
function onUp(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.content[index];
  homepageSetting.value.content[props.selectedIndex].data.content[index] = homepageSetting.value.content[props.selectedIndex].data.content[index-1];
  homepageSetting.value.content[props.selectedIndex].data.content[index-1] = contentTemp;
  const loadingTemp = loadings.value[index];
  loadings.value[index] = loadings.value[index - 1];
  loadings.value[index - 1] = loadingTemp;
}
function onDown(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.content[index];
  homepageSetting.value.content[props.selectedIndex].data.content[index] = homepageSetting.value.content[props.selectedIndex].data.content[index + 1];
  homepageSetting.value.content[props.selectedIndex].data.content[index + 1] = contentTemp;
  const loadingTemp = loadings.value[index];
  loadings.value[index] = loadings.value[index + 1];
  loadings.value[index + 1] = loadingTemp;
}
function onRemove(index) {
  homepageSetting.value.content[props.selectedIndex].data.content.splice(index, 1);
  loadings.value = loadings.value.filter((_, _index) => _index !== index);
}

watch(homepageSetting.value.content, () => {
  loadings.value = Array(homepageSetting.value.content[props.selectedIndex].data.content.length).fill(false);
})
</script>

<template>
  <div class="flex flex-col gap-24 p-20">
    <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-medium leading-[24px]">轮播 Banner</div>
    <div class="flex flex-col gap-8">
      <div class="flex justify-between">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">轮播图设置</div>
        <a-popover placement="bottomRight">
          <template #content>
            <div class="flex flex-col gap-12">
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-medium leading-[22px]">轮播图设置说明</div>
              <div class="w-216 text-[14px] font-normal leading-[22px] text-[rgba(0,0,0,0.88)]">电脑端与手机端将展示同一张轮播图，请保证核心宣传内容设计在1200px 以内</div>
              <img class="w-216 rounded-[12px]" src="../../../../../img/themes/marketing/banner-setting-instructions.jpg" alt="">
            </div>
          </template>
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 w-fit cursor-pointer">说明</div>
        </a-popover>
      </div>
      <div class="flex flex-col gap-12">
        <div v-for="(_, index) in homepageSetting.content[selectedIndex].data.content" :key="index" class="px-12 py-8 rounded-[6px] border border-solid border-[#F0F0F0] bg-[rgba(0,0,0,0.02)] flex flex-col gap-12">
          <div class="flex justify-between items-center">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">{{ `轮播图 ${index + 1}` }}</div>
            <div class="flex gap-4">
              <img @click="onUp(index)" v-if="index !== 0" class="size-22 rounded-[6px] p-3 cursor-pointer hover:bg-[rgba(0,0,0,0.06)]" src="../../../../../img/themes/marketing/up.png" alt="">
              <img @click="onDown(index)" v-if="index !== homepageSetting.content[selectedIndex].data.content.length - 1" class="p-3 rounded-[6px] size-22 cursor-pointer hover:bg-[rgba(0,0,0,0.06)]" src="../../../../../img/themes/marketing/down.png" alt="">
              <a-popconfirm
                placement="bottomRight"
                title="确认删除？"
                ok-text="删除"
                cancel-text="取消"
                @confirm="onRemove(index)"
              >
                <img v-if="homepageSetting.content[selectedIndex].data.content.length > 1" class="p-3 size-22 cursor-pointer rounded-[6px] hover:bg-[rgba(0,0,0,0.06)]" src="../../../../../img/themes/marketing/remove.png" alt="">
              </a-popconfirm>
            </div>
          </div>
          <div class="flex flex-col gap-4">
            <a-tooltip arrow-point-at-center placement="bottomLeft" :overlayInnerStyle="{ width: '214px' }">
              <template #title class="w-216">支持jpg, gif, png格式的图片，建议尺寸1920×440px，大小不超过2MB</template>
              <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 w-fit cursor-pointer">图片</div>
            </a-tooltip>
            <a-upload
                accept="image/jpeg,image/png,image/gif"
                list-type="picture-card"
                :max-count="1"
                class="marketing-theme-logo-uploader relative"
                :show-upload-list="false"
                :before-upload="beforeUpload"
                @change="(info) => handleChange(info, index)"
            >
              <img v-if="homepageSetting.content[selectedIndex].data.content[index].uri !== ''" :src="homepageSetting.content[selectedIndex].data.content[index].uri" alt=""/>
              <div v-else>
                <LoadingOutlined v-if="loadings[index]"></LoadingOutlined>
                <PlusOutlined v-else></PlusOutlined>
                <div class="ant-upload-text">上传</div>
              </div>
              <div class="absolute left-0 top-0 h-full w-full bg-[rgba(0,0,0,0.45)] rounded-[8px] justify-center items-center opacity-0" :class="{ 'tw-hidden': homepageSetting.content[selectedIndex].data.content[index].uri === '', 'flex hover:opacity-100': homepageSetting.content[selectedIndex].data.content[index].uri !== '' }">
                <div class="text-white text-[14px] font-normal leading-[22px]">重新上传</div>
              </div>
            </a-upload>
          </div>
          <div class="flex flex-col gap-4">
            <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">点击进入链接</div>
            <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.content[index].url" placeholder="请输入" />
          </div>
        </div>
        <a-button type="primary" ghost class="border-dashed" :icon="h(PlusOutlined)" @click="onAdd" :disabled="homepageSetting.content[selectedIndex].data.content.length === 8">{{ `添加轮播图（${homepageSetting.content[selectedIndex].data.content.length}/8）` }}</a-button>
      </div>
    </div>
    <div class="flex flex-col gap-12">
      <div class="flex justify-between">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">分类挂件显示</div>
        <a-switch v-model:checked="homepageSetting.content[selectedIndex].data.displayCategory" />
      </div>
      <a-radio-group v-if="homepageSetting.content[selectedIndex].data.displayCategory" v-model:value="homepageSetting.content[selectedIndex].data.displayType" :options="displayTypeOptions" />
    </div>
  </div>
</template>

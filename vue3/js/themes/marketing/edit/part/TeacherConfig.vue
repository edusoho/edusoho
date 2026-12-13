<script setup>
import {h, onMounted, ref, watch} from 'vue';
import {LoadingOutlined, PlusOutlined} from '@ant-design/icons-vue';
import TeacherBindModal from './modal/TeacherBindModal.vue';
import {message} from 'ant-design-vue';
import Api from '../../../../../api';
import ImgCropModal from './modal/ImgCropModal.vue';

const props = defineProps({
  selectedIndex: Number,
  type: String,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);
const loadings = ref([]);

watch(homepageSetting.value.content, () => {
  loadings.value = Array(homepageSetting.value.content[props.selectedIndex].data.content.length).fill(false);
})

function handleBlur() {
  if (homepageSetting.value.content[props.selectedIndex].data.name === '') {
    homepageSetting.value.content[props.selectedIndex].data.name = '名师'
  }
}

function onAdd() {
  homepageSetting.value.content[props.selectedIndex].data.content.push({
    userId: '',
    avatar: '',
    userName: '',
    title: '',
    introduce: '',
  });
  loadings.value.push(false);
  teacherIndex.value = homepageSetting.value.content[props.selectedIndex].data.content.length - 1;
}

function onUp(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.content[index];
  homepageSetting.value.content[props.selectedIndex].data.content[index] = homepageSetting.value.content[props.selectedIndex].data.content[index -1];
  homepageSetting.value.content[props.selectedIndex].data.content[index - 1] = contentTemp;
  teacherIndex.value = index - 1;
}
function onDown(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.content[index];
  homepageSetting.value.content[props.selectedIndex].data.content[index] = homepageSetting.value.content[props.selectedIndex].data.content[index + 1];
  homepageSetting.value.content[props.selectedIndex].data.content[index + 1] = contentTemp;
  teacherIndex.value = index + 1;
}
function onRemove(index) {
  homepageSetting.value.content[props.selectedIndex].data.content.splice(index, 1);
}

const teacherBindModalVisible = ref(false);
function openTeacherBindModal() {
  teacherBindModalVisible.value = true;
}

function onBind(params) {
  homepageSetting.value.content[props.selectedIndex].data.content[teacherIndex.value].userId = params.userId;
  homepageSetting.value.content[props.selectedIndex].data.content[teacherIndex.value].userName = params.userName;
  homepageSetting.value.content[props.selectedIndex].data.content[teacherIndex.value].title = params.title;
  homepageSetting.value.content[props.selectedIndex].data.content[teacherIndex.value].avatar = params.avatar;
}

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

const avatarUrl = ref('');
const teacherIndex  = ref(-1);
const imgCropModalVisible = ref(false);

function handleChange(info) {
  if (info.file.status === 'uploading') {
    return;
  }
  if (info.file.status === 'done') {
    const reader = new FileReader();
    reader.readAsDataURL(info.file.originFileObj);
    reader.onload = async (event) => {
      avatarUrl.value = event.target.result;
      imgCropModalVisible.value = true;
    };
  }
  if (info.file.status === 'error') {
    message.error('上传失败，请重试');
  }
}

async function onCrop(val) {
  loadings.value[teacherIndex.value] = true;
  const formData = new FormData();
  formData.append('file', val);
  formData.append('group', 'system');
  try {
    const res = await Api.file.add(formData)
    homepageSetting.value.content[props.selectedIndex].data.content[teacherIndex.value].avatar = res.uri;
  } finally {
    loadings.value[teacherIndex.value] = false;
  }
}

function unfold(index) {
  teacherIndex.value = index;
}

onMounted(() => {
  if (homepageSetting.value.content[props.selectedIndex].data.content.length > 0) {
    teacherIndex.value = 0;
  }
})
</script>

<template>
  <div class="p-20 flex flex-col">
    <div class="flex flex-col gap-24">
      <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px]">名师</div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">组件名称</div>
        <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.name" placeholder="请输入" show-count :maxlength="30" class="w-full" @blur="handleBlur"/>
      </div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">名师信息</div>
        <div class="flex flex-col gap-12">
          <div v-for="(_, index) in homepageSetting.content[selectedIndex].data.content" :key="index" class="px-12 py-8 rounded-[6px] border border-solid border-[#F0F0F0] bg-[rgba(0,0,0,0.02)] flex flex-col">
            <div class="flex justify-between items-center">
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">{{ `名师 ${index + 1}` }}</div>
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
            <div class="flex flex-col mt-12 gap-12" v-if="teacherIndex === index">
              <div class="flex flex-col gap-4">
                <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">关联教师</div>
                <a-button type="dashed" @click="openTeacherBindModal">关联</a-button>
              </div>
              <div class="flex flex-col gap-4">
                <a-tooltip arrow-point-at-center placement="bottomLeft" :overlayInnerStyle="{ width: '214px' }">
                  <template #title class="w-216">支持jpg, gif, png格式的图片，建议尺寸800×800px，大小不超过2MB</template>
                  <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 w-fit cursor-pointer">形象照</div>
                </a-tooltip>
                <a-upload
                  accept="image/jpeg,image/png,image/gif"
                  list-type="picture-card"
                  :max-count="1"
                  class="marketing-theme-teacher-uploader relative"
                  :show-upload-list="false"
                  :before-upload="beforeUpload"
                  @change="(info) => handleChange(info)"
                >
                  <img v-if="homepageSetting.content[selectedIndex].data.content[index].avatar !== ''" :src="homepageSetting.content[selectedIndex].data.content[index].avatar" alt=""/>
                  <div v-else>
                    <LoadingOutlined v-if="loadings[index]"></LoadingOutlined>
                    <PlusOutlined v-else></PlusOutlined>
                    <div class="ant-upload-text">上传</div>
                  </div>
                  <div class="absolute left-0 top-0 h-full w-100 bg-[rgba(0,0,0,0.45)] rounded-[8px] justify-center items-center opacity-0" :class="{ 'tw-hidden': homepageSetting.content[selectedIndex].data.content[index].avatar === '', 'flex hover:opacity-100': homepageSetting.content[selectedIndex].data.content[index].avatar !== '' }">
                    <div class="text-white text-[14px] font-normal leading-[22px]">重新上传</div>
                  </div>
                </a-upload>
              </div>
              <div class="flex flex-col gap-4">
                <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">讲师名</div>
                <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.content[index].userName" placeholder="请输入" show-count :maxlength="20" class="w-full"/>
              </div>
              <div class="flex flex-col gap-4">
                <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">头衔</div>
                <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.content[index].title" placeholder="请输入" show-count :maxlength="30" class="w-full"/>
              </div>
              <div class="flex flex-col gap-4">
                <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">自我介绍</div>
                <a-textarea v-model:value.trim="homepageSetting.content[selectedIndex].data.content[index].introduce" placeholder="请输入" show-count :maxlength="200" class="w-full"/>
              </div>
            </div>
            <div v-else class="flex mt-4 justify-center gap-4 items-center cursor-pointer" @click="unfold(index)">
              <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">展开</div>
              <img src="../../../../../img/themes/marketing/gray-down-arrow.svg" alt="">
            </div>
          </div>
          <a-button type="primary" ghost class="border-dashed" :icon="h(PlusOutlined)" @click="onAdd" :disabled="homepageSetting.content[selectedIndex].data.content.length === 10">{{ `添加名师（${homepageSetting.content[selectedIndex].data.content.length}/10）` }}</a-button>
        </div>
      </div>
    </div>
  </div>
  <TeacherBindModal
    v-model="teacherBindModalVisible"
    @ok="onBind"
  />
  <ImgCropModal
    v-model="imgCropModalVisible"
    :url="avatarUrl"
    @ok="onCrop"
  />
</template>

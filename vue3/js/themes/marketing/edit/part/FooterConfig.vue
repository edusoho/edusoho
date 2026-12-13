<script setup>
import {h, ref} from 'vue';
import {LoadingOutlined, PlusOutlined} from '@ant-design/icons-vue';
import {message} from 'ant-design-vue';
import Api from '../../../../../api';
import {open} from '../../../../common';

const props = defineProps({
  selectedIndex: Number,
});
const homepageSetting = defineModel('homepageSetting', {type: Object});
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

const bgColor = [
  '#021D43',
  '#FAFAFA',
];

function selectColor(color) {
  homepageSetting.value.content[props.selectedIndex].data.color = color;
}

function onAddCustomizeContent() {
  homepageSetting.value.content[props.selectedIndex].data.customizeContent.push({
    name: '',
    link: [
      {
        name: '',
        url: '',
      },
    ],
  });
}

function onAddLink(index) {
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[index].link.push({
    name: '',
    url: '',
  });
}

function onRemoveLink(contentIndex, linkIndex) {
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[contentIndex].link.splice(linkIndex, 1);
}

function onUp(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.customizeContent[index];
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[index] = homepageSetting.value.content[props.selectedIndex].data.customizeContent[index - 1];
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[index - 1] = contentTemp;
}

function onDown(index) {
  const contentTemp = homepageSetting.value.content[props.selectedIndex].data.customizeContent[index];
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[index] = homepageSetting.value.content[props.selectedIndex].data.customizeContent[index + 1];
  homepageSetting.value.content[props.selectedIndex].data.customizeContent[index + 1] = contentTemp;
}

function onRemove(index) {
  homepageSetting.value.content[props.selectedIndex].data.customizeContent.splice(index, 1);
}

const brandUriLoading = ref(false);
const qrCodeUriLoadings = ref([]);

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

function handleBrandChange(info) {
  if (info.file.status === 'uploading') {
    brandUriLoading.value = true;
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
        const res = await Api.file.add(formData);
        homepageSetting.value.content[props.selectedIndex].data.brandUri = res.uri;
      } finally {
        brandUriLoading.value = false;
      }
    };
  }
  if (info.file.status === 'error') {
    message.error('上传失败，请重试');
    brandUriLoading.value = false;
  }
}

function handleQrCodeChange(info, index) {
  if (info.file.status === 'uploading') {
    qrCodeUriLoadings.value[index] = true;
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
        const res = await Api.file.add(formData);
        homepageSetting.value.content[props.selectedIndex].data.qrCode[index].uri = res.uri;
      } finally {
        qrCodeUriLoadings.value[index] = false;
      }
    };
  }
  if (info.file.status === 'error') {
    message.error('上传失败，请重试');
    qrCodeUriLoadings.value[index] = false;
  }
}

function onAddQrCode() {
  homepageSetting.value.content[props.selectedIndex].data.qrCode.push({
    uri: '',
    name: '',
  });
  qrCodeUriLoadings.value.push(false);
}

function onRemoveQrCode(index) {
  homepageSetting.value.content[props.selectedIndex].data.qrCode.splice(index, 1);
}

function onRemoveQrCodeUri(index) {
  homepageSetting.value.content[props.selectedIndex].data.qrCode[index].uri = '';
}

function synchronizationFriendlyLink() {
  emit('synchronizationFriendlyLink');
}

function synchronizationQualifications() {
  emit('synchronizationQualifications');
}
</script>

<template>
  <div class="flex flex-col gap-24 p-20">
    <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-medium leading-[24px]">关于我们</div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">主题色配置</div>
      <div class="flex gap-12">
        <div v-for="color in bgColor"
             class="aspect-square h-58 w-58 rounded-[999px] border border-solid border-[#F0F0F0] cursor-pointer bg-[var(--my-color)] relative"
             :style="{ '--my-color': color }" @click="selectColor(color)">
          <div v-if="homepageSetting.content[selectedIndex].data.color === color"
               class="absolute left-0 top-0 w-full h-full flex items-center justify-center">
            <img v-if="homepageSetting.content[selectedIndex].data.color === '#021D43'" class="size-24"
                 src="../../../../../img/themes/marketing/white-selected.png" alt="">
            <img v-else-if="homepageSetting.content[selectedIndex].data.color === '#FAFAFA'" class="size-24"
                 src="../../../../../img/themes/marketing/black-selected.png" alt="">
          </div>
        </div>
      </div>
    </div>
    <div class="flex flex-col gap-8">
      <a-tooltip arrow-point-at-center placement="bottomLeft" :overlayInnerStyle="{ width: '214px' }">
        <template #title class="w-216">支持jpg, gif, png格式的图片，大小不超过2MB</template>
        <div
          class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 w-fit cursor-pointer">
          品牌展示
        </div>
      </a-tooltip>
      <a-upload
        accept="image/jpeg,image/png,image/gif"
        list-type="picture-card"
        :max-count="1"
        class="marketing-theme-footer-brand-uploader relative"
        :show-upload-list="false"
        :before-upload="beforeUpload"
        @change="(info) => handleBrandChange(info)"
      >
        <img v-if="homepageSetting.content[selectedIndex].data.brandUri !== ''"
             :src="homepageSetting.content[selectedIndex].data.brandUri" alt=""/>
        <div v-else>
          <LoadingOutlined v-if="brandUriLoading"></LoadingOutlined>
          <PlusOutlined v-else></PlusOutlined>
          <div class="ant-upload-text">上传</div>
        </div>
        <div
          class="absolute left-0 top-0 h-full w-80 bg-[rgba(0,0,0,0.45)] rounded-[8px] justify-center items-center opacity-0"
          :class="{ 'tw-hidden': homepageSetting.content[selectedIndex].data.brandUri === '', 'flex hover:opacity-100': homepageSetting.content[selectedIndex].data.brandUri !== '' }">
          <div class="text-white text-[14px] font-normal leading-[22px]">重新上传</div>
        </div>
      </a-upload>
    </div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">自定义模块</div>
      <div class="flex flex-col gap-12">
        <div v-for="(_, index) in homepageSetting.content[selectedIndex].data.customizeContent" :key="index"
             class="px-12 py-8 rounded-[6px] border border-solid border-[#F0F0F0] bg-[rgba(0,0,0,0.02)] flex flex-col gap-12">
          <div class="flex justify-between items-center">
            <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">{{
                `自定义模块 ${index + 1}`
              }}
            </div>
            <div class="flex gap-4">
              <img @click="onUp(index)" v-if="index !== 0"
                   class="size-22 rounded-[6px] p-3 cursor-pointer hover:bg-[rgba(0,0,0,0.06)]"
                   src="../../../../../img/themes/marketing/up.png" alt="">
              <img @click="onDown(index)"
                   v-if="index !== homepageSetting.content[selectedIndex].data.customizeContent.length - 1"
                   class="p-3 rounded-[6px] size-22 cursor-pointer hover:bg-[rgba(0,0,0,0.06)]"
                   src="../../../../../img/themes/marketing/down.png" alt="">
              <a-popconfirm
                placement="bottomRight"
                title="确认删除？"
                ok-text="删除"
                cancel-text="取消"
                @confirm="onRemove(index)"
              >
                <img v-if="homepageSetting.content[selectedIndex].data.customizeContent.length > 1"
                     class="p-3 size-22 cursor-pointer rounded-[6px] hover:bg-[rgba(0,0,0,0.06)]"
                     src="../../../../../img/themes/marketing/remove.png" alt="">
              </a-popconfirm>
            </div>
          </div>
          <div class="flex flex-col gap-4">
            <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">模块名称</div>
            <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.customizeContent[index].name"
                     placeholder="请输入" show-count :maxlength="6" class="w-full"/>
          </div>
          <div v-for="(_, linkIndex) in homepageSetting.content[selectedIndex].data.customizeContent[index].link">
            <div class="flex flex-col gap-4 group">
              <div class="flex items-center justify-between">
                <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">{{
                    `链接 ${linkIndex + 1}`
                  }}
                </div>
                <img v-if="homepageSetting.content[selectedIndex].data.customizeContent[index].link.length > 1"
                     class="size-16 tw-hidden group-hover:block cursor-pointer"
                     src="../../../../../img/themes/marketing/gray-remove.png" alt=""
                     @click="onRemoveLink(index, linkIndex)">
              </div>
              <div class="flex gap-4">
                <a-input
                  v-model:value.trim="homepageSetting.content[selectedIndex].data.customizeContent[index].link[linkIndex].name"
                  placeholder="名称" class="w-80"/>
                <a-input
                  v-model:value.trim="homepageSetting.content[selectedIndex].data.customizeContent[index].link[linkIndex].url"
                  placeholder="地址" class="grow"/>
              </div>
            </div>
          </div>
          <a-button type="dashed" :icon="h(PlusOutlined)" @click="onAddLink(index)"
                    :disabled="homepageSetting.content[selectedIndex].data.customizeContent[index].link.length === 10">
            {{ `添加链接（${homepageSetting.content[selectedIndex].data.customizeContent[index].link.length}/10）` }}
          </a-button>
        </div>
      </div>
      <a-button type="primary" ghost class="border-dashed" :icon="h(PlusOutlined)" @click="onAddCustomizeContent"
                :disabled="homepageSetting.content[selectedIndex].data.customizeContent.length === 3">
        {{ `添加自定义模块（${homepageSetting.content[selectedIndex].data.customizeContent.length}/3）` }}
      </a-button>
    </div>
    <div class="flex flex-col gap-12">
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">联系方式</div>
        <a-switch v-model:checked="homepageSetting.content[selectedIndex].data.displayContactInfo"/>
      </div>
      <template v-if="homepageSetting.content[selectedIndex].data.displayContactInfo" class="flex flex-col gap-12">
        <div class="flex flex-col gap-4">
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">邮箱</div>
          <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.email" placeholder="请输入邮箱"
                   class="w-full"/>
        </div>
        <div class="flex flex-col gap-4">
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">手机号</div>
          <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.phone" placeholder="请输入手机号"
                   class="w-full"/>
        </div>
        <div class="flex flex-col gap-4">
          <div class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px]">地址</div>
          <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.address" placeholder="请输入地址"
                   class="w-full"/>
        </div>
        <div class="flex flex-col gap-4">
          <a-tooltip arrow-point-at-center placement="bottomLeft" :overlayInnerStyle="{ width: '214px' }">
            <template #title class="w-216">最多3张，支持jpg, gif, png格式的图片，大小不超过2MB</template>
            <div
              class="text-[rgba(0,0,0,0.65)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 w-fit cursor-pointer">
              二维码
            </div>
          </a-tooltip>
          <div class="flex flex-col gap-9">
            <div v-for="(_, index) in homepageSetting.content[selectedIndex].data.qrCode">
              <div class="flex gap-9 group">
                <a-upload
                  accept="image/jpeg,image/png,image/gif"
                  list-type="picture-card"
                  :max-count="1"
                  class="marketing-theme-footer-qr-code-uploader relative"
                  :show-upload-list="false"
                  :before-upload="beforeUpload"
                  @change="(info) => handleQrCodeChange(info, index)"
                >
                  <img v-if="homepageSetting.content[selectedIndex].data.qrCode[index].uri !== ''"
                       :src="homepageSetting.content[selectedIndex].data.qrCode[index].uri" alt=""/>
                  <div v-else>
                    <LoadingOutlined v-if="qrCodeUriLoadings[index]"></LoadingOutlined>
                    <PlusOutlined v-else></PlusOutlined>
                    <div class="ant-upload-text">上传</div>
                  </div>
                  <div
                    class="absolute left-0 top-0 h-full w-77 bg-[rgba(0,0,0,0.45)] rounded-[8px] justify-center items-center opacity-0"
                    :class="{ 'tw-hidden': homepageSetting.content[selectedIndex].data.qrCode[index].uri === '', 'flex hover:opacity-100': homepageSetting.content[selectedIndex].data.qrCode[index].uri !== '' }"
                  >
                    <div class="text-white text-[14px] font-normal leading-[22px]"
                         @click.stop="onRemoveQrCodeUri(index)">
                      删除照片
                    </div>
                  </div>
                </a-upload>
                <div class="flex flex-col justify-between">
                  <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.qrCode[index].name"
                           placeholder="二维码名称" class="w-full"/>
                  <img v-if="homepageSetting.content[selectedIndex].data.qrCode.length > 1"
                       class="size-16 tw-hidden group-hover:block cursor-pointer"
                       src="../../../../../img/themes/marketing/gray-remove.png"
                       @click="onRemoveQrCode(index)"
                       alt="">
                </div>
              </div>
            </div>
            <a-button type="dashed" :icon="h(PlusOutlined)" @click="onAddQrCode()"
                      :disabled="homepageSetting.content[selectedIndex].data.qrCode.length === 3">
              {{ `添加二维码（${homepageSetting.content[selectedIndex].data.qrCode.length}/3）` }}
            </a-button>
          </div>
        </div>
      </template>
    </div>
    <div class="flex flex-col gap-8">
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">友情链接</div>
        <div class="rounded-[4px] flex items-center gap-5 p-3 hover:bg-[rgba(0,0,0,0.06)] cursor-pointer">
          <img class="size-16" src="../../../../../img/themes/marketing/reset-icon.png" alt="">
          <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]"
               @click="synchronizationFriendlyLink">更新
          </div>
        </div>
      </div>
      <a-button type="primary" ghost class="border-dashed"
                @click="open('/admin/v2/setting/navigation?type=friendlyLink')">去配置
      </a-button>
      <div class="text-[gba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">配置完成请点击右上角更新按钮</div>
    </div>
    <div class="flex flex-col gap-8">
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">经营资质</div>
        <div class="rounded-[4px] flex items-center gap-5 p-3 hover:bg-[rgba(0,0,0,0.06)] cursor-pointer">
          <img class="size-16" src="../../../../../img/themes/marketing/reset-icon.png" alt="">
          <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]"
               @clic="synchronizationQualifications">更新
          </div>
        </div>
      </div>
      <a-button type="primary" ghost class="border-dashed" @click="open('/admin/v2/setting/ugc/qualification')">去配置
      </a-button>
      <div class="text-[gba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">配置完成请点击右上角更新按钮</div>
    </div>
  </div>
</template>

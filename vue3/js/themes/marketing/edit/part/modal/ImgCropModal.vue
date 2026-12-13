<script setup>
import VueCropper from '../../../../../components/VueCropper.vue';
import {ref} from 'vue';

const modalVisible = defineModel();
const emit = defineEmits(['ok'])
const props = defineProps({
  url: {
    type: String,
    required: true
  },
})

const cropperInstance = ref();

function onReselect() {
  modalVisible.value = false;
}

function onSave() {
  const cropper = cropperInstance.value.cropper;
  const canvas = cropper.getCroppedCanvas();

  canvas.toBlob(async (blob) => {
    emit('ok', canvas.toDataURL('image/png'));
    modalVisible.value = false;
  });
}
</script>

<template>
  <a-modal
    v-model:open="modalVisible"
    title="裁剪图片"
    :centered="true"
    :width="810"
    :cancelText="'重新选择'"
    :okText="'保存图片'"
    @cancel="onReselect"
    @ok="onSave"
  >
    <vue-cropper ref="cropperInstance" :src="url" :aspectRatio="1/1" :width="762" :height="458"></vue-cropper>
  </a-modal>
</template>

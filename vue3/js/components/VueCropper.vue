<template>
  <div class="cropper-container" :style="{ width: width + 'px', height: height + 'px' }">
    <img class="mt-20 w-full h-full" id="cropper-image" :src="src"/>
  </div>
</template>

<script setup>
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'
import {ref, onMounted, watch} from 'vue';

const props = defineProps({
  src: {
    type: String,
    required: true
  },
  aspectRatio: {
    type: Number,
    required: true
  },
  width: {
    type: Number,
    required: true
  },
  height: {
    type: Number,
    required: true
  }
})

const cropper = ref()
onMounted(() => {
  const image = document.getElementById('cropper-image')
  cropper.value = new Cropper(image, {
    aspectRatio: props.aspectRatio,
    autoCropArea: 1,
    viewMode: 2,
    crop(event) {

    },
    zoom(event) {
      event.preventDefault();
    },
  })
})

watch(() => props.src, (value) => {
  cropper.value.replace(value);
})

defineExpose({
  cropper
})
</script>

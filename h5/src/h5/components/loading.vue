<template>
  <div class="loading">
    <div v-if="!transparent && !$slots.default" :class="classList" :style="sizeStyle" class="es-loading">
      <span class="spot" />
      <span class="spot" />
      <span class="spot" />
    </div>
    <div class="loading-mask" :class="{ 'loading-mask--transparent': transparent }" @touchstart="stopMove">
      <div v-if="$slots.default" class="loading-feedback">
        <slot />
      </div>
    </div>
  </div>
</template>

<script>
export default {
  props: {
    transparent: {
      type: Boolean,
      default: false,
    },
    type: {
      type: String,
      default: 'default',
    },
    color: {
      type: String,
      default: 'primary',
    },
    size: {
      type: String,
      default: '56px',
    },
  },
  data() {
    return {
      colorList: ['primary'],
      typeList: ['default'],
    };
  },
  computed: {
    classList() {
      let list = '';
      const colorExists = this.colorList.includes(this.color);
      const typeExists = this.typeList.includes(this.type);

      list = colorExists ? (list += ` ${this.color}`) : list;
      list = typeExists ? (list += ` ${this.type}`) : list;

      return list;
    },
    sizeStyle() {
      return {
        width: this.size,
        height: this.size,
      };
    },
  },
  methods: {
    stopMove(e) {
      e.preventDefault();
    },
  },
};
</script>

<style scoped>
.loading-mask--transparent {
  background-color: transparent;
}

.loading-feedback {
  width: 100%;
  max-width: 440px;
  padding: 56px 16px 0;
  box-sizing: border-box;
  margin: 0 auto;
}
</style>

<template>
  <div class="brush-exercise-directory-swipertab">
    <div class="brush-exercise-warp">
      <div class="brush-exercise-scroll">
        <button
          v-for="(item, index) in module"
          :key="index"
          :class="{ activeTag: index === activeIndex }"
          @click="checkedTab(item, index)"
          :disabled="disabled"
        >
          {{ item.type === 'chapter' ? $t('questionBank.exercises') : item.title }}
        </button>
      </div>
    </div>

    <!-- <van-tabs
      :border="false"
      @click="checkedTab"
      :ellipsis="false"
      @change="change"
    >
      <van-tab
        v-for="(item, index) in module"
        :title="item.title"
        :key="index"
        :disabled="disabled"
      ></van-tab>
    </van-tabs> -->
  </div>
</template>

<script>
import { createNamespacedHelpers } from 'vuex';
// import { throttle } from '@/utils/utils.js';
const { mapState } = createNamespacedHelpers('ItemBank');
export default {
  components: {},
  data() {
    return {
      disabled: false,
      timer: null,
      activeIndex: 0,
    };
  },
  computed: {
    ...mapState({
      module: state => state.ItemBankModules,
    }),
  },
  watch: {
    module(value) {
      if (value) {
        this.module.forEach((module, index) => {
          if (module.id === this.$route.query.moduleId) {
            this.checkedTab(module, index);
          }
        });
      }
    },
  },
  created() {
    if (this.module) {
      this.module.forEach((module, index) => {
        if (module.id === this.$route.query.moduleId) {
          this.checkedTab(module, index);
        }
      });
    }
  },
  methods: {
    checkedTab(item, index) {
      this.activeIndex = index;
      const data = {
        type: item.type,
        id: item.id,
      };
      this.$emit('changModule', data);
      this.change();
    },
    change() {
      this.disabled = true;
      if (this.timer) {
        clearTimeout(this.timer);
      }
      this.timer = setTimeout(() => {
        this.disabled = false;
      }, 300);
    },
  },
};
</script>

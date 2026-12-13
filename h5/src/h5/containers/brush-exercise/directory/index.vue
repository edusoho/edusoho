<template>
  <div class="brush-exercise-directory" style="background:#F5F5F5">
    <swiperTab v-show="modulesReadStatus === 'ready'" @changModule="changModule" />
    <e-loading-state
      v-if="modulesReadStatus !== 'ready'"
      layout="list"
      :status="modulesReadStatus"
      :empty-text="$t('questionBank.noModules')"
      :error-text="$t('loading.readFailed')"
    />
    <template v-if="list[moduleId]">
      <exam
        v-show="modulesReadStatus === 'ready' && currentType === 'assessment'"
        :exercise="list[moduleId].data"
        :isLoading="isLoading"
        :display-state="displayStates[moduleId] || 'pending'"
        @loadMore="loadMore"
        :finished="list[moduleId].finished"
      />
      <exercise
        v-show="modulesReadStatus === 'ready' && currentType === 'chapter'"
        :exercise="list[moduleId].data"
        :display-state="displayStates[moduleId] || 'pending'"
        :moduleId="moduleId"
        :exerciseId="exerciseId"
      />
    </template>
  </div>
</template>

<script>
import { mapState, mapActions } from 'vuex';
import swiperTab from './components/swiper-tab.vue';
import exam from './components/exam.vue';
import exercise from './components/exercise.vue';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import Api from '@/api';
import { getItemBankReadStatus } from '@/store/modules/item-bank-exercise';
const CHAPTER = 'chapter'; // 章节
const ASSESSMENT = 'assessment'; // 模拟卷
const defaultData = {
  data: [],
  paging: { limit: 10, offset: 0, total: 0 },
  finished: false,
};
const Assessments = {
  hasJoin: 'getMyItemBankAssessments',
  noJoin: 'getItemBankAssessments',
};
const Categories = {
  hasJoin: 'getMyItemBankCategories',
  noJoin: 'getItemBankCategories',
};
export default {
  components: {
    swiperTab,
    exam,
    exercise,
    ELoadingState,
  },
  data() {
    return {
      currentType: '',
      isLoading: true,
      moduleId: '',
      list: {},
      displayStates: {},
      moduleRequests: {},
      timer: null,
    };
  },
  props: {
    exerciseId: {
      type: Number,
      default: -1,
    },
  },
  computed: {
    ...mapState('ItemBank', {
      module: state => state.ItemBankModules,
      modulesRead: state => state.readStates.modules,
      isMember: state => state.ItemBankExercise.isMember,
      id: state => state.ItemBankExercise.id,
    }),
    modulesReadStatus() {
      return getItemBankReadStatus(this.modulesRead, this.exerciseId);
    },
    joinStatus() {
      if (this.isMember) {
        return 'hasJoin';
      }
      return 'noJoin';
    },
  },
  watch: {
    module: {
      handler: 'getData',
      immediate: true,
    },
  },
  created() {
    this.getData();
  },
  methods: {
    ...mapActions('ItemBank', ['getDirectoryModules']),
    getData(res) {
      if (res && res.length) {
        this.currentType = res[0].type;
        this.list[res[0].id] = JSON.parse(JSON.stringify(defaultData));
        this.moduleId = res[0].id;
        this.changeData(res[0].id);
      }
    },
    judegIsAll(ItemBankInfomation) {
      return (
        this.list[this.moduleId].data.length >= ItemBankInfomation.paging.total
      );
    },
    beginModuleRead(moduleId) {
      const requestId = (this.moduleRequests[moduleId] || 0) + 1;
      this.moduleRequests[moduleId] = requestId;
      this.$set(this.displayStates, moduleId, 'pending');
      return status => {
        if (this.moduleRequests[moduleId] === requestId) {
          this.$set(this.displayStates, moduleId, status);
        }
      };
    },
    // 获取模拟卷
    getMyItemBankAssessments(more = false) {
      const moduleId = this.moduleId;
      const joinStatus = this.joinStatus;
      if (
        // eslint-disable-next-line no-prototype-builtins
        this.list[moduleId].hasOwnProperty('isRequestCompile') &&
        !this.list[moduleId].isRequestCompile
      ) {
        return;
      }
      this.list[moduleId].isRequestCompile = false;
      this.isLoading = true;
      const finishRead = this.beginModuleRead(moduleId);

      const query = {
        exerciseId: Number(this.exerciseId),
        moduleId: Number(moduleId),
      };
      const params = {
        offset: this.list[moduleId].paging.offset,
        limit: this.list[moduleId].paging.limit,
      };
      Api[Assessments[joinStatus]]({ query, params })
        .then(res => {
          if (more) {
            this.list[moduleId].data = this.list[moduleId].data.concat(
              res.data,
            );
          } else {
            this.list[moduleId].data = res.data;
          }
          this.list[moduleId].finished = this.judegIsAll(res);
          if (!this.list[moduleId].finished) {
            this.list[moduleId].paging.offset = this.list[moduleId].data.length;
          }
          this.isLoading = false;
          this.list[moduleId].isRequestCompile = true;
          finishRead(this.list[moduleId].data.length ? 'ready' : 'empty');
          this.$forceUpdate();
        })
        .catch(err => {
          this.isLoading = false;
          finishRead('error');
          this.$toast(err.message);
        });
    },
    // 获取章节练习
    getMytemBankCategories() {
      const joinStatus = this.joinStatus;
      const moduleId = this.moduleId;
      this.isLoading = true;
      const finishRead = this.beginModuleRead(moduleId);
      const query = {
        exerciseId: Number(this.exerciseId),
        moduleId: Number(moduleId),
      };
      Api[Categories[joinStatus]]({ query })
        .then(res => {
          this.list[moduleId].data = res;
          this.isLoading = false;
          finishRead(res.length ? 'ready' : 'empty');
        })
        .catch(err => {
          this.isLoading = false;
          finishRead('error');
          this.$toast(err.message);
        });
    },
    // 请求数据
    changeData() {
      this.currentType === CHAPTER
        ? this.getMytemBankCategories()
        : this.getMyItemBankAssessments();
    },
    changModule(data) {
      this.currentType = data.type;
      this.moduleId = data.id;
      // 保留数据缓存
      if (this.list[data.id]) {
        return;
      }
      this.list[data.id] = JSON.parse(JSON.stringify(defaultData));
      this.changeData(data.id);
    },
    loadMore() {
      if (this.timer) {
        clearTimeout(this.timer);
      }
      this.timer = setTimeout(() => {
        if (!this.list[this.moduleId].finished && !this.isLoading) {
          this.getMyItemBankAssessments(true);
        }
      }, 300);
    },
  },
};
</script>

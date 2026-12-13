<!-- 试看页 -->
<template>
  <div class="course-detail try">
    <e-loading v-if="isLoading" />
    <detail-head v-if="initialized && taskId" :course-set="details.courseSet" />

    <directory
      v-if="initialized && hasDirectoryData"
      :hidde-title="true"
      :course-items="details.courseItems"
    />
  </div>
</template>
<script>
import Directory from './detail/directory';
import DetailHead from './detail/head';
import { mapState, mapMutations } from 'vuex';
import * as types from '@/store/mutation-types';
import { Toast } from 'vant';
import { getSourceGoodsQuery } from '@/utils/source-goods-course';

export default {
  components: {
    Directory,
    DetailHead,
  },
  data() {
    return {
      initialized: false,
    };
  },
  computed: {
    ...mapState('course', {
      details: state => state.details,
      selectedPlanId: state => state.selectedPlanId,
      taskId: state => state.taskId,
      courseLessons: state => state.courseLessons,
    }),
    ...mapState({
      isLoading: state => state.isLoading,
    }),
    // 是否拥有可渲染的目录数据
    hasDirectoryData() {
      return (
        this.details &&
        this.details.courseItems &&
        this.details.courseItems.length > 0
      );
    },
    // 当前任务类型
    sourceType() {
      return this.$route.query.sourceType || 'img';
    },
  },
  watch: {
    // 监听路由 taskId 变化,同步 Vuex 让 detail-head 重新初始化播放器
    '$route.query.taskId': {
      handler(taskId) {
        if (taskId && Number(taskId) !== this.taskId) {
          this.setSourceType({
            sourceType: this.sourceType,
            taskId: Number(taskId),
          });
          this.$nextTick(() => {
            this.checkTaskExists();
          });
        }
      },
    },
    // 监听 selectedPlanId 变化(数据加载完成),确认目标 task 存在
    selectedPlanId: {
      immediate: true,
      handler() {
        if (this.initialized) {
          this.checkTaskExists();
        }
      },
    },
  },
  async created() {
    const { courseId, taskId, sourceType } = this.$route.query;
    const fromGoodsId = getSourceGoodsQuery(this.$route).fromGoodsId;

    // 缺关键参数 → 提示并返回首页
    if (!courseId || !taskId) {
      Toast(this.$t('goods.pleaseJoinTheCourses'));
      this.returnToSourceGoods();
      return;
    }

    // 1) 优先复用 Vuex 中已存在的课程数据(从商品页跳转过来时已加载)
    const hasLoadedData =
      Number(this.selectedPlanId) === Number(courseId) &&
      this.courseLessons &&
      this.courseLessons.length > 0 &&
      (
        fromGoodsId
          ? Number(this.details.sourceGoods && this.details.sourceGoods.id) === fromGoodsId
          : !this.details.sourceGoods
      );

    if (!hasLoadedData) {
      // 2) 直接打开 URL(刷新/分享)时主动加载;试看页不拉学习进度,避免游客触发 401
      try {
        await this.$store.dispatch('course/getCourse', {
          courseId: Number(courseId),
          fromGoodsId,
        });
      } catch (e) {
        Toast(this.$t('goods.pleaseJoinTheCourses'));
        this.returnToSourceGoods();
        return;
      }
    }

    if (!this.checkSourceGoodsAccess()) {
      return;
    }

    // 3) 数据加载完成后再设置 sourceType,避免 detail-head 初始化时数据为空
    this.setSourceType({
      sourceType: sourceType || this.sourceType,
      taskId: Number(taskId),
    });

    if (!this.checkTaskExists()) {
      return;
    }

    this.initialized = true;
  },
  beforeRouteLeave(to, from, next) {
    this.$store.commit(`course/${types.SET_SOURCETYPE}`, {
      sourceType: 'img',
      taskId: 0,
    });
    next();
  },
  methods: {
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),
    returnToSourceGoods() {
      const fromGoodsId = getSourceGoodsQuery(this.$route).fromGoodsId;
      const sourceGoods = this.details && this.details.sourceGoods;
      const hasValidSource =
        fromGoodsId &&
        sourceGoods &&
        sourceGoods.valid &&
        Number(sourceGoods.id) === fromGoodsId;
      this.$router.replace({
        path: hasValidSource ? `/goods/${fromGoodsId}/show` : '/',
      });
    },
    checkSourceGoodsAccess() {
      const sourceGoods = this.details && this.details.sourceGoods;
      if (!sourceGoods || !sourceGoods.valid) {
        return true;
      }

      if (
        sourceGoods.status !== 'published' ||
        this.details.status !== 'published'
      ) {
        this.returnToSourceGoods();
        return false;
      }

      if (!this.$store.state.token && !Number(this.details.allowAnonymousPreview)) {
        this.$router.replace({
          name: 'login',
          query: {
            redirect: this.$route.fullPath,
          },
        });
        return false;
      }

      return true;
    },
    checkTaskExists() {
      if (!this.selectedPlanId || !this.taskId) return true;
      // Vuex 中 taskId 为 Number,URL query 为 String,统一转 Number 比较
      const targetId = Number(this.taskId);
      if (Number.isNaN(targetId)) return true;

      // 递归在 courseLessons(可能含 chapter / unit / lesson 三种节点,lesson 下还嵌套 tasks)中查找目标 taskId
      const found = (nodes) =>
        (nodes || []).some(node => {
          if (Number(node.id) === targetId) return true;
          if (Array.isArray(node.tasks)) return found(node.tasks);
          return false;
        });

      if (!found(this.courseLessons)) {
        Toast(this.$t('goods.pleaseJoinTheCourses'));
        this.returnToSourceGoods();
        return false;
      }

      return true;
    },
  },
};
</script>

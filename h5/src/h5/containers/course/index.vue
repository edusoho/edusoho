<template>
  <div class="course-detail">
    <e-loading v-if="isLoading || !isCourseReady" :transparent="isCourseReady">
      <e-loading-state
        v-if="!isCourseReady"
        :status="entryReadState"
        layout="page"
        :error-text="$t('loading.readFailed')"
      />
    </e-loading>
    <join-after v-if="isCourseReady" :details="details" />
  </div>
</template>

<script>
import joinAfter from './join-after.vue';
import { mapState, mapActions, mapMutations } from 'vuex';
import { Dialog, Toast } from 'vant';
import * as types from '@/store/mutation-types';
import Api from '@/api';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import {
  buildSourceCourseGoodsRoute,
  getSourceGoodsQuery,
} from '@/utils/source-goods-course';

export default {
  components: {
    joinAfter,
    ELoadingState,
  },

  data() {
    return {
      isCourseReady: false,
      entryReadState: 'pending',
      entryReadRequestId: 0,
    };
  },

  computed: {
    ...mapState('course', {
      details: state => state.details,
    }),

    ...mapState({
      isLoading: state => state.isLoading,
    })
  },

  provide() {
    return {
      getDetailsContent: this.getData,
    }
  },

  watch: {
    $route(to, from) {
      this.getData();
    }
  },

  created() {
    this.getData();
  },

  mounted() {
    // 如果是直接打开任务的请求，在数据加载完成后自动跳转
    if (this.$route.meta.autoOpenTask && this.$route.params.taskId) {
      console.log('自动打开任务');
      // 等待数据加载完成后再执行自动跳转
      this.waitForDataAndAutoOpen();
    }
  },

  methods: {
    ...mapActions('course', ['getCourseLessons']),

    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
      setOptimizationCourseLessons: types.GET_OPTIMIZATION_COURSE_LESSONS,
    }),

    async getData() {
      this.isCourseReady = false;
      this.entryReadState = 'pending';
      const requestId = ++this.entryReadRequestId;

      try {
        const res = await this.getCourseLessons({
          courseId: this.$route.params.id,
          fromGoodsId: getSourceGoodsQuery(this.$route).fromGoodsId,
        });

        if (await this.handleSourceGoodsAccess(res)) {
          return;
        }

        if (!res.member && !Number(res.parentId)) {
          this.$router.push({
            path: `/goods/${res.goodsId}/show`
          });

          return;
        }

        if (res.contract?.sign !== 'no' && res.member && res.member.isContractSigned == 0) {
          this.isCourseReady = true;
          this.signContractConfirm(res)

          return
        }

        this.isCourseReady = true;
      } catch (err) {
        if (requestId === this.entryReadRequestId) this.entryReadState = 'error';
        Toast.fail(err.message);
      }
    },

    async handleSourceGoodsAccess(course) {
      const sourceGoods = course.sourceGoods;
      if (!sourceGoods || !sourceGoods.valid) {
        return false;
      }

      if (sourceGoods.status && sourceGoods.status !== 'published') {
        this.$router.replace({
          path: `/goods/${sourceGoods.id}/show`,
        });
        return true;
      }

      if (course.status && course.status !== 'published') {
        this.$router.replace({
          path: `/goods/${sourceGoods.id}/show`,
        });
        return true;
      }

      if (sourceGoods.isLogin && sourceGoods.isMember) {
        return false;
      }

      const courseGoodsRoute = buildSourceCourseGoodsRoute({
        courseGoodsId: course.courseGoodsId || course.goodsId,
        fromGoodsId: sourceGoods.id,
      });

      if (courseGoodsRoute) {
        this.$router.replace(courseGoodsRoute);
        return true;
      }

      this.$router.replace({
        path: `/goods/${sourceGoods.id}/show`,
      });
      return true;
    },

    signContractConfirm(res) {
      const { id, goodsKey, name } = res.contract

      Dialog.confirm({
        title: this.$t('contract.signContractTitle'),
        message: this.$t('contract.signContractTips', { name }),
        confirmButtonText: this.$t('contract.sign'),
        cancelButtonText: this.$t('contract.cancel')
      }).then(() => {
        this.$router.push({ name: 'signContract', params: { id, goodsKey } })
      }).catch(() => {
        if (res.contract.sign === 'required') {
          this.$router.go(-1)
        }
      });
    },

    // 获取加入后课程目录和学习状态
    getJoinAfter() {
      this.getJoinAfterDetail({
        courseId: this.$route.params.id,
      }).catch(err => {
        this.$toast.fail(err.message);
      });
    },

    // 等待数据加载完成并自动打开任务
    async waitForDataAndAutoOpen() {
      // 等待课程数据加载完成
      const maxWaitTime = 20000; // 最大等待20秒
      const checkInterval = 500; // 每500ms检查一次
      let waitTime = 0;

      const checkDataLoaded = () => {
        return new Promise((resolve) => {
          const interval = setInterval(() => {
            waitTime += checkInterval;
            
            // 检查当前课程详情是否已加载
            if (
              this.isCourseReady &&
              this.details &&
              Number(this.details.id) === Number(this.$route.params.id)
            ) {
              clearInterval(interval);
              resolve(true);
            } else if (waitTime >= maxWaitTime) {
              clearInterval(interval);
              resolve(false);
            }
          }, checkInterval);
        });
      };

      const dataLoaded = await checkDataLoaded();
      if (dataLoaded) {
        // 数据加载完成，执行自动跳转
        this.$nextTick(() => {
          this.autoOpenTask();
        });
      } else {
        Toast('数据加载超时，请稍后重试');
      }
    },

    // 自动打开指定任务
    async autoOpenTask() {
      const taskId = this.$route.params.taskId;
      const courseId = this.$route.params.id;
      
      if (!taskId) return;

      try {
        // 获取任务信息
        const taskData = await Api.getCourseData({
          query: {
            courseId: courseId,
            taskId: taskId
          }
        });

        if (taskData && taskData.status === 'published') {
          // 设置当前学习任务
          this.$store.commit(`course/${types.GET_NEXT_STUDY}`, {nextTask: taskData});
          
          // 根据任务类型进行相应的跳转
          this.handleTaskJump(taskData);
        } else {
          Toast('任务暂未发布或不存在');
        }
      } catch (error) {
        console.error('获取任务信息失败:', error);
        Toast('获取任务信息失败');
      }
    },

    // 处理任务跳转
    handleTaskJump(task) {
      const courseId = this.$route.params.id;
      console.log('handleTaskJump', task);
      switch (task.type) {
        case 'video':
          this.setSourceType({
            sourceType: 'video',
            taskId: task.id,
          });
          break;
        case 'audio':
          this.setSourceType({
            sourceType: 'audio',
            taskId: task.id,
          });
          break;
        case 'ppt':
          this.setSourceType({
            sourceType: 'ppt',
            taskId: task.id,
          });
          break;
        case 'text':
        case 'doc':
          this.$router.push({
            name: 'course_web',
            query: {
              courseId: courseId,
              taskId: task.id,
              type: task.type,
              ...getSourceGoodsQuery(this.$route),
            },
          });
          break;
        case 'live':
          const nowDate = new Date();
          const endDate = new Date(task.endTime * 1000);
          let replay = false;
          if (nowDate > endDate) {
            if (
              task.activity &&
              task.activity.replayStatus === 'videoGenerated'
            ) {
              if (task.mediaSource === 'self') {
                this.setSourceType({
                  sourceType: 'video',
                  taskId: task.id,
                });
              } else {
                // 处理外部链接
                window.open(task.courseUrl, '_blank');
              }
              return;
            } else if (
              task.activity &&
              task.activity.replayStatus === 'ungenerated'
            ) {
              Toast('暂无回放');
              return;
            } else {
              replay = true;
            }
          }

          this.$router.push({
            name: 'live',
            query: {
              courseId: courseId,
              taskId: task.id,
              type: task.type,
              title: task.title,
              replay,
              ...getSourceGoodsQuery(this.$route),
            },
          });
          break;
        case 'testpaper':
          const testId = task.activity.testpaperInfo.testpaperId;
          this.$router.push({
            name: 'testpaperIntro',
            query: {
              testId: testId,
              targetId: task.id,
            },
          });
          break;
        case 'homework':
          this.$router.push({
            name: 'homeworkIntro',
            query: {
              courseId: courseId,
              taskId: task.id,
            },
          });
          break;
        case 'exercise':
          this.$router.push({
            name: 'exerciseIntro',
            query: {
              courseId: courseId,
              taskId: task.id,
            },
          });
          break;
        default:
          // 处理其他类型或外部链接
          if (task.courseUrl) {
            window.open(task.courseUrl, '_blank');
          } else {
            Toast('不支持的任务类型');
          }
      }
    }
  },

  beforeRouteEnter(to, from, next) {
		if (to.name === 'course' && from.name === 'testpaperResult' || to.name === 'course' && from.name === 'testpaperIntro') {
			window.location.reload();
		}
    next();
  },

  beforeRouteLeave(to, from, next) {
    this.setSourceType({
      sourceType: 'img',
      taskId: 0
    });
    this.setOptimizationCourseLessons([])
    next();
  }
};
</script>

<template>
  <van-overlay :show="show" :z-index="9999">
    <div class="finish-dialog ">
      <div class="finish-dialog-content clearfix">
        <div class="finish-dialog-top">
          <img class="finish-dialog-img" src="static/images/reportDialog.png" />
          <div class="finish-dialog-top--text">{{ $t('courseLearning.learningCompletion') }}</div>
        </div>
        <div class="finish-dialog-close" @click="closeFinishDialog">
          <i class="iconfont icon-guanbi"></i>
        </div>
        <div class="progress-bar">
          <div class="progress-bar__content">
            <div :style="{ width: rate }" class="progress-bar__rate"></div>
          </div>
          <div class="progress-bar__text">{{ rate }}</div>
        </div>
        <p class="finish-dialog-text">{{ $t('courseLearning.congratulationsOnCompletion') }}</p>
        <template>
          <p class="text-overflow">{{ title }}</p>
          <div class="finish-dialog-btn" @click="goNextTask">{{ $t('courseLearning.nextLesson') }}</div>
        </template>
      </div>
    </div>
  </van-overlay>
</template>

<script>
import Api from '@/api';
import copyUrl from '@/mixins/copyUrl';
import { mapMutations, mapState } from 'vuex';
import * as types from '@/store/mutation-types';
import { Toast } from 'vant';
import { getSourceGoodsQuery } from '@/utils/source-goods-course';
export default {
  name: 'finish-dialog',
  mixins: [copyUrl],
  inject: ['reload'],
  data() {
    return {
      show: true,
      path: '',
    };
  },
  props: {
    finishResult: {
      type: Object,
      default() {
        return {};
      },
    },
    courseId: {
      type: String,
      default: '',
    },
  },
  computed: {
    ...mapState('course', {
      allTask: state => state.allTask,
    }),
    rate() {
      if (!this.finishResult) {
        return '0%';
      }
      return `${parseInt(this.finishResult.completionRate)}%`;
    },
    title() {
      if (!this.finishResult) {
        return '';
      }
      return this.allTask[this.finishResult.result.courseTaskId].title;
    },
  },
  created() {
    this.path = this.$route.path;
  },
  methods: {
    sourceGoodsQuery() {
      return getSourceGoodsQuery(this.$route);
    },
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),
    goNextTask() {
      if (!this.finishResult.nextTask) {
        Toast('没有下一课');
        this.show = false;
        return;
      }
      const params = {
        courseId: this.courseId,
        taskId: this.finishResult.nextTask.id,
      };
      Api.getCourseData({ query: params }).then(res => {
        this.toLearnTask(res);
      });
    },
    // 跳转到task
    toLearnTask(task) {
      // 课程再创建阶段或者和未发布状态
      if (task.status === 'create') {
        Toast('课时创建中，敬请期待');
        return;
      }
      const nextTask = {
        id: task.id,
      };
      // 更改store中的当前学习
      this.$store.commit(`course/${types.GET_NEXT_STUDY}`, { nextTask });
      this.showTypeDetail(task);
      this.show = false;
      this.setSourceType({
        sourceType: 'img',
        taskId: task.id,
      });
    },
    showTypeDetail(task) {
      if (task.status !== 'published') {
        Toast('敬请期待');
        return;
      }
      switch (task.type) {
        case 'video':
          this.playVedio(task);
          break;
        case 'audio':
          this.playAudio(task);
          break;
        case 'text':
        case 'ppt':
        case 'doc':
          this.$router.push({
            name: 'course_web',
            query: {
              courseId: this.courseId,
              taskId: task.id,
              type: task.type,
              backUrl: `/course/${this.courseId}`,
              ...this.sourceGoodsQuery(),
            },
          });
          this.reload();
          break;
        case 'live':
          // eslint-disable-next-line no-case-declarations
          const nowDate = new Date();
          // eslint-disable-next-line no-case-declarations
          const endDate = new Date(task.endTime * 1000);
          // const startDate = new Date(task.startTime * 1000);
          // eslint-disable-next-line no-case-declarations
          let replay = false;
          if (nowDate > endDate) {
            if (
              task.activity &&
              task.activity.replayStatus === 'videoGenerated'
            ) {
              // 本站文件
              if (task.mediaSource === 'self') {
                this.setSourceType({
                  sourceType: 'video',
                  taskId: task.id,
                });
              } else {
                this.copyPcUrl(task.courseUrl);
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
              courseId: this.courseId,
              taskId: task.id,
              type: task.type,
              title: task.title,
              replay,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'testpaper':
          // eslint-disable-next-line no-case-declarations
          const testId = task.activity.testpaperInfo.testpaperId;
          this.$router.push({
            name: 'testpaperIntro',
            query: {
              testId: testId,
              targetId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'homework':
          this.$router.push({
            name: 'homeworkIntro',
            query: {
              courseId: this.courseId,
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'exercise':
          this.$router.push({
            name: 'exerciseIntro',
            query: {
              courseId: this.courseId,
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        default:
          this.copyPcUrl(task.courseUrl);
      }
    },
    playVedio(task) {
      if (task.mediaSource === 'self') {
        const path = `/course/${this.courseId}`;
        if (this.$route.path === path) {
          this.setSourceType({
            sourceType: 'video',
            taskId: task.id,
          });
        } else {
          this.$router.push({
            path: path,
            query: {
              sourceType: 'video',
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
        }
      } else {
        this.copyPcUrl(task.courseUrl);
      }
    },
    playAudio(task) {
      const path = `/course/${this.courseId}`;
      if (this.$route.path === path) {
        this.setSourceType({
          sourceType: 'audio',
          taskId: task.id,
        });
      } else {
        this.$router.push({
          path: path,
          query: {
            sourceType: 'audio',
            taskId: task.id,
            ...this.sourceGoodsQuery(),
          },
        });
      }
    },
    closeFinishDialog() {
      this.show = false;
      this.$emit('closeFinishDialog');
    },
  },
};
</script>

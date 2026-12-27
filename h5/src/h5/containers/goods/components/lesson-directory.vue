<template>
  <div>
    <div
      v-for="(lessonItem, lessonIndex) in lesson"
      :key="lessonIndex"
      class="lesson-directory"
      style="margin-left: 0; width: 100%; box-sizing: border-box;"
    >
      <div
        :id="lessonItem.tasks[lessonItem.index].id"
        :class="{ 'py-16': showPaddingY(lessonItem.tasks[lessonItem.index].videoMaxLevel), 'zb-ks': doubleLine(lessonItem.tasks[lessonItem.index]) }"
        class="lesson-title flex justify-between items-center relative px-12"
        :aria-disabled="!taskEntryReady || null"
        @click="
          lessonCellClick(
            lessonItem.tasks[lessonItem.index],
            lessonIndex,
            lessonItem.index,
          )
        "
      >
        <div class="lesson-title-r">
          <div class="lesson-title-des">
            <!-- 非直播考试-->
            <div
              v-if="!doubleLine(lessonItem.tasks[lessonItem.index])"
              class="bl l22"
            >
              <span
                :class="{
                  lessonactive:
                    currentTask == lessonItem.tasks[lessonItem.index].id,
                }"
                class="ks py-8" style="display: flex; align-items: center;"
              >
                <span v-if="showQualityLabel && lessonItem.tasks[lessonItem.index].videoMaxLevel === '2k'" class="px-8 text-white text-12 font-medium bg-black bg-opacity-80" style="padding-top: 3px; padding-bottom: 3px; line-height: 12px; border-bottom-left-radius: 8px; border-top-right-radius: 8px; height: fit-content;">2K 优享</span>
                <span v-if="showQualityLabel && lessonItem.tasks[lessonItem.index].videoMaxLevel === '4k'" class="px-8 text-[#492F0B] text-12 font-medium bg-gradient-to-l from-[#F7D27B] to-[#FCEABE] mr-8 h-fit" style="padding-top: 3px; padding-bottom: 3px; line-height: 12px; border-bottom-left-radius: 8px; border-top-right-radius: 8px; height: fit-content;">4K 臻享</span>
                <span
                  v-if="isTry(lessonItem.tasks[lessonItem.index])"
                  class="tryLes"
                  >{{ $t('goods.preview') }}</span
                >
                <span
                  v-if="isFree(lessonItem.tasks[lessonItem.index])"
                  class="freeAdmission"
                  >{{ $t('goods.free') }}</span
                >
                <i
                  :class="iconfont(lessonItem.tasks[lessonItem.index])"
                  class="iconfont"
                />
                <div>
                {{
                  Number(lessonItem.tasks[lessonItem.index].isOptional)
                    ? ''
                    : $t('goods.lesson')
                }}{{
                  Number(lessonItem.tasks[lessonItem.index].isOptional)
                    ? lessonItem.title
                    : `${lessonItem.tasks[lessonItem.index].number}:${
                        lessonItem.title
                      }`
                }}
                </div>
              </span>
            </div>

            <!-- 直播或者考试-->
            <div
              v-if="doubleLine(lessonItem.tasks[lessonItem.index])"
              class="bl"

            >
              <div class="block-inline" style="display: flex; flex-direction: column;">
                <span
                  :class="{
                    lessonactive:
                      currentTask == lessonItem.tasks[lessonItem.index].id,
                  }"
                  class="bl ks"
                >
                  <span
                    v-if="isTry(lessonItem.tasks[lessonItem.index])"
                    class="tryLes"
                    >{{ $t('goods.preview') }}</span
                  >
                  <span
                    v-if="isFree(lessonItem.tasks[lessonItem.index])"
                    class="freeAdmission"
                    >{{ $t('goods.free') }}</span
                  >
                  <i
                    :class="iconfont(lessonItem.tasks[lessonItem.index])"
                    class="iconfont"
                  />
                  {{
                    Number(lessonItem.tasks[lessonItem.index].isOptional)
                      ? ''
                      : $t('goods.lesson')
                  }}{{
                    Number(lessonItem.tasks[lessonItem.index].isOptional)
                      ? lessonItem.title
                      : `${lessonItem.tasks[lessonItem.index].number}:${
                          lessonItem.title
                        }`
                  }}
                </span>
                <span class="bl zbtime">
                  <span
                    class="whitespace-nowrap"
                    :class="[liveClass(lessonItem.tasks[lessonItem.index])]"
                    >{{
                      lessonItem.tasks[lessonItem.index] | filterTaskTime
                    }}</span
                  >
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- 时长 -->
        <div class="lesson-title-l">
          <span
            class="elective-tag"
            v-if="Number(lessonItem.tasks[lessonItem.index].isOptional)"
          >
            {{ $t('goods.optional') }}
          </span>
          <span v-if="lessonItem.tasks[lessonItem.index].type != 'live'">{{
            lessonItem.tasks[lessonItem.index] | filterTaskTime
          }}</span>
          <i
            :class="studyStatus(lessonItem.tasks[lessonItem.index])"
            class="iconfont"
          />
        </div>
      </div>

      <!-- task任务 -->
      <div v-if="lessonItem.tasks.length > 1" class="lesson-items">
        <div
          v-for="(taskItem, taskIndex) in lessonItem.tasks"
          :key="taskIndex"
          :id="taskItem.id"
          :aria-disabled="!taskEntryReady || null"
          @click="lessonCellClick(taskItem, lessonIndex, taskIndex)"
        >
          <div class="litem" v-if="showTask(taskItem, taskIndex)">
            <div
              :class="{ lessonactive: currentTask == Number(taskItem.id) }"
              class="litem-r" style="display: flex;"
            >
              <span v-if="isTry(taskItem)" class="tryLes">{{ $t('goods.preview') }}</span>
              <span v-if="isFree(taskItem)" class="freeAdmission">{{ $t('goods.free') }}</span>
              <i :class="iconfont(taskItem)" class="iconfont" />
              <div>
              {{ Number(taskItem.isOptional) ? '' : $t('goods.lesson')
              }}{{
                Number(taskItem.isOptional)
                  ? taskItem.title
                  : `${taskItem.number}:${taskItem.title}`
              }}
              </div>
            </div>
            <div v-if="showTask(taskItem, taskIndex)" class="litem-l clearfix">
              <span :class="[liveClass(taskItem)]">{{
                taskItem | filterTaskTime
              }}</span>
              <i :class="studyStatus(taskItem)" class="iconfont" />
            </div>
          </div>
        </div>
      </div>
    </div>
    <div v-if="isNoData" class="noneItem">
      <img src="static/images/none.png" class="notask" />
      <p>{{ $t('goods.thereIsNoClassYet') }}</p>
    </div>
  </div>
</template>
<script>
import redirectMixin from '@/mixins/saveRedirect';
import copyUrl from '@/mixins/copyUrl';
import { mapMutations } from 'vuex';
import * as types from '@/store/mutation-types';
import { Toast } from 'vant';
import {
  getExternalSourceGoodsId,
  getSourceGoodsQuery,
  isSourceGoodsUserLoggedIn,
} from '@/utils/source-goods-course';
import { closedToast } from '@/utils/on-status.js';

export default {
  name: 'LessonDirectory',
  mixins: [redirectMixin, copyUrl],
  props: {
    planCourse: { type: Object, default: null },
    lesson: {
      type: Array,
      default: () => [],
    },
    errorMsg: {
      type: String,
      default: '',
    },
    taskId: {
      type: Number,
      default: -1,
    },
    taskNumber: {
      type: Number,
      default: -1,
    },
    unitNum: {
      type: Number,
      default: -1,
    },
    goods: {
      type: Object,
      default: () => {}
    }
  },
  data() {
    return {
      currentTask: '',
    };
  },
  watch: {
    taskId: {
      handler: 'getTaskId',
      immediate: true,
    },
    details(value) {
      console.log(value);
    },
  },
  computed: {
    videoQualityLabelEnabled() {
      return Number(this.$store.state.courseSettings?.video_quality_label_enabled ?? 1);
    },
    showQualityLabel() {
      return Boolean(this.videoQualityLabelEnabled);
    },
    taskEntryReady() {
      return !this.planCourse || this.planCourse.canOpenTask();
    },
    details() {
      return this.planCourse ? this.planCourse.details : this.$store.state.course.details;
    },
    joinStatus() {
      return this.planCourse ? this.details.member : this.$store.state.course.joinStatus;
    },
    selectedPlanId() {
      return this.planCourse ? this.details.id : this.$store.state.course.selectedPlanId;
    },
    hasLesson() {
      return this.lesson.length > 0;
    },
    isNoData() {
      // 在当前章下无节且无课时才显示
      return this.taskNumber === 0 && this.unitNum === 0;
    },
  },
  mounted() {
    if (Object.keys(this.$route.query).length) {
      const { sourceType, taskId } = this.$route.query;
      this.setSourceType({
        sourceType: sourceType,
        taskId: taskId,
      });
    }
  },
  methods: {
    sourceGoodsQuery() {
      return getSourceGoodsQuery(this.$route);
    },
    sourceGoodsId() {
      return getExternalSourceGoodsId(this.$route, this.goods && this.goods.id);
    },
    hasValidSourceGoods() {
      const sourceGoodsId = this.sourceGoodsId();
      const sourceGoods = this.details && this.details.sourceGoods;

      return !!(
        sourceGoodsId &&
        sourceGoods &&
        sourceGoods.valid &&
        Number(sourceGoods.id) === Number(sourceGoodsId)
      );
    },
    sourceGoodsJoinToast() {
      const sourceGoods = this.details && this.details.sourceGoods;
      const sourceGoodsType = sourceGoods && sourceGoods.type === 'classroom'
        ? this.$t('goods.classroom')
        : this.$t('goods.course');

      Toast(this.$t('goods.pleaseJoinFirstStudyTarget', { target: sourceGoodsType }));
    },
    goLogin() {
      const method = this.hasValidSourceGoods() ? 'replace' : 'push';

      return this.$router[method]({
        name: 'login',
        query: {
          redirect: this.$route.fullPath,
        },
      });
    },
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),
    isFree(task) {
      if (Number(task.isFree)) {
        return true;
      }
      return false;
    },
    isTry(task) {
      if (this.isFree(task)) {
        return false;
      }
      if (
        this.details.tryLookable &&
        Number(this.details.tryLookable) &&
        task.type === 'video' &&
        task.activity &&
        task.activity.mediaStorage === 'cloud'
      ) {
        return true;
      }
      return false;
    },
    // 获取lesson位置
    getTaskId() {
      this.currentTask = this.taskId;
    },
    showPaddingY(videoMaxLevel) {
      return this.showQualityLabel && (videoMaxLevel === '2k' || videoMaxLevel === '4k');
    },
    // 直播双行显示判断
    doubleLine(task) {
      if (task.isReplay) {
        return;
      }

      if (!task.type) {
        return;
      }
      const type = task.type;
      let isDouble = false;
      if (type === 'live') {
        isDouble = true;
      } else {
        isDouble = false;
      }
      return isDouble;
    },
    showTask(taskItem, taskIndex) {
      let result = true;
      if (taskItem.mode == null) {
        if (taskIndex == 0) {
          result = false;
        }
      }
      if (taskItem.mode == 'lesson') {
        result = false;
      }
      return result;
    },
    // 判断课程关闭后是否可以学习
    isCanLearn(task) {
      if(this.goods?.product?.target?.status == 'closed' && !this.goods.isMember) {
        this.$router.push(`/goods/closed?type=${this.goods.type}`)
        return true
      }

      const allowedTaskTypes = ['testpaper', 'homework', 'exercise'];
      const isTaskTypeAllowed = allowedTaskTypes.includes(task.type);
      const isTaskResultIncomplete = !task.result || task.result.status != 'finish';

      if(this.goods?.product?.target?.status !== 'unpublished') {
        return true
      }

      if(!isTaskTypeAllowed) {
        return false
      }

      if(isTaskTypeAllowed && isTaskResultIncomplete) {
        return false
      }

      return true
    },
    lessonCellClick(task) {
      if (!this.taskEntryReady) return;

      if(!this.isCanLearn(task)) {
        return closedToast('course');
      }

      // 课程错误和未发布状态，不允许学习任务
      if (this.errorMsg || task.status === 'create') {
        this.$emit('showDialog');
        return;
      }

      const details = this.details;
      const hasValidSourceGoods = this.hasValidSourceGoods();
      const sourceGoods = details && details.sourceGoods;
      const isLoggedIn = hasValidSourceGoods
        ? isSourceGoodsUserLoggedIn(sourceGoods, this.$store.state.token)
        : !!this.$store.state.token;

      // 1) 已登录课程学员或来源商品学员 → 进入正常学习页
      if (this.joinStatus || (hasValidSourceGoods && sourceGoods.isMember)) {
        if (isLoggedIn) {
          return this.$router.push({
            name: 'course_task_show',
            params: {
              id: this.selectedPlanId,
              taskId: task.id,
            },
            query: this.sourceGoodsQuery(),
          });
        }
        // 学员身份但未登录(理论上 joinStatus 已隐含登录,这里兜底)
        return this.showTypeDetail(task);
      }

      // 2) 判断任务是否为免费任务或可试看的云视频(对齐 PC 端规则)
      const isTaskFree = Number(task.isFree) === 1;
      // 试看条件: 课程开启试看 + 任务为视频 + 视频资源存储为 cloud(与后端 checkPreview 严格一致)
      const isCourseTryLookableVideo =
        Number(details.tryLookable) === 1 &&
        task.type === 'video' &&
        task.activity &&
        task.activity.mediaStorage === 'cloud';

      // 3) 合法预览任务:免费 或 可试看的云视频
      if (isTaskFree || isCourseTryLookableVideo) {
        // 3.1 游客 + 站点关闭匿名试看 → 跳登录(并立即结束,避免二次试看跳转)
        if (!isLoggedIn && !Number(details.allowAnonymousPreview)) {
          return this.goLogin();
        }

        switch (task.type) {
          case 'video':
          case 'audio':
          case 'ppt':
            return this.$router.push({
              name: 'course_try',
              query: {
                courseId: this.selectedPlanId,
                taskId: task.id,
                sourceType: task.type,
                ...this.sourceGoodsQuery(),
              },
            });
          case 'doc':
          case 'text':
            return this.$router.push({
              name: 'course_web',
              query: {
                courseId: this.selectedPlanId,
                taskId: task.id,
                type: task.type,
                preview: 1,
                ...this.sourceGoodsQuery(),
              },
            });
          default:
            return Toast(this.$t('goods.pleaseJoinTheCourses'));
        }
      }

      // 4) 来源商品上下文下，不可预览任务需要先登录；登录后仍未加入来源商品则提示加入来源商品
      if (hasValidSourceGoods) {
        if (!isLoggedIn) {
          return this.goLogin();
        }

        return this.sourceGoodsJoinToast();
      }

      // 5) 普通课程商品页:游客 + 关闭匿名 → 跳登录;其他情况提示加入课程
      if (!isLoggedIn && !Number(details.allowAnonymousPreview)) {
        return this.goLogin();
      }

      return Toast(this.$t('goods.pleaseJoinTheCourses'));
    },
    showTypeDetail(task) {
      if (task.status !== 'published') {
        Toast(this.$t('goods.stayTuned'));
        return;
      }

      if (task.lock) {
        Toast(this.$t('goods.needToUnlockThePreviousTask'));
        return;
      }
      switch (task.type) {
        case 'video':
          if (task.mediaSource === 'self') {
            this.setSourceType({
              sourceType: 'video',
              taskId: task.id,
            });
          } else {
            Toast(this.$t('goods.doesNotSupportThisType'));
          }
          break;
        case 'audio':
          this.setSourceType({
            sourceType: 'audio',
            taskId: task.id,
          });
          break;
        case 'text':
        case 'ppt':
        case 'doc':
          this.$router.push({
            name: 'course_web',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              type: task.type,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'live': {
          const nowDate = new Date();
          const endDate = new Date(task.endTime * 1000);
          let replay = false;
          if (nowDate > endDate) {
            if (task.activity.replayStatus === 'videoGenerated') {
              // 本站文件
              if (task.mediaSource === 'self') {
                this.setSourceType({
                  sourceType: 'video',
                  taskId: task.id,
                });
              } else {
                Toast(this.$t('goods.doesNotSupportThisType'));
              }
              return;
            } else if (task.activity.replayStatus === 'ungenerated') {
              Toast(this.$t('goods.noReplay'));
              return;
            } else {
              replay = true;
            }
          }

          this.$router.push({
            name: 'live',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              type: task.type,
              title: task.title,
              replay,
            },
          });
          break;
        }
        case 'testpaper':
          // eslint-disable-next-line no-case-declarations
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
              courseId: this.$route.params.id,
              taskId: task.id,
            },
          });
          break;
        case 'exercise':
          this.$router.push({
            name: 'exerciseIntro',
            query: {
              courseId: this.$route.params.id,
              taskId: task.id,
            },
          });
          break;
        default:
          Toast(this.$t('goods.doesNotSupportThisType'));
      }
    },
    // 任务图标(缺少下载)
    iconfont(task) {
      const { type, isReplay } = task;

      if (isReplay) return 'icon-replay';

      switch (type) {
        case 'audio':
          return 'icon-yinpin';
        case 'doc':
          return 'icon-wendang';
        case 'exercise':
          return 'icon-lianxi';
        case 'flash':
          return 'icon-flash';
        case 'homework':
          return 'icon-zuoye';
        case 'live':
          return 'icon-zhibo';
        case 'ppt':
          return 'icon-ppt';
        case 'discuss':
          return 'icon-taolun';
        case 'testpaper':
          return 'icon-kaoshi';
        case 'text':
          return 'icon-tuwen';
        case 'video':
          return 'icon-shipin';
        case 'download':
          return 'icon-xiazai';
        default:
          return '';
      }
    },
    // 学习状态
    studyStatus(task) {
      if (task.lock) {
        return 'icon-suo';
      }
      if (task.result != null) {
        switch (task.result.status) {
          case 'finish':
            return 'icon-yiwanchengliang';
          case 'start':
            return 'icon-weiwancheng';
          default:
            return '';
        }
      } else {
        return 'icon-weixuexi';
      }
    },
    // 直播状态样式
    liveClass(lesson) {
      if (lesson.status !== 'published' || lesson.type !== 'live') {
        return 'nopublished';
      }
      const now = new Date().getTime();
      const endTimeStamp = new Date(lesson.endTime * 1000);
      if (now > endTimeStamp) {
        if (lesson.activity.replayStatus === 'ungenerated') {
          return 'end';
        }
        return 'back';
      }
      return 'play';
    },
  },
};
</script>

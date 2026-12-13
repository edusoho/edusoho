<template>
  <e-panel :hidde-title="hiddeTitle" :title="$t('courseLearning.catalogue')" class="directory">
    <!-- 暂无学习任务 -->
    <div v-if="courseLessons.length == 0" class="empty">{{ $t('courseLearning.noLearningTasks') }}</div>
    <div v-else class="directory-list">
      <div
        v-for="(item, chapterIndex) in chapters"
        :key="chapterIndex"
        class="directory-list__item"
      >
        <div
          v-if="item.type === 'chapter'"
          class="directory-list__item-chapter"
          @click="item.show = !item.show"
        >
          <span class="text-overflow"
            >第{{ item.number }}{{ courseSettings.chapter_name }}：{{
              item.title
            }}</span
          >
          <i :class="[item.show ? 'icon-packup' : 'icon-unfold']" />
        </div>

        <div
          v-for="(lesson, lessonIndex) in tasks[chapterIndex]"
          :class="[
            'directory-list__item-unit',
            {
              'unit-show':
                item.show ||
                (item.show && tasks[chapterIndex][0].type === 'lesson'),
            },
          ]"
          :key="lessonIndex"
        >
          <div v-if="lesson.type === 'unit'" class="lesson-cell__unit">
            <span class="lesson-cell__unit-title text-overflow"
              >第{{ lesson.number }}{{ courseSettings.part_name }}：{{
                lesson.title
              }}</span
            >
            <i
              :class="[
                unitShow[`${chapterIndex}-${lessonIndex}`]
                  ? 'icon-packup'
                  : 'icon-unfold',
              ]"
              @click="lessonToggle(chapterIndex, lessonIndex)"
            />
          </div>

          <div
            v-if="lesson.type === 'lesson'"
            :class="{
              'lesson-show':
                unitShow[lesson.show] ||
                tasks[chapterIndex][0].type === 'lesson',
            }"
            class="lesson-cell__hour text-overflow"
          >
            <div v-if="lesson.tasks.length > 1">
              <div class="lesson-cell__lesson text-overflow">
                <i class="h5-icon h5-icon-dot color-primary text-18" />
                <span
                  >{{ Number(lesson.isOptional) ? $t('courseLearning.optional') :  $t('courseLearning.lesson') }}
                  {{
                    Number(lesson.isOptional)
                      ? ' '
                      : `${lesson.number - optionalMap[lesson.number]}：`
                  }}{{ lesson.title }}</span
                >
              </div>
              <div
                v-for="(task, taskIndex) in lesson.tasks"
                :class="['box', 'show-box']"
                :key="taskIndex"
              >
                <div class="lesson-cell">
                  <span
                    v-if="!Number(lesson.isOptional)"
                    class="lesson-cell__number pull-left"
                    >{{ filterNumber(task, taskIndex) }}</span
                  >
                  <div
                    :class="[
                      'lesson-cell__content',
                      lesson.tasks[taskIndex].type === 'live' ? 'pr10' : '',
                    ]"
                    @click="lessonCellClick(task)"
                  >
                    <div class="lesson-cell__text">
                      <span class="text-overflow">{{ task.title }}</span>
                      <span
                        v-if="
                          lesson.tasks[taskIndex].type === 'live' &&
                            lesson.tasks[taskIndex].status === 'published'
                        "
                        :class="[
                          liveClass(lesson.tasks[taskIndex]),
                          'live-text',
                          'ml5',
                        ]"
                        >{{ lesson.tasks[taskIndex] | liveStatusText }}</span
                      >
                    </div>
                    <span class="lesson-cell-last__text"
                      >{{ task | taskType }}{{ task | filterTask }}</span
                    >
                  </div>
                  <div
                    v-if="!details.member"
                    :class="[
                      'lesson-cell__status',
                      details.member ? '' : task.tagStatus,
                    ]"
                  >
                    {{ filterTaskStatus(task) }}
                  </div>
                </div>
              </div>
            </div>

            <div v-if="lesson.tasks.length === 1">
              <div
                class="lesson-cell__lesson text-overflow"
                @click="lessonCellClick(lesson.tasks[0])"
              >
                <i
                  class="h5-icon h5-icon-dot color-primary text-18 pull-left"
                />
                <div class="lesson-cell__text ">
                  <span class="pl3 text-overflow"
                    >{{ Number(lesson.isOptional) ? $t('courseLearning.optional') :  $t('courseLearning.lesson') }}
                    {{
                      Number(lesson.isOptional)
                        ? ' '
                        : `${lesson.number - optionalMap[lesson.number]}：`
                    }}{{ lesson.tasks[0].title }}</span
                  >
                  <span
                    v-if="
                      lesson.tasks[0].status === 'published' &&
                        lesson.tasks[0].type === 'live'
                    "
                    :class="[liveClass(lesson.tasks[0]), 'live-text', 'ml5']"
                    >{{ lesson.tasks[0] | liveStatusText }}</span
                  >
                </div>
                <div class="lesson-cell">
                  <span class="lesson-cell__number">{{
                    filterNumber(lesson.tasks[0], 0, true)
                  }}</span>
                  <div class="lesson-cell__content pl3">
                    <span class="lesson-cell-last__text"
                      >{{ lesson.tasks[0] | taskType
                      }}{{ lesson.tasks[0] | filterTask }}</span
                    >
                  </div>
                  <div
                    v-if="!details.member"
                    :class="[
                      'lesson-cell__status',
                      details.member ? '' : lesson.tasks[0].tagStatus,
                    ]"
                  >
                    {{ filterTaskStatus(lesson.tasks[0]) }}
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </e-panel>
</template>
<script>
import { mapState, mapMutations } from 'vuex';
import { Toast } from 'vant';
import { formatCompleteTime } from '@/utils/date-toolkit';
import * as types from '@/store/mutation-types';
import redirectMixin from '@/mixins/saveRedirect';
import { getSourceGoodsQuery } from '@/utils/source-goods-course';

export default {
  mixins: [redirectMixin],
  props: {
    hiddeTitle: {
      type: Boolean,
      default: false,
    },
    errorMsg: {
      type: String,
      default: '',
    },
  },
  data() {
    return {
      directoryArray: [],
      chapters: [],
      tasks: [],
      unit: [],
      optionalMap: [],
      unitShow: {},
      firstLesson: '',
    };
  },
  computed: {
    ...mapState('course', {
      details: state => state.details,
      joinStatus: state => state.joinStatus,
      courseLessons: state => state.courseLessons,
      selectedPlanId: state => state.selectedPlanId,
    }),
    ...mapState(['courseSettings', 'user']),
    currentCourseType() {
      return Number(this.details.parentId) ? this.$t('courseLearning.classroom') : this.$t('courseLearning.course');
    },
    liveClass() {
      return lesson => {
        const now = new Date().getTime();
        const startTimeStamp = new Date(lesson.startTime * 1000);
        const endTimeStamp = new Date(lesson.endTime * 1000);
        if (now <= startTimeStamp) {
          return 'grey-medium';
        }
        if (now > endTimeStamp) {
          if (lesson.activity.replayStatus === 'ungenerated') {
            return 'live-done';
          }
          return 'live-replay';
        }
        return 'living';
      };
    },
  },
  watch: {
    selectedPlanId: {
      deep: true,
      immediate: true,
      handler(v) {
        console.log(v);
        if (!this.courseLessons.length) return;
        let task = 0;
        let unit = 0;
        let chapter = 0;
        this.directoryArray = this.courseLessons.map(item => {
          // 后续可考虑 getTasks 方法的遍历可以合并成一个？
          if (!this.firstLesson) {
            this.firstLesson = item.type;
          }
          task++;
          this.$set(item, 'show', true);
          if (item.type === 'chapter') {
            chapter++;
            task = 0;
          }
          if (item.type === 'unit') {
            unit = task - 1;
          }
          if (item.type === 'lesson') {
            const chaptersIndex =
              this.firstLesson === 'chapter'
                ? Math.max(chapter - 1, 0)
                : Math.max(chapter, 0);
            const unitIndex = unit;
            this.$set(item, 'show', `${chaptersIndex}-${unitIndex}`);
          }

          return item;
        });

        this.getTasks(this.directoryArray);
      },
    },
  },
  methods: {
    sourceGoodsQuery() {
      return getSourceGoodsQuery(this.$route);
    },
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),
    lessonToggle(chapterIndex, lessonIndex) {
      const index = `${chapterIndex}-${lessonIndex}`;
      this.$set(this.unitShow, index, !this.unitShow[index]);
    },
    filterNumber(task, index, single) {
      if (single) {
        return '';
      }
      return task.isOptional === '1' ? this.$t('courseLearning.optional') : index + 1;
    },
    getTasks(data) {
      let temp = [];
      let optionalNum = 0;
      let lessonIndex = 0;
      this.chapters = [];
      this.tasks = [];
      this.unit = [];
      this.optionalMap = [];

      data.forEach(item => {
        if (item.type == 'lesson') {
          lessonIndex++;
          optionalNum = Number(item.isOptional) ? ++optionalNum : optionalNum;
          this.optionalMap[lessonIndex] = optionalNum;
          item.tasks.forEach(task => {
            task.tagStatus = this.getCurrentStatus(task);
          });
        }

        if (item.type !== 'chapter') {
          if (item.type === 'unit') {
            const chaptersIndex =
              this.firstLesson === 'chapter'
                ? this.chapters.length - 1
                : this.chapters.length;
            const unitIndex = temp.length;
            this.$set(this.unitShow, `${chaptersIndex}-${unitIndex}`, true);
            this.unit.push(item);
          }
          temp.push(item);
        } else {
          if (temp.length > 0) {
            this.tasks.push([].concat(temp));
            temp = [];
          } else if (this.chapters.length > 0) {
            this.tasks.push([]);
          }

          this.chapters.push(item);
        }
      });

      if (!this.unit.length || this.firstLesson !== 'chapter') {
        this.$set(this.unitShow, `${0}-${0}`, true);
      }

      const last = data.length - 1;

      if (data[last].type !== 'chapter') {
        this.tasks.push(temp);
      }

      if (data[0].type !== 'chapter') {
        this.chapters.unshift({ show: true });
      }
    },
    getCurrentStatus(task) {
      if (Number(task.isFree)) {
        return 'is-free';
      }
      if (
        Number(this.details.tryLookable) &&
        task.type === 'video' &&
        task.activity &&
        task.activity.mediaStorage === 'cloud'
      ) {
        return 'is-tryLook';
      }
      return '';
    },
    filterTaskStatus(task) {
      if (!this.details.member && task.tagStatus === 'is-free') {
        return this.$t('courseLearning.free');
      }
      if (!this.details.member && task.tagStatus === 'is-tryLook') {
        return this.$t('courseLearning.preview');
      }
      return '';
    },
    lessonCellClick(task) {
      // 课程错误和未发布状态，不允许学习任务
      if (this.errorMsg || task.status === 'create') {
        this.$emit('showDialog');
        return;
      }

      const details = this.details;
      const isLoggedIn = !!this.$store.state.token;

      // 1) 已登录课程学员 → 进入正常学习页
      if (this.joinStatus) {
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
        return this.showTypeDetail(task);
      }

      // 2) 判断任务是否为免费任务或可试看的云视频(与后端 checkPreview 严格一致)
      const isTaskFree = Number(task.isFree) === 1;
      const isCourseTryLookableVideo =
        Number(details.tryLookable) === 1 &&
        task.type === 'video' &&
        task.activity &&
        task.activity.mediaStorage === 'cloud';

      // 3) 合法预览任务:免费 或 可试看的云视频
      if (isTaskFree || isCourseTryLookableVideo) {
        // 3.1 游客 + 站点关闭匿名试看 → 跳登录
        if (!isLoggedIn && !Number(details.allowAnonymousPreview)) {
          return this.$router.push({
            name: 'login',
            query: {
              redirect: this.redirect,
            },
          });
        }

        switch (task.type) {
          case 'video':
          case 'audio':
          case 'ppt':
            // 在试看页内切换任务 → 同步更新 URL(支持刷新)
            if (this.$route.name === 'course_try') {
              return this.$router.replace({
                name: 'course_try',
                query: {
                  courseId: this.selectedPlanId,
                  taskId: task.id,
                  sourceType: task.type,
                  ...this.sourceGoodsQuery(),
                },
              });
            }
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
            return Toast(`${this.$t('courseLearning.pleaseJoinFirst')}${this.currentCourseType}`);
        }
      }

      // 4) 不可预览任务:游客 + 关闭匿名 → 跳登录;其他情况提示加入课程
      if (!isLoggedIn && !Number(details.allowAnonymousPreview)) {
        return this.$router.push({
          name: 'login',
          query: {
            redirect: this.redirect,
          },
        });
      }

      return Toast(`${this.$t('courseLearning.pleaseJoinFirst')}${this.currentCourseType}`);
    },
    showTypeDetail(task) {
      if (task.status !== 'published') {
        Toast(this.$t('courseLearning.stayTuned'));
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
            Toast(this.$t('courseLearning.doesNotSupportThisType'));
          }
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
              courseId: this.selectedPlanId,
              taskId: task.id,
              type: task.type,
              ...this.sourceGoodsQuery(),
            },
          });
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
            if (task.activity.replayStatus == 'videoGenerated') {
              // 本站文件
              if (task.mediaSource === 'self') {
                this.setSourceType({
                  sourceType: 'video',
                  taskId: task.id,
                });
              } else {
                Toast(this.$t('courseLearning.doesNotSupportThisType'));
              }
              return;
            } else if (task.activity.replayStatus == 'ungenerated') {
              Toast(this.$t('courseLearning.noReplay'));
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
        default:
          Toast(this.$t('courseLearning.doesNotSupportThisType'));
      }
    },
  },
  filters: {
    liveStatusText(lesson) {
      const now = new Date().getTime();
      const startTimeStamp = new Date(lesson.startTime * 1000);
      const endTimeStamp = new Date(lesson.endTime * 1000);
      // 直播未开始
      if (now <= startTimeStamp) {
        return formatCompleteTime(startTimeStamp);
      }
      if (now > endTimeStamp) {
        if (lesson.activity.replayStatus === 'ungenerated') {
          return '已结束';
        }
        return '回放';
      }
      return '直播中';
    },
  },
};
</script>

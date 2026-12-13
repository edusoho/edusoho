<template>
  <div class="afterjoin-directory">
    <div v-if="lessonNum > 0">
      <swiper-directory
        v-if="chapterNum > 0 || unitNum > 0"
        id="swiper-directory"
        :item="item"
        :slide-index="slideIndex"
        :has-chapter="hasChapter"
        @changeChapter="changeChapter"
      />
      <div v-if="item.length > 0" id="lesson-directory">
        <template v-if="chapterNum > 0 && Array.isArray(item[slideIndex].children)">
          <div
            v-for="(list, index) in item[slideIndex].children"
            :key="index"
            class="pd-bo"
          >
            <util-directory :util="list" />
            <lesson-directory
              ref="lessonDirectory"
              :key="index"
              :lesson="list.children"
              :task-id="taskId"
              :task-number="item[slideIndex].lessonNum"
              :unit-num="item[slideIndex].unitNum"
              v-bind="$attrs"
              v-on="$listeners"
              :course-set="courseSet"
            />
          </div>
        </template>
        <div v-else class="pd-bo">
          <lesson-directory
            ref="lessonDirectory"
            :lesson="item[slideIndex].children"
            :task-id="taskId"
            :task-number="item[slideIndex].lessonNum"
            :unit-num="item[slideIndex].unitNum"
            v-bind="$attrs"
            v-on="$listeners"
            :course-set="courseSet"
          />
        </div>
      </div>
    </div>

    <div v-if="nodata && lessonNum == 0" class="noneItem">
      <img src="static/images/none.png" class="nodata" />
      <p>{{ $t('courseLearning.thereIsNoClassYet') }}</p>
    </div>
  </div>
</template>
<script>
import swiperDirectory from './swiper-directory.vue';
import utilDirectory from './util-directory.vue';
import lessonDirectory from './lesson-directory.vue';
import {mapMutations, mapState} from 'vuex';
import * as types from '@/store/mutation-types';
export default {
  name: 'AfterjoinDirectory',
  components: {
    swiperDirectory,
    utilDirectory,
    lessonDirectory,
  },
  props: {
    courseSet: {
      type: Object,
      default: () => {},
    }
  },
  data() {
    return {
      scroll: '',
      item: [],
      level: 3, // 目录层数
      chapterNum: 0, // 章节数
      unitNum: 0, // 节数
      lessonNum: 0, // 课时数
      currentChapter: 0, // 章节数目的索引,
      currentUnit: 0, // 章节数目的索引
      currentLesson: 0, // 课时数目的索引
      slideIndex: 0, // 顶部滑动的索引
      taskId: null,
      nodata: false,
      allTask: {},
      allTaskId: [], // 所有task的id
    };
  },
  computed: {
    ...mapState('course', {
      nextStudy: state => state.nextStudy,
      selectedPlanId: state => state.selectedPlanId,
      OptimizationCourseLessons: state => state.OptimizationCourseLessons,
      details: state => state.details,
      taskStatus: state => state.taskStatus
    }),
    hasChapter: function() {
      return this.chapterNum > 0;
    },
  },
  watch: {
    nextStudy: {
      handler: 'getNextStudy',
      immediate: true,
    },
    selectedPlanId: {
      handler: 'processItem',
      immediate: true,
      deep: true,
    },
    taskStatus: {
      handler: 'changeTaskStatus',
      immediate: false,
    },
    item: {
      handler: 'initLastLearnTaskEvent',
      immediate: false,
    },
    OptimizationCourseLessons: {
      handler: 'onChangeOptimizationCourseLessons',
      immediate: false,
    }
  },
  methods: {
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),
    initLastLearnTaskEvent() {
      this.initSlideIndex();
      const lastLearnPosition = this.findLastLearnPosition(this.item);
      if (!lastLearnPosition) {
        return;
      }
      const {chapterIndex, unitIndex, lessonIndex} = lastLearnPosition;
      this.slideIndex = chapterIndex;
      this.$nextTick(() => {
        if (this.$route.meta.fromRoute === 'goods_show' || this.$route.meta.fromRoute === 'classroom') {
          const lessonItem = this.item?.[this.slideIndex]?.children?.[unitIndex]?.children?.[lessonIndex];
          const lessonDirectory = Array.isArray(this.$refs.lessonDirectory)
            ? this.$refs.lessonDirectory[unitIndex]
            : this.$refs.lessonDirectory;

          if (!lessonItem || !lessonDirectory || !Array.isArray(lessonItem.tasks)) {
            return;
          }

          const task = lessonItem.tasks[lessonItem.index];
          if (task) {
            lessonDirectory.lessonCellClick(task);
          }
        }
      })
    },
    initSlideIndex() {
      const position = this.findLastLearnPosition(this.item);
      if (!position) return
      const {chapterIndex} = position;
      this.slideIndex = chapterIndex;
    },
    findLastLearnPosition(item) {
      if (!this.isValidCourseData(item)) {
        return null;
      }
      for (const [chapterIndex, chapter] of item.entries()) {
        const lastLearnPosition = this.findLastLearnInChapter(chapter, chapterIndex);
        if (lastLearnPosition) {
          return lastLearnPosition;
        }
      }
      return null;
    },
    isValidCourseData(courseData) {
      if (!Array.isArray(courseData)) {
        return false;
      }
      return true;
    },
    findLastLearnInChapter(chapter, chapterIndex) {
      if (!this.hasChildren(chapter)) {
        return null;
      }
      for (const [unitIndex, unit] of chapter.children.entries()) {
        const lastLearnPosition = this.findLastLearnInUnit(unit, chapterIndex, unitIndex);
        if (lastLearnPosition) {
          return lastLearnPosition;
        }
      }
      return null;
    },
    findLastLearnInUnit(unit, chapterIndex, unitIndex) {
      if (!this.hasChildren(unit)) {
        return null;
      }
      for (const [lessonIndex, lesson] of unit.children.entries()) {
        const lastLearnPosition = this.findLastLearnInLesson(lesson, chapterIndex, unitIndex, lessonIndex);
        if (lastLearnPosition) {
          return lastLearnPosition;
        }
      }
      return null;
    },
    findLastLearnInLesson(lesson, chapterIndex, unitIndex, lessonIndex) {
      if (!this.hasTasks(lesson)) {
        return null;
      }
      for (const [taskIndex, task] of lesson.tasks.entries()) {
        if (this.isLastLearnTask(task)) {
          return this.buildPositionInfo({
            chapterIndex,
            unitIndex,
            lessonIndex,
            taskIndex,
            task,
            chapter: this.getChapterByIndex(chapterIndex),
            unit: this.getUnitByIndex(chapterIndex, unitIndex),
            lesson
          });
        }
      }
      return null;
    },
    hasChildren(item) {
      return item.children && Array.isArray(item.children) && item.children.length > 0;
    },
    hasTasks(lesson) {
      return lesson.tasks && Array.isArray(lesson.tasks) && lesson.tasks.length > 0;
    },
    isLastLearnTask(task) {
      return task.isLastLearn === true;
    },
    buildPositionInfo({
      chapterIndex,
      unitIndex,
      lessonIndex,
      taskIndex,
      task,
      chapter,
      unit,
      lesson
    }) {
      return {
        chapterIndex,
        unitIndex,
        lessonIndex,
        taskId: task.id,
        taskType: task.type,
        chapterTitle: chapter?.title || '',
        unitTitle: unit?.title || '',
        lessonTitle: lesson?.title || '',
      };
    },
    getChapterByIndex(chapterIndex) {
      return this.item?.[chapterIndex];
    },
    getUnitByIndex(chapterIndex, unitIndex) {
      return this.item?.[chapterIndex]?.children?.[unitIndex];
    },
    onChangeOptimizationCourseLessons() {
      this.processItem();
    },
    getNextStudy() {
      if (this.nextStudy.nextTask) {
        this.taskId = Number(this.nextStudy.nextTask.id);
        const task = this.allTask[this.taskId];
        if (!task) {
          return;
        }
        if (this.hasChapter) {
          this.slideIndex = task.chapterIndex;
        } else {
          this.slideIndex = task.unitIndex;
        }
      }
    },
    // 处理数据
    processItem() {
      const res = this.OptimizationCourseLessons;
      this.resetData();
      if (!res.length) {
        this.nodata = true;
        return;
      }
      this.nodata = false;
      this.setItems(res);
      this.mapChild(this.item);
      this.startScroll();
      this.$store.commit(`course/${types.SET_ALL_TASK}`, this.allTask);
    },
    resetData() {
      this.chapterNum = 0; // 章节数
      this.unitNum = 0; // 节数
      this.lessonNum = 0; // 课时数
    },
    setItems(res) {
      // 有章 level等于3  无章level等于2
      this.level = res.length === 1 && res[0].isExist == 0 ? 2 : 3;
      if (res.length === 1) {
        this.item = this.level === 2 ? res[0].children : res;
      } else if (res.length > 1) {
        this.item = res;
      }
    },
    // 递归遍历目录
    mapChild(list) {
      list.map((item, index) => {
        if (item.type === 'chapter') {
          this.formatChapter(item, list, index);
        } else if (item.type === 'unit') {
          this.formatUnit(item, list, index);
        } else if (item.type === 'lesson') {
          this.formatLesson(item, list, index);
        } else {
          this.formatTask(item, list, index);
        }
      });
    },
    startScroll() {
      this.$nextTick(() => {
        if (!this.taskId) {
          return;
        }
        const NARTAB = 44;
        const PROCESSBAR = document.getElementById('progress-bar');
        const SWIPER = document.getElementById('swiper-directory');
        const TASK = document.getElementById(this.taskId);
        const PROCESSHEIGHT = !PROCESSBAR ? 0 : PROCESSBAR.offsetHeight;
        const SWIPERHEIGHT = !SWIPER ? 0 : SWIPER.offsetHeight;
        const TASKTOP = !TASK ? 0 : TASK.offsetTop;
        const scrolltop = TASKTOP - PROCESSHEIGHT - NARTAB - SWIPERHEIGHT;
        if (scrolltop < document.documentElement.clientWidth) {
          return;
        }
        window.scrollTo({
          top: scrolltop,
        });
      });
    },
    formatChapter(chapter, list, index) {
      // 设置节课时任务默认数量
      this.currentChapter = index;
      chapter.chapterNum = 0;
      chapter.unitNum = 0;
      chapter.lessonNum = 0;
      chapter.tasksNum = 0;
      // 实际章数
      if (chapter.isExist) {
        this.chapterNum += 1;
        // 当前章节下统计章数量
        this.computedNum(1, 'chapterNum');
      }
      if (Array.isArray(chapter.children) && chapter.children.length > 0) {
        this.mapChild(chapter.children);
      }
    },
    formatUnit(unit, list, index) {
      this.currentUnit = index;
      unit.unitNum = 0;
      unit.lessonNum = 0;
      unit.tasksNum = 0;
      // 实际节数
      if (unit.isExist) {
        this.unitNum += 1;
        // 当前章节下统计节数量
        this.computedNum(1, 'unitNum');
      }
      if (Array.isArray(unit.children) && unit.children.length > 0) {
        // 当前章节下统计课时数量
        this.computedNum(unit.children.length, 'lessonNum');
        this.mapChild(unit.children);
      }
    },
    formatLesson(lesson, list, index) {
      this.currentLesson = index;
      // 实际课时数
      if (lesson.isExist) {
        this.lessonNum += 1;
      }
      if (lesson.tasks) {
        // 当前章节下统计任务数量
        this.computedNum(lesson.tasks.length - 1, 'tasksNum');
        this.mapChild(lesson.tasks);
      }
    },
    formatTask(task, list, index) {
      // 找到下一次学习对应的课时对应的滑动索引
      if (Number(task.id) === this.taskId) {
        this.slideIndex =
          this.level == 3 ? this.currentChapter : this.currentUnit;
      }
      this.getLessonIndex(task, index);
      // 把任务所属的章和节塞入到任务数组中,便于查找
      task.chapterIndex = this.currentChapter;
      task.unitIndex = this.currentUnit;
      task.LessonIndex = this.currentLesson;
      task.level = this.level;
      task.taskIndex = index;
      this.allTask[task.id] = { ...task };
      this.allTaskId.push(task.id);
    },
    getLessonIndex(task, index) {
      // 非默认教学计划 是0  默认计划是lesson的index
      if (!task.mode) {
        this.getMainTask(task, 0);
      } else if (task.mode === 'lesson') {
        this.getMainTask(task, index);
      }
    },
    // 默认计划的task下放入task中type=lesson的索引，非默认计划的task下放入task中索引0
    getMainTask(task, index) {
      if (this.level === 3) {
        this.$set(
          this.item[this.currentChapter].children[this.currentUnit].children[
            this.currentLesson
          ],
          'index',
          index,
        );
      } else {
        this.$set(
          this.item[this.currentUnit].children[this.currentLesson],
          'index',
          index,
        );
      }
    },

    // 计算目录值
    computedNum(nums, types) {
      const current = this.level === 3 ? this.currentChapter : this.currentUnit;
      const num = this.item[current][types] + nums;
      this.$set(this.item[current], types, num);
    },
    // 更改当前子数据
    changeChapter(slideIndex) {
      this.slideIndex = slideIndex;
    },
    // 更改当前课时学识进度状态
    changeTaskStatus(val) {
      if (!val) {
        return;
      }
      if (val === 'finish') {
        this.changeLockStatus();
      }
      const task = this.allTask[this.taskId];
      if (!task) {
        return;
      }
      const result = {};
      if (task.level === 2) {
        const nowTask = this.item[task.unitIndex].children[task.LessonIndex]
          .tasks[task.taskIndex];
        if (nowTask.result) {
          nowTask.result.status = val;
        } else {
          result.status = val;
          nowTask.result = result;
        }
      } else {
        const nowTask = this.item[task.chapterIndex].children[task.unitIndex]
          .children[task.LessonIndex].tasks[task.taskIndex];
        if (nowTask.result) {
          nowTask.result.status = val;
        } else {
          result.status = val;
          nowTask.result = result;
        }
      }
    },
    changeLockStatus() {
      if (this.details.learnMode !== 'lockMode') {
        return;
      }
      const taskIndex = this.allTaskId.indexOf(this.taskId.toString());
      if (taskIndex < this.allTaskId.length - 1) {
        const nextTaskId = this.allTaskId[taskIndex + 1];
        const nextTask = this.allTask[nextTaskId];
        if (nextTask.level === 2) {
          const nowTask = this.item[nextTask.unitIndex].children[
            nextTask.LessonIndex
          ].tasks[nextTask.taskIndex];
          nowTask.lock = false;
        } else {
          const nowTask = this.item[nextTask.chapterIndex].children[
            nextTask.unitIndex
          ].children[nextTask.LessonIndex].tasks[nextTask.taskIndex];
          nowTask.lock = false;
        }
      }
    },
  },
};
</script>
<style scoped>
.mb-60 {
  margin-bottom: 60px;
}
</style>

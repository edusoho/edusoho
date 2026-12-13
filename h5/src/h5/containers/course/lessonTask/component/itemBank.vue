<template>
  <div class="paper-swiper">
    <van-swipe
      v-if="testData.length > 0 && sdkLoaded"
      ref="swipe"
      :height="height"
      :show-indicators="false"
      :touchable="touchable"
      :loop="false"
      :duration="100"
      :lazy-render="false"
      @change="changeSwiper"
    >
      <van-swipe-item
        v-for="(paper, index) in info"
        :key="paper.id"
        :style="{ height: height + 'px' }"
        :class="canDo && iscando[index] ? 'exercise-do' : 'exercise-analysis'"
      >
        <div :ref="`paper${index}`" v-if="shouldRenderSlide(index)" class="paper-item">
          <head-top
            :all="all"
            :can-do="canDo"
            :current="Number(paper.seq)"
            :subject="subject(paper)"
            :score="`${parseFloat(paper.score)}`"
            :show-score="showScore"
            :exerciseMode="exerciseMode"
            :totalCount="info.length"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

         <div class="notice" v-if="type === 'ai_personality'">
            <van-notice-bar class="notice-boreder" mode="closeable" color="#37393D" :scrollable="false"  background="#edf9f2">
              <span>{{ $t('courseLearning.exerciseAiTips') }}</span>
              <template #left-icon>
                <img class="notice-ai-img" src="static/images/AI.png" />
              </template>
            </van-notice-bar>
         </div>

          <single-choice
            v-if="paper.type == 'single_choice'"
            :ref="'submit'+index"
            :itemdata="paper"
            :answer="testAnswer[paper.id]"
            :is-current="currentIndex === index"
            :can-do="canDo"
            :cloudSdkCdn="cloudSdkCdn"
            :showShadow = "info[info.length - 1].id"
            :number="index"
            :status="status"
            :subject="subject(paper)"
            :exerciseInfo="exerciseInfo"
            :exerciseMode="exerciseMode"
            :parentTitleAnalysis="paper.parentTitle ? paper.parentTitle.analysis : ''"
            :parentType="paper.parentType ? paper.parentType : ''"
            :analysis="paper.analysis"
            :test-result="paper.testResult"
            :key="refreshKey"
            :mode="mode"
            :isExercise="isExercise"
            :disabledData="mode === 'exercise' ? canDo && iscando[index] : canDo"
            @singleChoose="singleChoose"
            @goResults="goResults"
            :totalCount="info.length"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

          <choice-type
            v-if="paper.type == 'choice' || paper.type == 'uncertain_choice'"
            :itemdata="paper"
            :ref="'submit'+ index"
            :answer="testAnswer[paper.id]"
            :is-current="currentIndex === index"
            :number="index"
            :can-do="canDo"
            :showShadow = "info[info.length - 1].id"
            :subject="subject(paper)"
            :exerciseInfo="exerciseInfo"
            :exerciseMode="exerciseMode"
            :analysis="paper.analysis"
            :myAnswer="myAnswer"
            :test-result="paper.testResult"
            :mode="mode"
            :parentTitleAnalysis="paper.parentTitle ? paper.parentTitle.analysis : ''"
            :parentType="paper.parentType ? paper.parentType : ''"
            :disabledData="mode === 'exercise' ? canDo && iscando[index] : canDo"
            @choiceChoose="choiceChoose"
            @submitSingleAnswer = "submitSingleAnswer"
            @changeTouch="changeTouch"
            @goResults="goResults"
            :totalCount="info.length"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

          <determine-type
            v-if="paper.type == 'determine'"
            :ref="'submit'+ index"
            :itemdata="paper"
            :answer="testAnswer[paper.id]"
            :is-current="currentIndex === index"
            :number="index"
            :can-do="canDo"
            :showShadow = "info[info.length - 1].id"
            :subject="subject(paper)"
            :status="status"
            :exerciseMode="exerciseMode"
            :exerciseInfo="exerciseInfo"
            :analysis="paper.analysis"
            :mode="mode"
            :parentTitleAnalysis="paper.parentTitle ? paper.parentTitle.analysis : ''"
            :parentType="paper.parentType ? paper.parentType : ''"
            :disabledData="mode === 'exercise' ? canDo && iscando[index] : canDo"
            @determineChoose="determineChoose"
            @goResults="goResults"
            :totalCount="info.length"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

          <essay-type
            v-if="paper.type == 'essay'"
            :ref="'submit'+index"
            :itemdata="paper"
            :answer="testAnswer[paper.id]"
            :can-do="canDo"
            :showShadow = "info[info.length - 1].id"
            :is-current="currentIndex === index"
            :number="index"
            :mode="mode"
            :parentTitleAnalysis="paper.parentTitle ? paper.parentTitle.analysis : ''"
            :parentType="paper.parentType ? paper.parentType : ''"
            :exerciseMode="exerciseMode"
            :subject="subject(paper)"
            :analysis="paper.analysis"
            :exerciseInfo="exerciseInfo"
            :disabledData="mode === 'exercise' ? canDo && iscando[index] : canDo"
            @submitSingleAnswer = "submitSingleAnswer"
            @goResults="goResults"
            :totalCount="info.length"
            @changeTouch="changeTouch"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

          <fill-type
            v-if="paper.type == 'fill'"
            :ref="'submit'+index"
            :itemdata="paper"
            :answer="testAnswer[paper.id]"
            :can-do="canDo"
            :showShadow = "info[info.length - 1].id"
            :is-current="currentIndex === index"
            :number="index"
            :mode="mode"
            :parentTitleAnalysis="paper.parentTitle ? paper.parentTitle.analysis : ''"
            :parentType="paper.parentType ? paper.parentType : ''"
            :subject="subject(paper)"
            :exerciseMode="exerciseMode"
            :exerciseInfo="exerciseInfo"
            :analysis="paper.analysis"
            :disabledData="mode === 'exercise' ? canDo && iscando[index] : canDo"
            @submitSingleAnswer = "submitSingleAnswer"
            @goResults="goResults"
            :totalCount="info.length"
            @changeTouch="changeTouch"
            :reviewedCount="reviewedCount ? reviewedCount : exerciseInfo ? exerciseInfo.reviewedCount : 0"
          />

        </div>
      </van-swipe-item>
    </van-swipe>
    <!-- 左右滑动按钮 -->
    <div>
      <div
        :class="['left-slide__btn', currentIndex == 0 ? 'slide-disabled' : '']"
        @click="last()"
      >
        <i class="iconfont icon-arrow-left" />
      </div>
      <div
        :class="[
          'right-slide__btn',
          currentIndex == info.length - 1 ? 'slide-disabled' : '',
        ]"
        @click="next()"
      >
        <i class="iconfont icon-arrow-right" />
      </div>
    </div>
  </div>
</template>

<script>
import Api from '@/api';
import { mapState, mapActions } from 'vuex';
import loadScript from 'load-script';
import * as types from '@/store/mutation-types';
import fillType from '../component/fill';
import essayType from '../component/essay';
import headTop from '../component/head';
import choiceType from '../component/choice';
import singleChoice from '../component/single-choice';
import determineType from '../component/determine';
import aiAgent from '@/mixins/aiAgent';
import { Toast } from 'vant';
import _ from 'lodash';
import {
  getQuestionPositionKey,
  getStoredQuestionIndex,
  normalizeQuestionIndex,
  rememberQuestionIndex,
  shouldRenderQuestion,
} from '@/utils/question-position';

const NAVBARHEIGHT = 44;
const WINDOWHEIGHT = document.documentElement.clientHeight - NAVBARHEIGHT;
const QUESTION_RENDER_BUFFER = 1;
const SWITCH_LOCK_DURATION = 140;

export default {
  name: 'ItemBank',
  components: {
    fillType,
    essayType,
    headTop,
    choiceType,
    singleChoice,
    determineType,
  },
  props: {
    info: {
      type: Array,
      default: () => [],
    },
    answer: {
      type: Object,
      default: () => {},
    },
    current: {
      type: Number,
      default: 0,
    },
    showScore: {
      type: Boolean,
      default: true,
    },
    canDo: {
      // 是否是做题模式
      type: Boolean,
      default: true,
    },
    all: {
      // 所有题数
      type: Number,
      default: 0,
    },
    isWrongMode: {
      // 是否是错题模式,只有在解析的时候有
      type: Boolean,
      default: false,
    },
    isExercise: {
      type: Boolean,
      default: false,
    },
    resultShow: {
      type: Boolean,
      default: true,
    },
    exerciseMode: {
      // 做题模式选择
      type: String,
      default: '',
    },
    exerciseInfo: {
      type: Object,
      default: () => {},
    },
    // 试卷iD
    assessment_id: {
      type: String,
      default: ''
    },
    admission_ticket: {
      // 答题凭证
      type: String,
      default: ''
    },
    mode: {
      type: String,
      default: ''
    },
    type: {
      type: String,
      default: ''
    },
    aiAgentRecordId: {
      type: String,
      default: ''
    }
  },
  data() {
    return {
      testData: this.info,
      testAnswer: this.answer,
      currentIndex: this.current,
      height: WINDOWHEIGHT,
      sdkLoaded: false,
      reviewedCount: null,
      status: null,
      iscando: [],
      refreshKey: true,
      myAnswer: null,
      touchable: true,
      questionIndex: 0,
      question: {},
      aiAgentSdk: null,
      questionPositionKey: '',
      isSwitching: false,
      switchTimer: null,
    };
  },
  computed: {
    ...mapState(['cloudSdkCdn', 'isLoadedSdk']),
  },
  watch: {
    answer(val) {
      this.$emit('update:answer', val);
    },
    isWrongMode(val) {
      // 更改为错题模式时需要手动改变当前的currentIndex,并跳转过去
      const targetIndex = normalizeQuestionIndex(this.current - 1, this.info.length, 0);
      this.currentIndex = targetIndex;
      this.rememberCurrentIndex(targetIndex);
      // 设置 immediate: true后可以关闭动画,解决点错题的时候会闪一下的问题
      if (this.$refs.swipe) {
        this.$refs.swipe.swipeTo(targetIndex, { immediate: true });
      }
    },
    current(val, oldval) {
      // 答题卡定位
      const index = normalizeQuestionIndex(Number(val) - 1, this.info.length, this.currentIndex);
      if (index === this.currentIndex || !this.$refs.swipe) {
        return;
      }
      this.rememberCurrentIndex(index);
      this.$refs.swipe.swipeTo(index);
    },
    reviewedCount() {
      if (this.reviewedCount === this.info.length) {
        this.$emit('reviewedCount')
      }
    }
  },
  created() {
    if (!this.cloudSdkCdn) {
      this.setCloudAddress();
    }

    if (!this.isLoadedSdk) {
      loadScript(`https://${this.cloudSdkCdn}/js-sdk-v2/sdk-v1.js?${Date.now()}`, () => {
        this.$store.commit(types.LOADED_CLOUD_SDK);
      })
    }

    this.sdkLoaded = true
    if (this.canDo && this.mode === 'exercise') {

      this.info.forEach((item, index) => {
        this.iscando[index] = this.exerciseInfo.submittedQuestions.filter(subItem => subItem.questionId + '' === item.id).length <= 0;
      });

    }

  },
  async mounted() {
    this.questionPositionKey = getQuestionPositionKey(this.$route);
    this.restoreQuestionPosition();
    this.tryInitAIAgentSdk();
  },
  mixins: [aiAgent],
  methods: {
    ...mapActions(['setCloudAddress']),
    tryInitAIAgentSdk() {
      if (!this.aiAgentRecordId) return;
      Api.meCourseMember({
        query: {
          id: this.$route.query.courseId,
        },
      }).then(res => {
        if (!res.aiTeacherEnabled) return;
         this.aiAgentSdk = this.initAIAgentSdk(this.$store.state.user.aiAgentToken, {
          domainId: res.aiTeacherDomain,
          courseId: res.courseId,
          courseName:res.courseSetTitle,
          lessonId: this.$route.query.targetId,
          assistantName: res.assistantName,
          assistantAvatar: res.assistantAvatar,
        }, 80, 20);
        if (res.studyPlanGenerated) {
          this.aiAgentSdk.setVariable('studyPlanGenerated' ,true)
        } else {
          this.aiAgentSdk.setVariable('studyPlanGenerated' ,false)
        }
        this.aiAgentSdk.boot();
        if (this.canDo) {
          this.aiAgentSdk.showReminder({
            title: `Hi，我是${res.assistantName || '小知老师'}～`,
            content: "我将在你答题过程中随时为你答疑解惑",
            duration: 5000,
          });
        } else {
          this.aiAgentSdk.showReminder({
            title: "战绩新鲜出炉！",
            content: `别独自琢磨，快来找${res.assistantName || '小知老师'}，一起解锁答题背后的奥秘～`,
            duration: 5000,
          });
        }
        const btn = document.getElementById('agent-sdk-floating-button');
        btn?.addEventListener('click', async () => {
          await this.getQuestion();
          this.aiAgentSdk.showReminder({
            title: "遇到问题啦？",
            content: `${res.assistantName || '小知老师'}来为你理清解题思路～`,
            buttonContent: 'teacher.question',
            duration: 5000,
            workflow: {
              workflow: this.canDo ? 'teacher.question.idea' : 'teacher.question.analysis',
              inputs: {
                domainId: res.aiTeacherDomain,
                question: this.question.question,
              }
            },
            chatContent: this.question.content,
          });
        });
      })
    },
    async getQuestion() {
      if (this.aiAgentRecordId) {
        this.question = await Api.getExerciseQuestion({
          query: {
            answerRecordId: this.aiAgentRecordId,
            questionId: this.info[this.questionIndex].id,
          },
        })
      }
    },
    async changeSwiper(index) {
      this.questionIndex = index;
      this.aiAgentSdk && this.aiAgentSdk.hideReminder();
      this.currentIndex = index;
      this.$emit('update:current', index + 1);
      this.$emit('update:slideIndex', index);
      this.rememberCurrentIndex(index);
    },
    // 左滑动
    async last() {
      if (this.currentIndex == 0 || !this.touchable || this.isSwitching) {
        return;
      }
      this.switchToQuestion(this.currentIndex - 1);
    },
    // 右滑动
    async next() {
      if (this.currentIndex == this.info.length - 1 || !this.touchable || this.isSwitching) {
        return;
      }
      this.switchToQuestion(this.currentIndex + 1);
    },
    // 题目类型过滤
    subject(paper) {
      let parentType = '';
      const type = paper.type;
      let typeName;

      if (paper.parentType) {
        parentType = this.$t('courseLearning.material');
        return parentType;
      }

      switch (type) {
        case 'single_choice':
          typeName = this.$t('courseLearning.singleChoice');
          break;
        case 'choice':
          typeName = this.$t('courseLearning.choice');
          break;
        case 'essay':
          typeName = this.$t('courseLearning.essay');
          break;
        case 'uncertain_choice':
          typeName = this.$t('courseLearning.uncertainChoice');
          break;
        case 'determine':
          typeName = this.$t('courseLearning.determine');
          break;
        case 'fill':
          typeName = this.$t('courseLearning.fill');
          break;
        case 'material':
          typeName = this.$t('courseLearning.material');
          break;
        default:
          typeName = '';
      }
      return parentType + typeName;
    },
    // 单选题选择
    singleChoose(response, data) {
      if ( this.exerciseMode === '1' ) {
      this.touchable = false
        this.submitSingleAnswer(this.numberFormatterCode(response) , data)
      }
      this.$set(this.testAnswer[data.id], 0, response);
    },
    // 多选题和不定项选择
    choiceChoose(response, data) {
      this.$set(this.testAnswer, data.id, response);
    },
    changeTouch() {
      this.touchable = false
    },
    // 判断题选择
    determineChoose(response, data) {
      if(this.exerciseMode === '1') {
        this.touchable = false
        this.submitSingleAnswer(this.numberFormatterCode(response, data.type) , data)
      }
        this.$set(this.testAnswer[data.id], 0, Number(response));
    },
    // 单题提交
    submitSingleAnswer: _.debounce(function (response, data) {
      if(data.type === "choice" || data.type === "uncertain_choice"){
        response = this.numberFormatterCode(response)
        response = response.sort()
      }
      Api.submitSingleAnswer({
        query:{
          id: this.exerciseInfo.id
        },
        data:{
          admission_ticket: this.admission_ticket,
          assessment_id: this.assessment_id,
          exerciseMode: this.exerciseMode,
          section_id: data.sectionId,
          item_id: data.itemId,
          question_id: data.id,
          response: response,
        }
      }).then(res=> {
        const idx = this.current === 0 ? this.current : this.current - 1
        this.$refs['submit'+idx][0].refreshChoice(res)
        this.reviewedCount = res.reviewedCount
        this.status = res.status
        this.myAnswer = res.response

        this.touchable = true
        if (res.status === 'right') {
          setTimeout(() => {
            this.next()
          }, 1000);
          this.iscando[idx] = false
        } else {
          this.iscando[idx] = false
        }
      }).catch(err=> {
        this.touchable = true
        Toast.fail(err.message)
      })
    }, 1000),
    // 数值转换英文
    numberFormatterCode(response, type) {
      if (Array.isArray(response)) {
        return response.map((item) => {
          return String.fromCharCode(item + 65)
        })
      } else if (type === "determine") {
        return response === 1 ? String.fromCharCode(84).split('') : String.fromCharCode(70).split('')
      } else {
        return String.fromCharCode(response + 65).split('')
      }
    },

    goResults() {
      this.$emit('goResults');
    },
    switchToQuestion(index) {
      if (!this.$refs.swipe) {
        return;
      }

      const targetIndex = normalizeQuestionIndex(index, this.info.length, this.currentIndex);

      this.isSwitching = true;
      this.rememberCurrentIndex(targetIndex);
      this.$refs.swipe.swipeTo(targetIndex);
      this.releaseSwitchLock();
    },
    releaseSwitchLock() {
      if (this.switchTimer) {
        clearTimeout(this.switchTimer);
      }

      this.switchTimer = setTimeout(() => {
        this.isSwitching = false;
        this.switchTimer = null;
      }, SWITCH_LOCK_DURATION);
    },
    getPositionStorage() {
      if (typeof window === 'undefined') {
        return null;
      }

      return window.sessionStorage;
    },
    rememberCurrentIndex(index = this.currentIndex) {
      rememberQuestionIndex(
        this.getPositionStorage(),
        this.questionPositionKey || getQuestionPositionKey(this.$route),
        index,
        this.info.length,
      );
    },
    restoreQuestionPosition() {
      this.$nextTick(() => {
        if (!this.info.length || !this.$refs.swipe) {
          return;
        }

        const restoredIndex = getStoredQuestionIndex(
          this.getPositionStorage(),
          this.questionPositionKey,
          this.info.length,
          this.currentIndex,
        );

        this.currentIndex = restoredIndex;
        this.questionIndex = restoredIndex;
        this.$emit('update:current', restoredIndex + 1);
        this.$emit('update:slideIndex', restoredIndex);
        this.$refs.swipe.swipeTo(restoredIndex, { immediate: true });
      });
    },
    // Only keep nearby question content mounted; van-swipe-item shells remain for positioning.
    shouldRenderSlide(index) {
      return shouldRenderQuestion(index, this.currentIndex, this.info.length, QUESTION_RENDER_BUFFER);
    }
  },
  destroyed(){
    if (this.switchTimer) {
      clearTimeout(this.switchTimer);
    }
    this.$store.commit(types.DESTROY_CLOUD_SDK);
  }
};
</script>

<style></style>

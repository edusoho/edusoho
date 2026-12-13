<template>
  <div class="brush-exercise-directory-exam">
    <template v-if="exercise.length">
      <van-list :finished="finished" finished-text="" @load="onLoad">
        <div
          class="directory-exam-warp"
          v-for="(item, index) in exercise"
          :key="index"
        >
          <div class="exam-left" v-if="item.assessment">
            <div class="exam-title">{{ item.assessment.name }}</div>
            <div class="exam-score">
              {{ item.assessment.question_count }}题/
              {{ item.assessment.total_score }}分
            </div>
          </div>
          <div class="exam-right" v-if="isMember">
            <div class="text-12 whitespace-nowrap p-4 px-8" :class="[getBtnText(item).class]" @click="clickBtn(item)" style="line-height: 20px; border-radius: 6px;">
              {{ getBtnText(item).text }}
            </div>
          </div>
        </div>
      </van-list>
    </template>
    <e-loading-state
      v-if="displayState !== 'ready'"
      :layout="exercise.length ? 'text' : 'list'"
      :rows="exercise.length ? 1 : 3"
      :status="displayState"
      :empty-text="$t('questionBank.noAssessments')"
      :error-text="$t('loading.readFailed')"
    />
  </div>
</template>

<script>
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import { getBtnText } from '@/utils/itemBank-status.js';
import { mapState } from 'vuex';
import { closedToast } from '@/utils/on-status.js';

export default {
  components: {
    ELoadingState,
  },
  data() {
    return {
      loading: false,
    };
  },
  props: {
    exercise: {
      type: Array,
      default() {
        return [];
      },
    },
    isLoading: {
      type: Boolean,
      default: true,
    },
    displayState: {
      type: String,
      default: 'pending',
    },
    finished: {
      type: Boolean,
      default: false,
    },
  },
  computed: {
    ...mapState('ItemBank', {
      isMember: state => state.ItemBankExercise.isMember,
      ItemBankExercise: state => state.ItemBankExercise,
    }),
  },
  watch: {
    isLoading: {
      handler: 'handleLoad',
    },
  },
  created() {},
  methods: {
    onLoad() {
      this.$emit('loadMore');
    },
    handleLoad(e) {
      this.loading = e;
    },
    getBtnText(item) {
      return getBtnText(item.latestAnswerRecord?.status || '');
    },
    startDo(item) {
      if (this.ItemBankExercise?.status == 'closed') {
        closedToast('exercise')
        return
      }

      const query = {
        mode: 'start',
        type: 'assessment',
        title: item.assessment.name,
        exerciseId: item.exerciseId,
        assessmentId: item.assessment.id,
        moduleId: item.moduleId,
      };
      this.$router.push({ path: '/brushDo', query });
    },
    continueDo(item) {
      if (this.ItemBankExercise?.status == 'closed') {
        closedToast('exercise')
        return
      }

      const query = {
        mode: 'continue',
        type: 'assessment',
        title: item.assessment.name,
        exerciseId: item.exerciseId,
        assessmentId: item.assessment.id,
        moduleId: item.moduleId,
        answer_record_id: item.latestAnswerRecord.answerRecordId,
      };
      this.$router.push({ path: '/brushDo', query });
    },
    goResult(item) {
      const query = {
        type: 'assessment',
        title: item.assessment.name,
        exerciseId: item.exerciseId,
        assessmentId: item.assessment.id,
        moduleId: item.moduleId,
      };
      const answerRecordId = item.latestAnswerRecord.answerRecordId;
      this.$router.push({
        path: `/brushResult/${answerRecordId}`,
        query,
      });
    },
    clickBtn(item) {
      const status = item.latestAnswerRecord?.status;
      switch (status) {
        case 'doing':
        case 'paused':
          this.continueDo(item);
          break;
        case 'reviewing':
        case 'finished':
          this.goResult(item);
          break;
        default:
          this.startDo(item);
          break;
      }
    },
  },
};
</script>

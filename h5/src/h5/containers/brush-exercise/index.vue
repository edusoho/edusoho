<template>
  <div>
    <e-loading v-if="isLoading" transparent />
    <e-loading-state
      v-if="detailReadStatus !== 'ready'"
      layout="page"
      :status="detailReadStatus"
      :empty-text="$t('learning.noQuestionBank')"
      :error-text="$t('loading.readFailed')"
    />
    <component :is="currentComp" v-show="detailReadStatus === 'ready'" />
  </div>
</template>

<script>
import joinAfter from './joinAfter';
import joinBefore from './joinBefore';
import { mapState, mapActions } from 'vuex';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import { getItemBankReadStatus } from '@/store/modules/item-bank-exercise';

export default {
  components: { ELoadingState },
  data() {
    return {
      currentComp: '',
    };
  },
  computed: {
    ...mapState('ItemBank', {
      isMember: state => state.ItemBankExercise.isMember,
      detailRead: state => state.readStates.detail,
    }),
    ...mapState({
      isLoading: state => state.isLoading,
    }),
    detailReadStatus() {
      return getItemBankReadStatus(this.detailRead, this.$route.params.id);
    },
  },
  watch: {
    isMember: {
      handler: 'joinStatusChange',
      // immediate: true,
      deep: true,
    },
  },
  created() {
    this.getData();
    this.getDataItemBank()
  },
  methods: {
    ...mapActions('ItemBank', [
      'setItemBankExercise',
      'getDirectoryModules',
      'getDataItemBankReviews',
    ]),
    getData() {
      const id = Number(this.$route.params.id);
      if (id) {
        this.setItemBankExercise(id)
        this.getDirectoryModules(id);
      }
    },
    joinStatusChange(status) {
      this.currentComp = '';
      if (status) {
        this.currentComp = joinAfter;
      } else {
        this.currentComp = joinBefore;
      }
    },
    // 获取题库评论数据
    getDataItemBank() {
      const targetId = Number(this.$route.params.id);
      const targetType = 'item_bank_exercise';
      this.getDataItemBankReviews({ targetId, targetType });
    },
  },
};
</script>

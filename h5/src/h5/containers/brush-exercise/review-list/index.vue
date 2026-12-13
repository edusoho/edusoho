<template>
  <div>
    <e-loading-state
      v-if="reviewsReadStatus !== 'ready'"
      layout="list"
      :status="reviewsReadStatus"
      :empty-text="defaulValue"
      :error-text="$t('loading.readFailed')"
    />
    <e-panel
      v-else
      :title="title"
      :need-flex="false"
      :defaul-value="defaulValue"
    >
      <moreMask
        v-if="reviews.length"
        :max-height="400"
        @maskLoadMore="loadMore"
      >
        <template v-for="(item, index) in reviews">
          <review :review="item" :is-class="isBank" :key="index" />
        </template>
      </moreMask>
    </e-panel>
  </div>
</template>
<script>
import review from '&/components/e-review';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import moreMask from '@/components/more-mask';
import { mapState } from 'vuex';
import { getItemBankReadStatus } from '@/store/modules/item-bank-exercise';
export default {
  name: 'ReviewList',
  components: {
    review,
    moreMask,
    ELoadingState,
  },
  props: ['title', 'defaulValue', 'type'],
  data() {
    return {
      maxShowNum: 5,
      type1: 'classroom',
    };
  },
  computed: {
    ...mapState('ItemBank', {
      reviews: state => state.reviews,
      reviewsRead: state => state.readStates.reviews,
      targetId: state => state.ItemBankExercise.id,
    }),
    reviewsReadStatus() {
      return getItemBankReadStatus(this.reviewsRead, this.$route.params.id);
    },
    isBank() {
      return this.type === 'item_bank_exercise';
    },
  },
  methods: {
    loadMore() {
      this.$router.push({
        path: `/comment/${this.targetId}`,
        query: {
          type: this.type,
        },
      });
    },
  },
};
</script>

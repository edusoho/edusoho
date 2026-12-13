<template>
  <div>
    <search :target-id="targetId" :course-id="courseId" @on-search="onSearch"/>

    <student-wrong-question-table
      class="mt24"
      :data="wrongQuestionList"
      :pagination="pagination"
      :loading="loading"
      @event-communication="eventCommunication"
    />

    <view-detail-modal
      v-if="visible"
      :visible="visible"
      :current-id="currentId"
      :current-order="currentOrder"
      :target-type="targetType"
      :target-id="targetId"
      :course-id="courseId"
      :search-params="searchParams"
      @event-communication="eventCommunication"
    />
  </div>
</template>

<script>
import { WrongBookStudentWrongQuestion } from 'common/vue/service/index.js';
import Search from './Search.vue';
import ViewDetailModal from './ViewDetailModal.vue';
import StudentWrongQuestionTable from './StudentWrongQuestionTable.vue';

export default {
  name: 'CourseManageWrongQuestion',

  components: {
    Search,
    ViewDetailModal,
    StudentWrongQuestionTable
  },

  data() {
    return {
      targetType: 'course',
      targetId: $('.js-course-set-id').val(),
      courseId: $('.js-course-id').val(),
      pagination: {
        hideOnSinglePage: true,
        current: 1,
        total: 0
      },
      loading: false,
      wrongQuestionList: [],
      visible: false,
      currentId: '0',
      currentOrder: 0,
      searchParams: {},
    }
  },

  created() {
    this.fetchWrongQuestion();
  },

  methods: {
    onSearch(params) {
      this.pagination.current = 1;
      this.searchParams = params;
      this.fetchWrongQuestion(params);
    },

    handleTableChange(pagination) {
      this.pagination.current = pagination.current;
      this.fetchWrongQuestion(this.searchParams);
    },

    async fetchWrongQuestion(params = {}) {
      this.loading = true;

      try {
        const apiParams = {
          query: {
            targetId: this.targetId,
            targetType: this.targetType
          },
          params: Object.assign({
            courseId: this.courseId,
            offset: (this.pagination.current - 1) * 10,
            limit: 10
          }, params),
        };

        const response = await WrongBookStudentWrongQuestion.get(apiParams);
        
        this.wrongQuestionList = response.data || [];
        this.pagination.total = response.paging ? response.paging.total : 0;
      } catch (error) {
        console.error('Failed to fetch wrong questions:', error);
        this.wrongQuestionList = [];
        this.pagination.total = 0;
      } finally {
        this.loading = false;
      }
    },

    handleClickViewDetails(data) {
      this.currentId = data.id;
      this.currentOrder = data.order;
      this.visible = true;
    },

    eventCommunication(params) {
      const { type, data } = params;

      if (type === 'pagination') {
        this.handleTableChange(data);
        return;
      }

      if (type === 'view-detail') {
        this.handleClickViewDetails(data);
        return;
      }

      if (type === 'modal-cancel') {
        this.visible = false;
      }
    }
  }
}
</script>

<template>
  <div class="course-detail">
    <e-loading v-if="isLoading" transparent />
    <e-loading-state
      v-if="entryReadState !== 'ready'"
      :status="entryReadState"
      layout="page"
      :error-text="$t('loading.readFailed')"
    />
    <component
      :is="currentComp"
      :details="details"
      :plan-details="planDetails"
    />
  </div>
</template>

<script>
import joinAfter from './join-after.vue';
import joinBefore from './join-before.vue';
import { mapState } from 'vuex';
import Api from '@/api';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import { Toast } from 'vant';

export default {
  components: { ELoadingState },
  data() {
    return {
      details: {
        isEmpty: true,
        summary: '',
        joinStatus: false,
        courses: [],
        teachers: [],
        assistants: [],
        headTeacher: {},
        access: {
          code: '加载中',
        },
        cover: '',
        reviews: [],
        myReview: null,
        classId: 0,
        vipLevel: null,
      },
      planDetails: {
        title: '',
        service: [],
        price: '0',
        studentNum: 0,
        expiryMode: 'forever',
        expiryValue: '0',
        vipLevel: null,
        hitNum: '0',
      },
      currentComp: '',
      entryReadState: 'pending',
    };
  },
  computed: {
    ...mapState({
      isLoading: state => state.isLoading,
    }),
  },
  watch: {
    'details.joinStatus': {
      handler(status) {
        this.getComponent(status);
      },
    },
  },
  created() {
    const classroomId = this.$route.params.id;
    Api.getClassroomDetail({
      query: { classroomId },
    })
      .then(res => {
        if (!res.member) {
          this.$router.push({
            path: `/goods/${res.goodsId}/show`,
          });
          return;
        }
        this.getComponent(res.member);
        this.getDetails(res);
        this.entryReadState = 'ready';
      })
      .catch(err => {
        this.entryReadState = 'error';
        Toast.fail(err.message);
      });
  },
  methods: {
    getDetails(res) {
      const isEmpty = Object.keys(res).length === 0;
      const summary = res.about;
      const joinStatus = !isEmpty && res.member;
      const {
        courses,
        teachers,
        assistants,
        buyable,
        vipLevel,
        headTeacher,
        access,
        reviews,
        myReview,
        expiryMode,
        member,
        expiryValue,
        title,
        price,
        studentNum,
        service,
        goodsId,
        specsId,
        hitNum,
        vipDeadline,
        status
      } = res;
      const cover = res.cover.large;
      const classId = res.id;
      const planDetails = {
        title,
        service,
        price,
        studentNum,
        expiryMode,
        expiryValue,
        vipLevel,
        hitNum,
        vipDeadline
      };

      this.planDetails = planDetails;
      this.details = {
        summary,
        joinStatus,
        isEmpty,
        courses,
        classId,
        buyable,
        vipLevel,
        teachers,
        assistants,
        headTeacher,
        access,
        cover,
        reviews,
        myReview,
        member,
        goodsId,
        specsId,
        status,
      };
    },
    getComponent(status) {
      this.currentComp = status ? joinAfter : joinBefore;
    },
  },
};
</script>

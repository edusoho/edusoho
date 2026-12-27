<template>
  <div class="class-catalog">
    <div
      class="class-catalog__item clearfix"
      v-for="course in courses"
      :key="course.id"
      @click="gotoCourse(course)"
    >
      <div class="item-img pull-left relative">
        <img :src="course.courseSet.cover.small" alt="" />
        <div v-if="videoQualityLabelEnabled && course.videoMaxLevel === '2k'" class="absolute left-0 bottom-0 px-8 text-white text-12 font-medium bg-black bg-opacity-80" style="padding-top: 2px; padding-bottom: 2px; line-height: 20px;">2K 优享</div>
        <div v-if="videoQualityLabelEnabled && course.videoMaxLevel === '4k'" class="absolute left-0 bottom-0 px-8 text-[#492F0B] text-12 font-medium bg-gradient-to-l from-[#F7D27B] to-[#FCEABE]" style="padding-top: 2px; padding-bottom: 2px; line-height: 20px;">4K 臻享</div>
      </div>
      <div class="item-info pull-left">
        <p class="item-info__title text-overflow">
          {{ course.courseSet.title }}
        </p>
        <template v-if="hidePrice !== '1' && course.hidePrice !== '1'">
          <p
            class="item-info__price"
            v-if="course.originPrice2.currency === 'coin'"
          >
            {{ course.originPrice2.coinAmount }}{{ course.originPrice2.coinName }}
          </p>
          <p
            class="item-info__price"
            v-if="course.originPrice2.currency === 'RMB'"
          >
            ￥{{ course.originPrice2.amount }}
          </p>
        </template>
        <template v-else>
          <p class="item-info__price">&nbsp;</p>
        </template>
        <p class="item-info__plan clearfix">
          <span class="pull-left item-info__plan-mw text-overflow">{{
            course.title
          }}</span>
          <span class="pull-right">共{{ course.compulsoryTaskNum }}{{ $t('goods.lesson') }}</span>
        </p>
      </div>
    </div>
    <div v-if="page < page_count" class="load-more__footer" @click="loadMore">
      {{ $t('goods.more') }}
    </div>
    <div v-if="page >= page_count" class="load-more__footer">
      {{ $t('goods.noMore') }}
    </div>
  </div>
</template>

<script>
import { mapState } from 'vuex';
import { Toast } from 'vant';
import Api from '@/api';
import {
  buildSourceCourseGoodsRoute,
} from '@/utils/source-goods-course';

const PAGE_NUM = 5;
export default {
  computed: {
    ...mapState(['courseSettings']),
    videoQualityLabelEnabled() {
      return Number(this.courseSettings?.video_quality_label_enabled ?? 1);
    },
  },
  data() {
    return {
      page: 1, // 当前分页
      page_count: '', // 总分页
      courses: [],
    };
  },
  props: {
    /**
     * 作假分页，无须请求远程
     */
    classroomCourses: {
      type: Array,
      default: () => [],
    },
    hidePrice: {
      type: String,
      default: '0'
    },
    goodsId: {
      type: [Number, String],
      default: 0,
    }
  },
  methods: {
    gotoCourse: async function(course) {
      const fromGoodsId = Number(this.goodsId);
      if (!Number.isInteger(fromGoodsId) || fromGoodsId <= 0) {
        return;
      }

      try {
        const courseDetail = await Api.getCourseDetail({
          query: {
            courseId: course.id,
          },
          params: {
            fromGoodsId,
          },
        });
        const route = buildSourceCourseGoodsRoute({
          courseGoodsId: courseDetail.courseGoodsId || courseDetail.goodsId,
          fromGoodsId,
        });

        if (!courseDetail.sourceGoods || !courseDetail.sourceGoods.valid || !route) {
          Toast(this.$t('goods.pleaseJoinTheCourses'));
          return;
        }

        this.$router.push(route);
      } catch (e) {
        Toast(this.$t('goods.pleaseJoinTheCourses'));
      }
    },
    loadMore: function() {
      const start = this.page * PAGE_NUM;
      this.courses = this.courses.concat(
        this.classroomCourses.slice(start, start + PAGE_NUM),
      );
      this.page += 1;
    },
  },
  watch: {
    classroomCourses: {
      immediate: true,
      handler(val) {
        this.page_count = Math.ceil(val.length / PAGE_NUM);
        this.courses = val.slice(0, PAGE_NUM);
      },
    },
  },
};
</script>

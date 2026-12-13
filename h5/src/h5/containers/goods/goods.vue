<template>
  <div>
    <e-loading-state v-bind="base" layout="page" @retry="getGoodsCourse(pageGeneration)" />
    <div v-if="base.status === 'pending'" class="info-buy goods-action-placeholder">
      <e-loading-state layout="action" />
    </div>
    <div class="goods" v-if="base.status === 'ready'" :key="goods.id">
      <div class="goods-detail">
        <div class="goods-detail__banner" :class="{ 'goods-cover-placeholder': !coverReady }">
          <img v-if="goods.images && goods.images.large" v-show="coverReady" :src="goods.images.large"
            alt="" @load="coverReady = true" @error="coverReady = false" />
        </div>

        <discount
          v-if="currentSku.displayPriceObj && currentSku.hidePrice !== '1' && goods.discount"
          :currentSku="currentSku"
          :goods="goods"
        />

        <detail
          :goods="goods"
          :currentSku="currentSku"
          :goods-setting="goodsSetting"
        />

        <vip
          v-if="currentSku.hidePrice !== '1' && currentSku.vipLevelInfo && vipSwitch"
          :currentSku="currentSku"
          :type="goods.type"
        />
        <specs
          v-if="goods.specs.length > 1 || currentSku.services"
          :goods="goods"
          :currentSku="currentSku"
          @changeSku="changeSku"
        />

        <certificate
          v-if="currentSku.hasCertificate"
          :selectedPlanId="currentSku.targetId"
        />

        <enter-learning
          v-if="
            componentsInfo.mpQrCode &&
              Object.keys(componentsInfo.mpQrCode).length
          "
          :qr-info="componentsInfo.mpQrCode"
        />
      </div>

      <div class="goods-info">
        <ul id="goods-info__nav" class="goods-info__nav">
          <li @click="onActive(0, 'introduction')">
            <a :class="active == 0 ? 'active' : ''" href="javascript:;">{{ $t('goods.intro') }}</a>
          </li>
          <li @click="onActive(1, 'teacher')">
            <a :class="active == 1 ? 'active' : ''" href="javascript:;">{{ $t('goods.teacher') }}</a>
          </li>
          <li @click="onActive(2, 'bindItemBank')">
            <a :class="active == 2 ? 'active' : ''" href="javascript:;">题库</a>
          </li>
          <li @click="onActive(3, 'catalog')">
            <a :class="active == 3 ? 'active' : ''" href="javascript:;">{{ $t('goods.catalogue') }}</a>
          </li>
          <li
            @click="onActive(4, 'evaluate')"
            v-if="
              (show_course_review == 1 && goods.type === 'course') ||
                (show_classroom_review == 1 && goods.type === 'classroom')
            "
          >
            <a :class="active == 4 ? 'active' : ''" href="javascript:;">{{ $t('goods.comment') }}</a>
          </li>
        </ul>

        <!-- 简介 -->
        <section class="js-scroll-top goods-info__item" id="introduction">
          <div class="goods-info__title">{{ $t('goods.intro') }}</div>
          <div class="info-introduction" v-html="summary"></div>
        </section>

        <!-- 教师 -->
        <section class="js-scroll-top goods-info__item" id="teacher">
          <div class="goods-info__title">{{ $t('goods.teacherStyle') }}</div>
          <teacher :teachers="currentSku.teachers" />
        </section>

        <!-- 绑定的题库-->
        <section class="js-scroll-top goods-info__item flex flex-col space-y-12" id="bindItemBank">
          <div class="flex justify-between">
            <div class="goods-info__title">题库</div>
            <div v-if="bindItemBankList.length > 2" class="flex items-center goods-info__title" style="color: #919399; font-weight: 400;" @click="goItemBank">
              <div class="">{{ `查看全部（${bindItemBankList.length}）` }}</div>
              <van-icon name="arrow" />
            </div>
          </div>
          <div v-if="itemBank.status === 'empty'">
            <div class="goods-info__title" style="color: #919399; font-weight: 400;">暂无题库</div>
          </div>
          <e-loading-state v-else-if="itemBank.status !== 'ready'" v-bind="bankFeedback" layout="list" @retry="retryBank" />
          <div v-else class="space-y-12">
            <goods-item-bank :item="bindItemBankList[0]" :hidePrice = "currentSku.hidePrice" />
            <goods-item-bank v-if="bindItemBankList.length > 1" :item="bindItemBankList[1]" :hidePrice = "currentSku.hidePrice" />
          </div>
        </section>

        <!-- 目录： 课程和班级在这里的表现不一致，需要通过product.targetType来做变化，其他应该以数据为准 -->
        <section
          v-if="goods.product.targetType === 'course'"
          class="js-scroll-top goods-info__item"
          id="catalog"
        >
          <div class="goods-info__title">{{ $t('goods.tableOfContents') }}</div>
          <!-- 课程详情 -->
          <e-loading-state v-if="flat.status === 'error'" v-bind="flat" @retry="retryCoursePart('flat')" />
          <e-loading-state v-else-if="flat.status === 'pending' && catalog.status === 'ready' && currentSku.taskDisplay == 1"
            :rows="0" :label="$t('loading.preparingLesson')" />
          <e-loading-state v-if="catalog.status !== 'ready' && catalog.status !== 'empty'"
            v-bind="catalog" layout="list" @retry="retryCatalog" />
          <afterjoin-directory v-else-if="currentSku.taskDisplay == 1" :key="planGeneration" :goods="goods" :plan-course="planCourse" />
          <div class="goods-empty-content" v-else>
            <img src="static/images/goods/empty-content.png" alt="">
            <p>{{ $t('goods.tableOfContentsEmpty') }}</p>
          </div>
        </section>

        <section
          v-if="goods.product.targetType === 'classroom'"
          class="js-scroll-top goods-info__item"
          id="catalog"
        >
          <div class="flex justify-between items-center">
            <div class="goods-info__title">{{ $t('goods.learningCatalog') }}</div>
            <div class="flex items-center bg-fill-7 py-4 px-12 rounded-full" @click="goSearch">
              <IconSearch />
              <label class="ml-4 text-text-6">{{ $t('e.searchCourse') }}</label>
            </div>
          </div>
          <!-- 学习课程目录 -->
          <e-loading-state v-if="componentsState.status !== 'ready'" v-bind="componentsState" layout="list" @retry="retryComponents" />
          <classroom-courses v-else-if="componentsInfo.classroomCourses && componentsInfo.classroomCourses.length > 0"
            :classroomCourses="componentsInfo.classroomCourses" :hidePrice = "currentSku.hidePrice"
            :goods-id="goods.id"
          />
          <div class="w-full flex flex-col items-center pt-28" style="height: 223px;" v-else>
            <img style="width: 142px; height: 116px;" src="static/images/classroom/none-course.png" alt="暂无课程" />
            <span class="mt-12 text-text-6 text-14">暂无课程</span>
          </div>
        </section>

        <!-- 评价 -->
        <section
          class="js-scroll-top goods-info__item"
          id="evaluate"
          v-if="
            (show_course_review == 1 && goods.type == 'course') ||
              (show_classroom_review == 1 && goods.type == 'classroom')
          "
        >
          <div class="goods-info__title">{{ $t('goods.courseEvaluation') }}</div>
          <reviews
            v-if="
              (show_course_review == 1 && goods.type == 'course') ||
                (show_classroom_review == 1 && goods.type == 'classroom')
            "
            :target-type="'goods'"
            :target-id="parseInt($route.params.id)"
            :limit="5"
            progressive
          ></reviews>
          <div v-else class="info-introduction">
            {{ $t('goods.noContent') }}
          </div>
        </section>

        <!-- 猜你想学 -->
        <section class="goods-info__item">
          <e-loading-state v-if="componentsState.status !== 'ready'" v-bind="componentsState" layout="list" @retry="retryComponents" />
          <Recommend v-else
            :goods="goods"
            :recommendGoods="
              componentsInfo.recommendGoods
                ? componentsInfo.recommendGoods.slice(0, 4)
                : componentsInfo.recommendGoods
            "
          >
            <span slot="title">{{ $t('goods.guessYouWantToLearn') }}</span>
          </Recommend>
        </section>

        <!-- 收藏/购买 -->
        <buy
          :goods="goods"
          :currentSku="currentSku"
          :is-favorite="goods.isFavorite"
          :hide-join-button="hideJoinButton || !currentSku.targetId"
          :action-state="detailState"
          @retry-action="retryCoursePart('detail')"
          @update-data="updateFavorite"
        />

        <!-- 回到顶部 -->
        <back-to-top v-show="backToTopShow" />
      </div>
    </div>
  </div>
</template>

<script>
import { readFailure, redirectsToLogin } from '@/utils/goods-loading';
import Discount from './components/discount';
import Detail from './components/detail';
import Specs from './components/specs';
import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';
import Certificate from './components/certificate';
import Vip from './components/vip';
import EnterLearning from './components/enter-learning';
import IconSearch from '&/components/IconSvg/IconSearch.vue';
import Teacher from './components/teacher';
import Reviews from '@/containers/review';
import Recommend from './components/recommend';
import Buy from './components/buy';
import BackToTop from './components/back-to-top';
import AfterjoinDirectory from './components/afterjoin-directory';
import ClassroomCourses from './components/classroom-courses';
import initShare from '@/utils/weiixn-share-sdk';
import GoodsItemBank from '@/components/item-bank/goods-item-bank.vue';

import Api from '@/api';
import {Toast} from 'vant';
import {mapActions, mapState} from 'vuex';
import { getExternalSourceGoodsId } from '@/utils/source-goods-course';

export default {
  data() {
    return {
      goods: {},
      product: {},
      currentSku: {}, // 当前学习计划
      active: 0, // 判断nav当前active
      timer: null,
      flag: true, // 点击取消滚动监听
      backToTopShow: false, // 是否显示回到顶部
      componentsInfo: {}, // 组件数据
      pageGeneration: 0,
      planGeneration: 0,
      planCourse: null,
      base: { status: 'pending' },
      detailState: { status: 'pending' },
      tree: { status: 'pending' },
      flat: { status: 'pending' },
      componentsState: { status: 'pending' },
      itemBank: { status: 'pending' },
      coverReady: false,
      show_review: this.$store.state.goods.show_review,
      show_course_review: this.$store.state.goods.show_course_review,
      show_classroom_review: this.$store.state.goods.show_classroom_review,
      bindItemBankList: [],
    };
  },
  components: {
    ELoadingState,
    Discount,
    Specs,
    Detail,
    Teacher, // 教师风采
    Reviews, // 课程评价
    Recommend, // 猜你想学
    Buy, // 购买按钮
    BackToTop, // 回到顶部
    AfterjoinDirectory,
    ClassroomCourses,
    Certificate,
    EnterLearning,
    Vip,
    IconSearch,
    GoodsItemBank
  },
  computed: {
    ...mapState(['vipSwitch']),
    ...mapState({
      goodsSetting: state => state.goodsSettings
    }),
    summary() {
      if (!this.goods.summary) return this.$t('goods.noIntrodution');
      return this.goods.summary;
    },
    catalog() {
      if (this.detailState.status === 'error') return this.detailState;
      if (this.tree.status === 'error') return this.tree;
      return this.detailState.status === 'ready' ? this.tree : this.detailState;
    },
    bankFeedback() {
      return this.componentsState.status === 'error' ? this.componentsState : this.itemBank;
    },
    sourceGoodsId() {
      return getExternalSourceGoodsId(this.$route, this.goods.id || this.$route.params.id);
    },
    hasValidSourceGoods() {
      const sourceGoods = this.sourceGoodsForRoute(this.$route);
      return !!(
        this.sourceGoodsId &&
        sourceGoods &&
        sourceGoods.valid &&
        Number(sourceGoods.id) === Number(this.sourceGoodsId)
      );
    },
    hideJoinButton() {
      return !!(
        this.goods &&
        this.goods.product &&
        this.goods.product.targetType === 'course' &&
        this.hasValidSourceGoods
      );
    },
  },
  methods: {
    ...mapActions('course', ['getCourse', 'getCourseLessons']),
    sourceGoodsForRoute(route) {
      if (!this.planCourse || !this.planCourse.isCurrent() ||
        route !== this.$route || String(this.goods.id) !== String(route.params.id)) return;
      return this.planCourse.details.sourceGoods;
    },
    async getGoodsCourse(page) {
      this.base = { status: 'pending' };
      let goods;
      try {
        goods = await Api.getGoodsCourse({
          query: { id: this.$route.params.id },
          params: { preview: 1 },
        });
      } catch (error) {
        if (page === this.pageGeneration) {
          this.base = readFailure(error);
          Toast.fail(this.base.retryable ? this.base.errorText : error.message);
        }
        return;
      }
      if (page !== this.pageGeneration) return;
      this.goods = goods;
      const target = goods.product.target;
      await this.changeSku(this.$route.query.targetId || target.defaultCourseId || target.id);
    },
    goSearch() {
      this.$router.push({ path: '/search', query: { id: this.goods.product.targetId } });
    },
    goItemBank() {
      this.$router.push({ path: '/goods/itemBank', query: { bindId: this.currentSku.targetId, bindType: this.goods.product.targetType } });
    },
    share(message) {
      let desc = ''
      if (message.desc) {
        desc = message.desc.replace(/<\/?.+?>/g, '')
      }
      const shareMessage = {
        title: message.title || '',
        link: message.link,
        imgUrl: message.imgUrl,
        desc: desc || this.$t('goods.findAGoodContent')
      };
      const page = this.pageGeneration;
      initShare({ ...shareMessage, isCurrent: () => page === this.pageGeneration });
    },
    async changeSku(targetId) {
      // The specs popup can confirm without a new selection.
      if (!targetId) return;
      const page = this.pageGeneration;
      const plan = ++this.planGeneration;
      const route = this.$route;
      const isCurrent = () => page === this.pageGeneration && plan === this.planGeneration && route === this.$route;
      const sku = this.goods.specs.find(spec => spec.targetId == targetId);
      // List links identify a course, which may no longer have a sale spec.
      // Keep that course's reads and the goods content without selecting another plan.
      this.goods.specs.forEach(spec => this.$set(spec, 'active', spec === sku));
      this.currentSku = sku || {};
      this.base = { status: 'ready' };
      this.itemBank = { status: 'pending' };
      this.bindItemBankList = [];
      this.detailState = { status: 'pending' };
      this.tree = { status: 'pending' };
      this.flat = { status: 'pending' };
      // Old learning pages can still commit their aggregate to the shared store.
      // This goods view reads its own plan's responses throughout the directory.
      this.planCourse = {
        isCurrent,
        canOpenTask: () => isCurrent() && this.flat.status === 'ready' &&
          this.detailState.status === 'ready' && this.tree.status === 'ready',
        details: {},
        OptimizationCourseLessons: [],
        nextStudy: {},
      };
      let aggregateFailed = false;
      this._coursePayload = {
        courseId: targetId,
        fromGoodsId: this.sourceGoodsId,
        progressive: {
          isCurrent,
          requests: {},
          onNextStudy: data => { this.planCourse.nextStudy = data; },
          onPart: (part, status, data, error) => {
            if (status === 'ready') {
              if (part === 'detail') this.planCourse.details = data;
              if (part === 'tree') this.planCourse.OptimizationCourseLessons = data;
            }
            const field = part === 'detail' ? 'detailState' : part;
            this[field] = status === 'error' ? readFailure(error) :
              { status: status === 'ready' && part === 'tree' && !data.length ? 'empty' : status };
            if (aggregateFailed && this.detailState.status === 'ready' && this.flat.status === 'ready' &&
              ['ready', 'empty'].includes(this.tree.status)) {
              this.finishCourse();
            }
          },
        },
      };
      if (this.goods.product.targetType === 'course') {
        const loadCourse = this.$store.state.token ? this.getCourseLessons : this.getCourse;
        try {
          await loadCourse(this._coursePayload);
        } catch (error) {
          if (!isCurrent()) return;
          if (redirectsToLogin(error)) return;
          aggregateFailed = true;
          Toast.fail(readFailure(error).errorText);
        }
      } else {
        this.detailState = { status: 'ready' };
      }
      if (!isCurrent()) return;
      if (!aggregateFailed) this.finishCourse();
      // Components are goods-scoped. Each plan's bindings follow its course
      // aggregate and the same components read, including during a rapid switch.
      this._settledPlan = plan;
      if (!this._componentsRead) this._componentsRead = this.getGoodsCourseComponents(page);
      const loaded = await this._componentsRead;
      if (loaded && isCurrent()) await this.getBindItemBank(page, plan);
    },
    finishCourse() {
      this.goods.hasExtension = true;
      if (this._shared) return;
      this._shared = true;
      this.share({
        title: this.goods.title,
        link: window.location.href.split('#')[0] + '#' + this.$route.fullPath,
        imgUrl: this.goods.images && this.goods.images.small,
        desc: this.goods.summary,
      });
    },
    async retryCoursePart(part) {
      if (!this._coursePayload || !this._coursePayload.progressive.isCurrent()) return;
      try {
        await this.getCourse({ ...this._coursePayload, parts: [part] });
      } catch (error) {
        // The part's onPart callback has already updated its local feedback.
      }
    },
    retryCatalog() {
      return this.retryCoursePart(this.detailState.status === 'error' ? 'detail' : 'tree');
    },
    async getGoodsCourseComponents(page) {
      this.componentsState = { status: 'pending' };
      try {
        const result = await Api.getGoodsCourseComponents({
          query: { id: this.$route.params.id },
          params: { componentTypes: ['teachers', 'reviews', 'recommendGoods', 'classroomCourses'] },
        });
        if (page !== this.pageGeneration) return false;
        this.componentsInfo = result;
        this.componentsState = { status: 'ready' };
        return true;
      } catch (error) {
        if (page === this.pageGeneration) this.componentsState = readFailure(error);
        return false;
      }
    },
    async retryComponents() {
      if (this.componentsState.status !== 'error' || !this.componentsState.retryable) return;
      const page = this.pageGeneration;
      const plan = this.planGeneration;
      this._componentsRead = this.getGoodsCourseComponents(page);
      if (await this._componentsRead && page === this.pageGeneration &&
        plan === this.planGeneration && this._settledPlan === plan) {
        await this.getBindItemBank(page, plan);
      }
    },
    retryBank() {
      if (this.componentsState.status === 'error') return this.retryComponents();
      if (this.itemBank.status === 'error') return this.getBindItemBank(this.pageGeneration, this.planGeneration);
    },
    onActive(value, eleId) {
      clearTimeout(this.timer);
      this.timer = null;
      this.flag = false;
      this.active = value;
      const eleTop = document.getElementById(eleId).offsetTop;
      const navHeight = document.getElementById('goods-info__nav').offsetHeight;
      document.documentElement.scrollTop = document.body.scrollTop =
        eleTop - navHeight;
      this.timer = setTimeout(() => {
        this.flag = true;
      }, 500);
    },
    handleScroll() {
      const scrollTop =
        document.documentElement.scrollTop || document.body.scrollTop;
      if (scrollTop > 600 && !this.backToTopShow) this.backToTopShow = true;
      if (scrollTop < 600 && this.backToTopShow) this.backToTopShow = false;
      if (!this.flag) return;
      clearTimeout(this.timer);
      this.timer = null;
      this.timer = setTimeout(() => {
        this.calcScrollTop(scrollTop);
      }, 200);
    },
    calcScrollTop(value) {
      const nav = document.getElementById('goods-info__nav');
      if (!nav) return;
      const navHeight = nav.offsetHeight;
      const eleArr = document.querySelectorAll('.js-scroll-top');
      for (let i = eleArr.length - 1; i >= 0; i--) {
        if (value >= eleArr[i].offsetTop - navHeight) {
          if (this.active != i) this.active = i;
          return;
        } else {
          this.active = 0;
        }
      }
    },
    updateFavorite(value) {
      this.goods.isFavorite = value;
    },
    async init() {
      const page = ++this.pageGeneration;
      this.goods = {};
      this.currentSku = {};
      this.base = { status: 'pending' };
      this.componentsState = { status: 'pending' };
      this.coverReady = false;
      this.active = 0;
      this.backToTopShow = false;
      this.flag = true;
      clearTimeout(this.timer);
      this.planCourse = null;
      this._componentsRead = null;
      this._shared = false;
      if (this._readingGoodsId !== this.$route.params.id) {
        document.documentElement.scrollTop = document.body.scrollTop = 0;
        this._readingGoodsId = this.$route.params.id;
      }
      const { targetId, type, hasCertificate } = this.$route.query;
      if (type === 'course_list' || type === 'classroom_list') {
        const course = type === 'course_list';
        try {
          const member = await Api[course ? 'meCourseMember' : 'meClassroomMember']({ query: { id: targetId } });
          if (page !== this.pageGeneration) return;
          if (member.id) {
            this.pageGeneration++;
            this.$router.replace({ path: `/${course ? 'course' : 'classroom'}/${targetId}`, query: { hasCertificate } });
            return;
          }
        } catch (error) {
          if (page !== this.pageGeneration) return;
          // Expired credentials are handled by the existing login interceptor.
          if (redirectsToLogin(error)) {
            this.base = readFailure(error);
            return;
          }
          // Non-member responses retain the original preview fallback.
        }
      }
      await this.getGoodsCourse(page);
    },
    async getBindItemBank(page, plan) {
      if (!this.currentSku.targetId) {
        this.itemBank = { status: 'empty' };
        this.bindItemBankList = [];
        return;
      }
      if (this._bankRequestedFor === plan && this.itemBank.status !== 'error') return;
      this._bankRequestedFor = plan;
      this.itemBank = { status: 'pending' };
      try {
        const result = await Api.getBindItemBank({
          params: { bindType: this.goods.product.targetType, bindId: this.currentSku.targetId },
        });
        if (page !== this.pageGeneration || plan !== this.planGeneration) return;
        this.itemBank = { status: result.length ? 'ready' : 'empty' };
        this.bindItemBankList = result;
      } catch (error) {
        if (page === this.pageGeneration && plan === this.planGeneration) this.itemBank = readFailure(error);
      }
    },
  },
  created() {
    this.init();
  },
  watch: {
    $route(to) {
      if (to.name !== 'goods_show') {
        this.pageGeneration++;
        return;
      }
      this.bindItemBankList = [];
      this.componentsInfo = {};
      return this.init();
    },
  },
  beforeDestroy() {
    this.pageGeneration++;
    clearTimeout(this.timer);
  },
  mounted() {
    window.addEventListener('scroll', this.handleScroll);
  },
  destroyed() {
    window.removeEventListener('scroll', this.handleScroll);
  },
};
</script>

<style scoped>
.goods-cover-placeholder {
  background: var(--loading-state-surface, #ebedf0);
}
.goods-action-placeholder {
  justify-content: flex-end;
}
.goods-action-placeholder .e-loading-state {
  width: 85.0667%;
  --loading-state-action-height: 12.8vw;
}
</style>

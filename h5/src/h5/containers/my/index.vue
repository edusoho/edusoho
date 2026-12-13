<template>
  <div class="fixed top-0 bottom-0 left-0 right-0 bg-no-repeat bg-contain"
    style="background-color: #F2F5F7;background-image: url('static/images/home-bg.png');">
    <e-loading v-if="isLoading" />

    <user />

    <div class="px-16 py-24 mx-16 bg-fill-1" style="border-radius: 6px;">
      <a v-if="lmsIntegrationEnabled" class="flex items-center justify-between block mb-24" href="/app/?authSource=token">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.aiLearningIcon" :srcset="icon.aiLearningIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ lmsLearningEntryName || $t('learning.aiLearning') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </a>

      <div class="flex items-center justify-between mb-24" @click="$router.push({ name: 'myOrder' })">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.orderIcon" :srcset="icon.orderIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('title.myOrder') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>

      <div class="flex items-center justify-between mb-24" @click="$router.push({ name: 'myActivity' })">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.activityIcon" :srcset="icon.activityIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('title.myActivity') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>

      <div class="flex items-center justify-between mb-24" @click="$router.push({ name: 'couponCovert' })">
        <!-- <div v-if="hasBusinessDrainage"> -->
        <div class="flex items-center">
          <img class="mr-12" :src="icon.couponIcon" :srcset="icon.couponIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('enter.coupon') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>

      <a class="flex items-center justify-between block mb-24" href="#" :aria-busy="isEnteringDistributor" @click.prevent="enterDistributor">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.activityIcon" :srcset="icon.activityIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('enter.distribution') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </a>

      <div class="flex items-center justify-between mb-24" @click="$router.push({ name: 'my_certificate' })">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.certificateIcon" :srcset="icon.certificateIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('enter.myCertificate') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>

      <div class="flex items-center justify-between mb-24" @click="$router.push({ name: 'myContract' })">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.contractIcon" :srcset="icon.contractIcon" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('title.myContract') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>

      <div class="flex items-center justify-between" @click="$router.push({ name: 'myWrongQuestionBook' })">
        <div class="flex items-center">
          <img class="mr-12" :src="icon.mistakesCollectionIcon" :srcset="icon.mistakesCollectionIcon2" style="height: 22px;" />
          <div class="text-text-5 text-14" style="line-height: 22px;">{{ $t('enter.mistakesCollection') }}</div>
        </div>
        <i class="van-icon van-icon-arrow" />
      </div>
    </div>

    <!-- <van-tabs v-model="activeIndex" class="after-tabs e-learn">
      <van-tab v-for="(item, index) in tabs" :title="$t(item)" :key="index" />
    </van-tabs>
    <orders v-show="activeIndex === 0" />
    <activity v-show="activeIndex === 1" /> -->
  </div>
</template>
<script>
// import Orders from '../order/orders.vue';
// import activity from './activity';
import User from './user.vue';
import { mapState } from 'vuex';
import preloginMixin from '@/mixins/preLogin';
import Api from '@/api';
import { Toast } from 'vant';
import icon from './icon'

const entryData = [
  {
    name: 'enter.mistakesCollection',
    link: 'myWrongQuestionBook',
  },
];

export default {
  components: {
    // Orders,
    // activity,
    User,
  },
  mixins: [preloginMixin],
  data() {
    return {
      activeIndex: 0,
      tabs: ['enter.myOrder', 'enter.activities'],
      hasBusinessDrainage: false,
      isShowDistributorEntrance: false, // 是否展示分销中心入口
      drpSetting: {},
      isEnteringDistributor: false,
      entryData,
      icon,
    };
  },
  computed: {
    ...mapState(['DrpSwitch']),
    ...mapState({
      isLoading: state => state.isLoading,
    }),
    lmsLearningEntryName() {
      const settings = this.$store.state.settings;
      const key = this.$i18n.locale.indexOf('en') === 0 ? 'lmsLearningEntryNameEn' : 'lmsLearningEntryName';
      return settings && typeof settings[key] === 'string' ? settings[key] : '';
    },
    lmsIntegrationEnabled() {
      return !!(this.$store.state.settings && this.$store.state.settings.lmsIntegrationEnabled === true);
    },
  },
  created() {
    setTimeout(() => {
      window.scrollTo(0, 0);
    }, 100);
    Api.hasPluginInstalled().then(res => {
      this.hasBusinessDrainage = res.BusinessDrainage;
    });
    this.showDistributorEntrance();
  },
  methods: {
    async enterDistributor() {
      if (this.isEnteringDistributor) {
        return;
      }
      this.isEnteringDistributor = true;
      try {
        const { url } = await Api.createDrpLoginTicket();
        const target = new URL(url, window.location.origin);
        if (!url || target.origin !== window.location.origin || target.pathname !== '/drp/login/bridge' || !target.searchParams.get('ticket')) {
          throw new Error(this.$t('toast.distributorLoginFailed'));
        }
        window.location.assign(target.href);
      } catch (error) {
        Toast.fail(this.$t('toast.distributorLoginFailed'));
      } finally {
        this.isEnteringDistributor = false;
      }
    },
    showDistributorEntrance() {
      if (!this.DrpSwitch) {
        this.isShowDistributorEntrance = false;
        return;
      }
      this.getDrpSetting();
      this.getAgencyBindRelation();
    },
    getAgencyBindRelation() {
      Api.getAgencyBindRelation().then(data => {
        if (!data.agencyId) {
          this.isShowDistributorEntrance = false;
          return;
        }
        this.isShowDistributorEntrance = true;
      });
    },
    getDrpSetting() {
      Api.getDrpSetting().then(data => {
        this.drpSetting = data;
      });
    },
  },
};
</script>

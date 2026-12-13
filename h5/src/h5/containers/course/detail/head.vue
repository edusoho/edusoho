<template>
  <div id="course-detail__head" class="course-detail__head pos-rl">

    <video-report-mask
      :type="outFocusMaskType"
      :isShow="isShowOutFocusMask"
      :reportType="reportType"
      @outFocusMask="outFocusMask"
    ></video-report-mask>
    <div
      v-if="textContent"
      v-show="
        ['audio'].includes(sourceType) && !isEncryptionPlus && !isCoverOpen
      "
      class="course-detail__nav--btn"
      @click="viewAudioDoc"
    >
      {{ $t('courseLearning.manuscripts') }}
    </div>
    <div
      v-if="textContent"
      v-show="['audio'].includes(sourceType) && !isEncryptionPlus"
      :class="{ opened: isCoverOpen }"
      class="course-detail__nav--cover web-view"
    >
      <div class="media-text" v-html="textContent"/>
      <div
        v-show="isCoverOpen"
        class="course-detail__nav--cover-control"
        @click="handlePlayer"
      >
        <i
          :class="!isPlaying ? 'icon-bofang' : 'icon-zanting'"
          class="iconfont"
        />
      </div>
      <div class="course-detail__nav--cover-close-btn" @click="hideAudioDoc">
        <i class="van-icon van-icon-arrow van-nav-bar__arrow"/>
      </div>
    </div>
    <div
      v-show="sourceType === 'img' || finishDialog || isShowVedioIframe"
      id="course-detail__head--img"
      class="course-detail__head--img"
    >

      <img v-if="courseSet.cover" :class="{ 'continue-learning-img': nextStudy.nextTask }" :src="courseSet.cover.large"
           alt/>
      <div class="continue-learning" v-if="nextStudy.nextTask">
        <h3 class="continue-learning__title">{{ nextStudy.nextTask.title }}</h3>
        <div class="continue-learning__btn" @click="handleClickContinueLearning">{{ continueLearningText }}</div>
      </div>
      <countDown
        v-if="
          seckillActivities &&
            seckillActivities.status === 'ongoing' &&
            counting &&
            !isEmpty
        "
        :activity="seckillActivities"
        @timesUp="expire"
        @sellOut="sellOut"
      />
      <div class="wechat-subscribe-box">
        <wechat-subscribe/>
      </div>
    </div>
    <!-- 由于在安卓端弹出层会被视频遮挡，因此在弹出层显示时，隐藏视频，显示课程封面图，判断字段 finishDialog-->
    <div v-show="!isShowOutFocusMask">
      <div
        v-show="
          ['video', 'audio', 'ppt'].includes(sourceType) &&
          !isShowVedioIframe &&
          !finishDialog
        "
        id="course-detail__head--video"
        ref="video"
      />
    </div>
    <!-- 学习上报按钮 -->
    <template v-if="showLearnBtn">
      <div
        v-if="isFinish"
        class="course-detail__head--btn course-detail__head--activebtn"
      >
        <i class="iconfont icon-markdone"></i>
        {{ $t('courseLearning.learned') }}
      </div>

      <div v-if="!isFinish">
        <div
          class="course-detail__head--btn"
          v-if="enableFinish"
          @click="toLearned"
        >
          {{ $t('courseLearning.learned') }}
        </div>
        <div
          class="course-detail__head--btn"
          v-if="!enableFinish"
          @click="toToast"
        >
          {{ $t('courseLearning.completionConditions') }}
        </div>
      </div>
    </template>
    <!-- 学习上报按钮 -->

    <tagLink :tag-data="tagData"/>
    <finishDialog
      v-if="finishDialog"
      :finishResult="finishResult"
      :courseId="selectedPlanId"
      @closeFinishDialog="closeFinishDialog"
    ></finishDialog>

    <open-app-dialog v-if="appShow"
                     :openAppUrl="openAppUrl" :courseId="course.details.id"
                     :goodsId="course.details.goodsId" @cancel="cancel()"></open-app-dialog>
  </div>
</template>
<script>
import loadScript from 'load-script';
import {mapState, mapActions, mapMutations} from 'vuex';
import Api from '@/api';
import {Toast, Dialog} from 'vant';
import countDown from '&/components/e-marketing/e-count-down/index';
import tagLink from '&/components/e-tag-link/e-tag-link';
import finishDialog from '../components/finish-dialog';
import qs from 'qs';
import report from '@/mixins/course/report';
import VideoReportMask from '@/components/video-report-mask';
import WechatSubscribe from '../components/wechat-subscribe';
import * as types from '@/store/mutation-types.js';
import copyUrl from '@/mixins/copyUrl';
import {getLanguage} from '@/lang/index.js'
import {closedToast} from '@/utils/on-status.js';
import {getTaskWatermark} from '@/utils/watermark';
import openAppDialog from '../components/openAppDialog.vue'
import { getSourceGoodsQuery } from '@/utils/source-goods-course';
import {
  bindPlayerPlaybackRateChange,
  guardPlayerSelectModalOwner,
  normalizePlayerTextTrackIndex,
} from '@/utils/utils';

export default {
  components: {
    countDown,
    tagLink,
    finishDialog,
    VideoReportMask,
    WechatSubscribe,
    openAppDialog
  },
  mixins: [report, copyUrl],
  props: {
    courseSet: {
      type: Object,
      default: () => {
        return {};
      },
    },
    seckillActivities: {
      type: Object,
      default: null,
    },
  },
  data() {
    return {
      media: {},
      isShowVedioIframe: false,
      finishCondition: undefined,
      learnMode: false,
      enableFinish: false,
      isEncryptionPlus: false,
      isCoverOpen: false,
      isPlaying: false,
      player: null,
      counting: true,
      isEmpty: false,
      textContent: null,
      tagData: {
        // 分销标签信息
        earnings: 0,
        isShow: false,
        link: '',
        className: 'course-tag',
        minDirectRewardRatio: 0,
      },
      timeChangingList: [],
      bindAgencyRelation: {}, // 分销代理商绑定信息
      finishResult: null,
      finishDialog: false, // 下一课时弹出模态框
      lastWatchTime: 0, // 上一次暂停上报的视频时间
      nowWatchTime: 0, // 当前刚看时间计时
      activity: {},
      openAppUrl: '',
      appShow: false,
      watermark: {},
      lastLearnTime: 0,
      jsPlayer: '',
      playKey: '',
      taskResult: null,
      unbindPlaybackRateChange: null,
    };
  },
  inject: ['getDetailsContent'],
  computed: {
    ...mapState(['DrpSwitch', 'cloudSdkCdn', 'cloudPlayServer', 'courseSettings', 'course', 'storageSetting']),
    ...mapState('course', {
      course: state => state,
      sourceType: state => state.sourceType,
      selectedPlanId: state => state.selectedPlanId,
      taskId: state => state.taskId,
      details: state => state.details,
      joinStatus: state => state.joinStatus,
      user: state => state.joinStatus?.user || {},
      allTask: state => state.allTask,
      nextStudy: state => state.nextStudy,
    }),
    canReportLearning() {
      return !!this.joinStatus && this.$route.name !== 'course_try';
    },

    isPlaybackRatesEnabled() {
      return Number(this.storageSetting?.enablePlaybackRates) === 1;
    },

    shouldDisableProgressControl() {
      return (
        this.canReportLearning &&
        this.activity?.finishType === 'end' &&
        String(this.activity?.finishData) === '1' &&
        this.taskResult?.status !== 'finish'
      );
    },

    showLearnBtn() {
      return this.canReportLearning && ['video', 'audio', 'ppt'].includes(this.sourceType);
    },

    continueLearningText() {
      const {nextTask, progress} = this.nextStudy;
      return nextTask && progress == 0 ? this.$t('courseLearning.startLearning') : this.$t('courseLearning.continueLearning');
    },

    isAppleDevice() {
      const ua = navigator.userAgent.toLowerCase();
      return /iphone|ipad/i.test(ua);
    }
  },
  watch: {
    taskId(value, oldValue) {
      // 未登录情况下，详情页面不需要初始化播放器
      if (this.$route.name === 'course' && !this.joinStatus) return;
      if (value > 0) {
        this.initHead();
      }
    },
    selectedPlanId(value) {
      // 未登录情况下，详情页面不需要初始化播放器
      if (this.$route.name === 'course' && !this.joinStatus) return;
      if (value > 0) {
        this.initHead();
      }
    },
  },
  created() {
    this.initHead();
    this.showTagLink();
  },
  beforeDestroy() {
    if (this.sign.length > 0) {
      localStorage.setItem('flowSign', this.sign);
    }
    // 销毁播放器
    if (this.player && this.player.destory) {
      this.player.destory();
    }
    this.clearPlaybackRateChange();
    // 清除计时器
    this.clearComputeWatchTime();
  },
  methods: {
    sourceGoodsQuery() {
      return getSourceGoodsQuery(this.$route);
    },
    ...mapActions(['setCloudAddress']),
    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE,
    }),

    ...mapMutations('course', {
      setSourceType: types.SET_SOURCETYPE
    }),

    toToast() {
      const condition = this.finishCondition;
      if (!condition) return;
      let message = '';
      if (['time', 'watchTime'].includes(condition.type)) {
        const minute = Math.ceil((condition.data * 60 - this.learnedTime) / 60);
        message =
          minute > 0 ? `\n剩余 ${minute} 分完成` : '\n恭喜！你已完成该任务';
      }
      this.$toast({
        message: `完成条件：${condition.text}${message}`,
        position: 'bottom',
      });
    },
    initHead() {
      if (['video', 'audio', 'ppt'].includes(this.sourceType)) {
        window.scrollTo(0, 0);
        if (this.canReportLearning) {
          this.initReport();
          this.clearComputeWatchTime();
          this.lastWatchTime = 0;
          this.nowWatchTime = 0;
        }
        this.initData();
      }
    },
    initReport() {
      this.finishDialog = false;
      this.getFinishCondition();
    },
    getFinishCondition() {
      this.getCourseData(this.selectedPlanId, this.taskId).then(res => {
        this.activity = res.activity;
        this.finishCondition = res.activity && res.activity.finishCondition;
        this.taskResult = res.result;
      });
    },
    // 直播视频回放刚进入课程就算学习完成
    IsLivePlayback() {
      if (!this.canReportLearning) return;
      if (this.allTask[this.taskId].type === 'live' && this.finishCondition.type === 'join') {
        this.reprtData({eventName: 'finish'});
      }
    },
    viewAudioDoc() {
      this.isCoverOpen = true;
    },
    hideAudioDoc() {
      this.isCoverOpen = false;
    },
    handlePlayer() {
      if (this.isPlaying) {
        return this.player && this.player.pause();
      }
      return this.player && this.player.play();
    },
    getParams() {
      const canTryLookable = !this.joinStatus;
      return canTryLookable
        ? {
          query: {
            courseId: this.selectedPlanId,
            taskId: this.taskId,
          },
          params: {
            preview: 1,
            version: 'escloud',
          },
        }
        : {
          query: {
            courseId: this.selectedPlanId,
            taskId: this.taskId,
          },
          params: {
            version: 'escloud',
          },
        };
    },
    initData() {
      this.isShowOutFocusMask = false;
      if (this.sign.length > 0) {
        localStorage.setItem('flowSign', this.sign);
        this.sign = '';
      }
      this.$refs.video && (this.$refs.video.innerHTML = '');
      // 是否为无限制任务
      this.enableFinish = !!parseInt(this.details.enableFinish);
      // 销毁播放器
      if (this.player && this.player.destory) {
        this.player.destory();
      }
      this.clearPlaybackRateChange();
      this.getData();
    },
    async getData() {
      this.watermark = await getTaskWatermark();
      Api.getMedia(this.getParams())
        .then(async res => {
          const {
            media: {resNo},
            mediaType,
          } = res;

          this.media = res.media
          if (res.activity) {
            this.activity = Object.assign({}, res.activity, this.activity || {});
          }
          if (!this.taskResult && res.taskResult) {
            this.taskResult = res.taskResult;
          }
          this.lastLearnTime = res.lastLearnTime
          // 游客时 user 为 {},使用 'guest' 占位避免拼出 undefined
          const userKey = this.user && this.user.id ? this.user.id : 'guest';
          this.playKey = `playback_${userKey}_${res.media.resNo}`;
          localStorage.setItem(this.playKey, this.lastLearnTime);
          this.jsPlayer = res.media.jsPlayer
          if (resNo === '0') {
            const media = await Api.getLocalMediaLive({
              query: {
                taskId: this.taskId,
              },
              params: {
                hls_encryption: 1,
              },
            });
            delete res.media.resNo;
            res.media.url = media.mediaUri;
          }
          if (mediaType === 'audio') {
            this.formateAudioData(res);
            return;
          }
          if (mediaType === 'video' || mediaType === 'live') {
            this.formateVedioData(res);
            return;
          }
          if (mediaType === 'ppt') {
            this.formatePptData(res);
          }
        })
        .catch(err => {
          const courseId = Number(this.details.id);
          // 后台课程设置里设置了不允许未登录用户观看免费试看的视频
          if (err.code == 4040101) {
            this.$router.push({
              name: 'login',
              query: {
                redirect: this.$route.fullPath || `/course/${courseId}`,
              },
            });
            return;
          }
          Toast.fail(err.message);
        });
    },
    formateAudioData(player) {
      const media = player.media;

      if (!media.isFinishConvert) {
        Toast('课程内容准备中，请稍候查看');
        return;
      }

      if (this.handleOnlyLearnOnApp()) {
        return;
      }

      // 不支持浏览器判断
      this.isEncryptionPlus = media.isEncryptionPlus;
      if (media.isEncryptionPlus) {
        Toast('该浏览器不支持云视频播放，请下载App');
        return;
      }
      // 音频文稿
      this.textContent = media.text;
      const options = {
        id: 'course-detail__head--video',
        user: this.user,
        resNo: media.resNo,
        token: media.token,
        autoplay: true,
        disableDataUpload: true,
        watermark: {
          pos: 'top.right',
          width: 30,
          height: 30,
        },
        rememberLastPos: true,
        playlist: media.url,
        disableFullscreen: true,
      };
      this.$store.commit('UPDATE_LOADING_STATUS', true);
      this.initPlayer(options);
    },

    isAndroid() {
      const u = navigator.userAgent;
      const android = u.indexOf('Android') > -1 || u.indexOf('Adr') > -1;
      return android;
    },

    cancel() {
      this.setSourceType({
        sourceType: '',
        taskId: ''
      })
      this.appShow = false;
    },

    handleOnlyLearnOnApp() {
      if (this.courseSettings.only_learning_on_APP == 0) return false

      const {goodsId, id} = this.course.details;
      const {host, protocol} = window.location;

      if (!!navigator.userAgent.match(/\(i[^;]+;( U;)? CPU.+Mac OS X/)) {
        this.openAppUrl = `kuozhi://${host}?courseId=${id}&goodsId=${goodsId}`;
      } else {
        this.openAppUrl = `kuozhi://${host}?protocol=${protocol.replace(":", "")}&courseId=${id}&goodsId=${goodsId}`;
      }

      this.appShow = true;

      return true;
    },

    formateVedioData(player) {
      const media = player.media;
      const timelimit = media.timeLimit;
      const securityVideoPlayer = media.securityVideoPlayer;
      // 视频试看判断
      const canTryLookable =
        !this.joinStatus && Number(this.details.tryLookable);
      // 不支持浏览器判断
      if (!media.isFinishConvert) {
        Toast('课程内容准备中，请稍候查看');
        return;
      }

      if (this.handleOnlyLearnOnApp()) {
        return;
      }

      if (media.isCloudVideoBrowserBlacklisted) {
        Toast('当前浏览器不支持云视频播放');
        this.isShowVedioIframe = true;
        return;
      }

      this.isEncryptionPlus = media.isEncryptionPlus;

      if (media.isEncryptionPlus && securityVideoPlayer) {
        Toast('请在APP学习');
        this.isShowVedioIframe = true
        return;
      }

      if (media.isEncryptionPlus && !securityVideoPlayer && !this.detectBrowserInfo()) {
        Toast('请在APP学习或使用钉钉/飞书/微信/企业微信内置浏览器打开');
        this.isShowVedioIframe = true
        return;
      }

      const options = {
        id: 'course-detail__head--video',
        user: this.user,
        initPos: this.lastLearnTime,
        jsPlayer: this.jsPlayer,
        autoplay: true,
        disableFullscreen: this.isAppleDevice,
        strictMode: !media.supportMobile, // 视频是否加密 1表示普通  0表示加密
        pluck: {
          timelimit: timelimit,
        },
        fingerprint: {
          html: player.fingerPrintSetting?.video_fingerprint,
          duration: player.fingerPrintSetting?.video_fingerprint_time * 100
        },
        resNo: media.resNo,
        disableDataUpload: true,
        watermark: {
          pos: 'top.right',
          width: 30,
          height: 30,
          file: player.watermarkSetting?.video_watermark_image
        },
        language: getLanguage(),
        token: media.token,
        rememberLastPos: true,
        playlist: media.url,
      };

      if (media.isEncryptionPlus && this.isWechat && securityVideoPlayer) {
        options.playerType = 'wasm';
      }

      if (!canTryLookable) {
        delete options.pluck;
      }

      if (this.shouldDisableProgressControl) {
        options.disableProgressBar = true;
        options.disableSeek = 'forward';
      }

      if (this.isPlaybackRatesEnabled && !this.shouldDisableProgressControl) {
        options.playbackRates = [0.75, 1, 1.25, 1.5, 2, 3];
      }

      this.$store.commit('UPDATE_LOADING_STATUS', true);
      this.initPlayer(options);
    },

    async formatePptData(playerParams) {
      const media = playerParams.media;

      this.isEncryptionPlus = media.isEncryptionPlus;

      if (!this.cloudSdkCdn) {
        await this.setCloudAddress();
      }

      const playerSDKUri = `//${this.cloudSdkCdn}/js-sdk-v2/sdk-v1.js?` + ~~(Date.now() / 1000 / 60);

      loadScript(playerSDKUri, err => {
        if (err) throw err;

        const options = {
          id: 'course-detail__head--video',
          resNo: media.resNo,
          token: media.token,
          playServer: this.cloudPlayServer,
          source: {
            type: playerParams.mediaType,
            args: media,
          },
        };
        if (this.watermark.text) {
          options.fingerprint = {
            html: this.watermark.text,
            color: this.watermark.color,
            alpha: this.watermark.alpha,
          };
        }
        guardPlayerSelectModalOwner(window.QiQiuYun.Player);
        const player = new window.QiQiuYun.Player(options);
        this.player = player;
        player.on('ready', () => {
          if (this.canReportLearning) {
            this.initReportData(
              this.selectedPlanId,
              this.taskId,
              this.sourceType,
              this.playKey,
            );
          }
        });
        player.on('pagechanged', e => {
          if (this.canReportLearning && e.page === e.total) {
            if (this.finishCondition && this.finishCondition.type === 'end') {
              this.reprtData({eventName: 'finish'});
            }
          }
        });
      });
    },

    async initPlayer(options) {
      if (!this.cloudSdkCdn) {
        await this.setCloudAddress();
      }
      options.playServer = this.cloudPlayServer;
      const playerSDKUri =
        `//${this.cloudSdkCdn}/js-sdk-v2/sdk-v1.js?` +
        ~~(Date.now() / 1000 / 60);
      loadScript(playerSDKUri, err => {
        this.$store.commit('UPDATE_LOADING_STATUS', false);
        if (err) throw err;
        if (options.language === 'zh-cn' || !options.language) {
          options.language = 'zh-CN'
        }
        if (this.watermark.text) {
          options.fingerprint = {
            isFull: true,
            html: this.watermark.text,
            color: this.watermark.color,
            alpha: this.watermark.alpha,
          };
        }

        guardPlayerSelectModalOwner(window.QiQiuYun.Player);
        const player = new window.QiQiuYun.Player(options);
        this.player = player;
        this.clearPlaybackRateChange();
        this.unbindPlaybackRateChange = bindPlayerPlaybackRateChange(player);
        player.on('unablePlay', () => {
          // 加密模式下在不支持的浏览器下提示
          this.$refs.video.innerHTML = '';
          Dialog.alert({
            message:
              '当前内容不支持该手机浏览器观看，建议您使用Chrome、Safari浏览器观看。',
          }).then(() => {
          });
        });
        player.on('ready', () => {
          normalizePlayerTextTrackIndex(player);
          if (this.canReportLearning) {
            this.initReportData(
              this.selectedPlanId,
              this.taskId,
              this.sourceType,
              this.playKey,
            );
            this.IsLivePlayback();
          }
        });
        player.on('playing', () => {
          this.isPlaying = true;
          if (this.canReportLearning) {
            this.clearComputeWatchTime();
            this.computeWatchTime();
          }
        });
        player.on('timeupdate', (data) => {
          const { currentTime, duration } = data;
          const isCloudPlayer = this.isCloudVideoPalyer() || this.isCloudAudioPlayer();
          // 如果不是云播放器，且当前时间不等于总时长，才保存；否则云播放器直接保存
          if (isCloudPlayer || parseInt(currentTime) !== parseInt(duration)) {
            localStorage.setItem(this.playKey, currentTime);
          }
        });
        player.on('paused', e => {
          this.isPlaying = false;
          this.clearComputeWatchTime();
          if (this.canReportLearning) {
            this.reprtData({
              eventName: 'doing',
              ContinuousReport: true,
            });
          }
        });
        player.on('ended', () => {
          this.clearComputeWatchTime();
          if (
            this.canReportLearning &&
            this.finishCondition &&
            this.finishCondition.type === 'end'
          ) {
            this.reprtData({eventName: 'finish'});
          }
        });

        if (this.isAppleDevice) {
          player.on('requestFullscreen', data => {
            if (data.metas?.type === 'video') {
              if (data.isFullscreen) {
                player.iframe.classList.add('fullscreen');
              } else {
                player.iframe.classList.remove('fullscreen');
              }
            }
          });
        }

      });
    },

    isCloudVideoPalyer() {
      return 'balloon-cloud-video-player' === this.jsPlayer;
    },
    clearPlaybackRateChange() {
      if (this.unbindPlaybackRateChange) {
        this.unbindPlaybackRateChange();
        this.unbindPlaybackRateChange = null;
      }
    },
    isCloudAudioPlayer() {
      return 'audio-player' === this.jsPlayer;
    },
    isWechat() {
      const ua = navigator.userAgent.toLowerCase();
      if (ua.match(/MicroMessenger/i) == 'micromessenger') {
        return true;
      } else {
        return false;
      }
    },
    detectBrowserInfo() {
      const userAgent = navigator.userAgent.toLowerCase();

      // 判断是否为微信浏览器
      const isWechat = /micromessenger/i.test(userAgent);
      // 判断是否为企业微信（即微信工作版）
      const isWechatWork = /wxwork/i.test(userAgent);

      // 判断是否为钉钉内置浏览器
      const isDingTalk = /dingtalk/i.test(userAgent);

      // 飞书内置浏览器可能包含 "lark" 关键字，但请核实最新版本 UA 以确保准确性
      const isFeishu = /lark/i.test(userAgent);

      if (isWechat || isWechatWork || isDingTalk || isFeishu) {
        return true;
      }

      return false;
    },
    expire() {
      this.counting = false;
    },
    sellOut() {
      this.isEmpty = true;
      this.$emit('goodsEmpty');
    },
    showTagLink() {
      if (!this.DrpSwitch) {
        this.tagData.isShow = false;
        return;
      }
      this.initTagData();
      this.getAgencyBindRelation();
    },
    getAgencyBindRelation() {
      Api.getAgencyBindRelation().then(data => {
        if (!data.agencyId) {
          this.tagData.isShow = false;
          return;
        }
        this.bindAgencyRelation = data;
        this.tagData.isShow = true;
      });
    },
    initTagData() {
      Api.getDrpSetting().then(data => {
        this.drpSetting = data;
        this.tagData.minDirectRewardRatio = data.minDirectRewardRatio;

        const params = {
          type: 'course',
          id: this.details.id,
          merchant_id: this.drpSetting.merchantId,
        };

        this.tagData.link =
          this.drpSetting.distributor_template_url + '?' + qs.stringify(params);
        const earnings =
          (this.drpSetting.minDirectRewardRatio / 100) * this.details.price;
        this.tagData.earnings = (Math.floor(earnings * 100) / 100).toFixed(2);
      });
    },
    toLearned() {
      if (!this.canReportLearning) return;
      this.reprtData({eventName: 'finish'}).then(res => {
        this.finishResult = res;
        this.finishDialog = true;
      });
    },
    // 计算观看时长计时器，一直累加 nowWatchTime
    computeWatchTime() {
      this.intervalWatchTime = setInterval(() => {
        this.nowWatchTime++;
      }, 1000);
    },
    // 清除计时器
    clearComputeWatchTime() {
      clearInterval(this.intervalWatchTime);
      this.intervalWatchTime = null;
    },
    closeFinishDialog() {
      this.finishDialog = false;
    },

    async handleClickContinueLearning() {
      await this.getDetailsContent()

      if (this.courseSet?.status == 'closed') {
        return closedToast('course');
      }

      if (this.course?.details?.learningExpiryDate?.expired) {
        return Toast(this.$t('learning.expired'));
      }

      const {id} = this.nextStudy.nextTask;

      const params = {
        courseId: this.selectedPlanId,
        taskId: id
      };

      try {
        Api.getCourseData({query: params}).then(res => {
          this.toLearnTask(res);
        });
      } catch (err) {
        console.log(err);
      }
    },

    // 跳转到task
    toLearnTask(task) {
      // 课程再创建阶段或者和未发布状态
      if (task.status === 'create') {
        Toast('课时创建中，敬请期待');
        return;
      }
      // 更改store中的当前学习
      this.$store.commit(`course/${types.GET_NEXT_STUDY}`, {nextTask: task});
      this.showTypeDetail(task);
    },

    showTypeDetail(task) {
      if (task.status !== 'published') {
        Toast('敬请期待');
        return;
      }
      switch (task.type) {
        case 'video':
          this.playVedio(task);
          break;
        case 'audio':
          this.playAudio(task);
          break;
        case 'ppt':
          this.setSourceType({
            sourceType: 'ppt',
            taskId: task.id,
          });
          break;
        case 'text':
        case 'doc':
          this.$router.push({
            name: 'course_web',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              type: task.type,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'live':
          const nowDate = new Date();
          const endDate = new Date(task.endTime * 1000);
          let replay = false;
          if (nowDate > endDate) {
            if (
              task.activity &&
              task.activity.replayStatus === 'videoGenerated'
            ) {
              // 本站文件
              if (task.mediaSource === 'self') {
                this.setSourceType({
                  sourceType: 'video',
                  taskId: task.id,
                });
              } else {
                this.copyPcUrl(task.courseUrl);
              }
              return;
            } else if (
              task.activity &&
              task.activity.replayStatus === 'ungenerated'
            ) {
              Toast('暂无回放');
              return;
            } else {
              replay = true;
            }
          }

          this.$router.push({
            name: 'live',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              type: task.type,
              title: task.title,
              replay,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'testpaper':
          const testId = task.activity.testpaperInfo.testpaperId;
          this.$router.push({
            name: 'testpaperIntro',
            query: {
              testId: testId,
              targetId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'homework':
          this.$router.push({
            name: 'homeworkIntro',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        case 'exercise':
          this.$router.push({
            name: 'exerciseIntro',
            query: {
              courseId: this.selectedPlanId,
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
          break;
        default:
          this.copyPcUrl(task.courseUrl);
      }
    },

    playVedio(task) {
      if (task.mediaSource === 'self') {
        const path = `/course/${this.selectedPlanId}`;
        if (this.$route.path === path) {
          this.setSourceType({
            sourceType: 'video',
            taskId: task.id,
          });
        } else {
          this.$router.push({
            path: path,
            query: {
              sourceType: 'video',
              taskId: task.id,
              ...this.sourceGoodsQuery(),
            },
          });
        }
      } else {
        this.copyPcUrl(task.courseUrl);
      }
    },

    playAudio(task) {
      const path = `/course/${this.selectedPlanId}`;
      if (this.$route.path === path) {
        this.setSourceType({
          sourceType: 'audio',
          taskId: task.id,
        });
      } else {
        this.$router.push({
          path: path,
          query: {
            sourceType: 'audio',
            taskId: task.id,
            ...this.sourceGoodsQuery(),
          },
        });
      }
    }
  }
};
</script>

<style>
.fullscreen {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 9999;
}
</style>

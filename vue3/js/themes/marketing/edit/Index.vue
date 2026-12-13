<script setup>
import {
  LeftOutlined,
  ExclamationCircleOutlined,
} from '@ant-design/icons-vue';
import {goto} from '../../../common';
import {ref, h, onMounted} from 'vue';
import { Modal } from 'ant-design-vue';
import Api from '../../../../api';
import { v4 as uuidv4 } from 'uuid';
import ThemeSetting from './part/ThemeSetting.vue';
import ComponentSetting from './part/ComponentSetting.vue';
import Preview from './part/Preview.vue';
import HeaderConfig from './part/HeaderConfig.vue';
import NavConfig from './part/NavConfig.vue';
import GoodsConfig from './part/GoodsConfig.vue';
import BannerConfig from './part/BannerConfig.vue';
import VipConfig from './part/VipConfig.vue';
import ArticleConfig from './part/ArticleConfig.vue';
import TeacherConfig from './part/TeacherConfig.vue';
import FooterConfig from './part/FooterConfig.vue';
import AntConfigProvider from '../../../components/AntConfigProvider.vue';

const activeKey = ref('component-setting');
const showPlaceholder = ref(false);
const selectedIndex  = ref(0);
const mode = ref('edit');
const clientSide = ref('web')
const saveBtnLoading = ref(false);
const previewBtnLoading = ref(false);

const showReturnConfirm = () => {
  Modal.confirm({
    title: '内容未保存，确认退出？',
    icon: h(ExclamationCircleOutlined),
    centered: true,
    okText: '退出',
    cancelText: '取消',
    onOk() {
      goto('/admin/v2/setting/theme');
    },
    onCancel() {},
  });
}

const configMap = {
  'globalNavigation': HeaderConfig,
  'navigationContent': NavConfig,
  'banner': BannerConfig,
  'course': GoodsConfig,
  'classroom': GoodsConfig,
  'openCourse': GoodsConfig,
  'itemBankExercise': GoodsConfig,
  'teacher': TeacherConfig,
  'vip': VipConfig,
  'article': ArticleConfig,
  'footer': FooterConfig,
}

const homepageSetting = ref({
  maincolor: '',
  content: [],
});

const componentNameMap = {
  'navigationContent': '导航栏',
  'course': '课程',
  'classroom': '班级',
  'itemBankExercise': '题库练习',
  'banner': '轮播 Banner',
  'openCourse': '公开课',
  'teacher': '名师',
  'vip': '会员',
  'article': '资讯',
  'footer': '关于我们',
}

//vuedraggable插件可以根据唯一id正确渲染组件
function addUUID(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      return {
        ...item,
        id: uuidv4(),
      }
    })
  }
}

function processContentEmptyName(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.name === '') {
        return {
          ...item,
          data: {
            ...item.data,
            name: componentNameMap[item.type]
          }
        }
      }
      return item;
    })
  }
}

function processBannerEmptyContent(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'banner') {
        item.data.content = item.data.content.filter(contentItem => {
          return contentItem.uri !== '';
        });
      }
      return item;
    })
  }
}

function processGoodsContent(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'course' || item.type === 'openCourse' || item.type === 'classroom' || item.type === 'itemBankExercise') {
        return {
          ...item,
          data: {
            ...item.data,
            displayCategory: ['-createdTime', '-studentNum'].includes(item.data.displayType)
              ? (item.data.categories.length > 0)
              : false,
            categories: item.data.displayCategory && ['-createdTime', '-studentNum'].includes(item.data.displayType)
              ? item.data.categories.map(item => {
                return typeof item === 'object' ? item.value : item
              })
              : [],
            displayData: item.data.displayType === 'custom' ? item.data.displayData : [],
          }
        }
      }
      return item;
    })
  }
}

function processArticleCategories(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'article') {
        return {
          ...item,
          data: {
            ...item.data,
            categories: item.data.categories.map(item => {
              return typeof item === 'object' ? item.value : item
            }),
          }
        }
      }
      return item;
    })
  }
}

function processFooterEmptyLink(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'footer') {
        return {
          ...item,
          data: {
            ...item.data,
            customizeContent: item.data.customizeContent
              .map(contentItem => {
                return {
                  ...contentItem,
                  link: contentItem.link
                    .filter(linkItem => linkItem.name !== '')
                }
              }).filter(item => item.name !== '' || item.link.length > 0),
          }
        }
      }
      return item;
    })
  }
}

function processTeacherContent(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'teacher') {
        return {
          ...item,
          data: {
            ...item.data,
            content: item.data.content.filter(item => item.userId !== '' || item.avatar !== '' || item.userName !== '' || item.title !== '' || item.introduce !== '')
          }
        }
      }
      return item;
    })
  }
}

function removeUUID(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(({ id, ...rest }) => rest)
  }
}

function initBannerContent(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'banner') {
        if (item.data.content.length === 0) {
          return {
            ...item,
            data: {
              ...item.data,
              content: [
                {
                  uri: '',
                  url: '',
                }
              ],
            }
          }
        }
        return item;
      }
      return item;
    })
  }
}

function initFooterContent(homepageSetting) {
  const types = homepageSetting.content.map(item => item.type)
  return {
    ...homepageSetting,
    content: types.includes('footer')
      ? [
        ...homepageSetting.content.map(item => {
          if (item.type === 'footer') {
            if (!item.data) {
              return {
                type: 'footer',
                data: {
                  color: '#021D43',
                  brandUri: '',
                  customizeContent: [],
                  displayContactInfo: false,
                  email: '',
                  phone: '',
                  address: '',
                  qrCode: [
                    {
                      uri: '',
                      name: '',
                    }
                  ],
                }
              }
            }
            return item;
          }
          return item;
        })
      ]
      : [
        ...homepageSetting.content,
        {
          type: 'footer',
          data: {
            color: '#021D43',
            brandUri: '',
            customizeContent: [],
            displayContactInfo: false,
            email: '',
            phone: '',
            address: '',
            qrCode: [
              {
                uri: '',
                name: '',
              }
            ],
          }
        }
      ]
  }
}

function initTeacherContent(homepageSetting) {
  return {
    ...homepageSetting,
    content: homepageSetting.content.map(item => {
      if (item.type === 'teacher') {
        if (item.data.content.length === 0) {
          return {
            ...item,
            data: {
              ...item.data,
              content: [
                {
                  avatar: '',
                  introduce: '',
                  title: '',
                  userId: '',
                  userName: '',
                }
              ],
            }
          }
        }
        return item;
      }
      return item;
    })
  }
}

function pipe(...fns) {
  return (initialValue) => fns.reduce((acc, fn) => fn(acc), initialValue);
}

const initHomepageSettingData = pipe(
  addUUID,
  initBannerContent,
  initFooterContent,
  initTeacherContent,
)

const processHomepageSettingData = pipe(
  removeUUID,
  processContentEmptyName,
  processBannerEmptyContent,
  processGoodsContent,
  processFooterEmptyLink,
  processArticleCategories,
  processTeacherContent,
);

async function preview() {
  if (mode.value === 'preview') {
    selectedIndex.value = -1;
  } else {
    try {
      previewBtnLoading.value = true;
      await Api.themeConfigs.update('marketing', processHomepageSettingData(homepageSetting.value), true);
    } finally {
      clientSide.value = 'web';
      previewBtnLoading.value = false;
    }
  }
  mode.value = mode.value === 'edit' ? 'preview' : 'edit';
}

async function save() {
  try {
    saveBtnLoading.value = true;
    homepageSetting.value = processHomepageSettingData(homepageSetting.value);
    await Api.themeConfigs.update('marketing', homepageSetting.value);
    goto('/admin/v2/setting/theme');
  } finally {
    saveBtnLoading.value = false;
  }
}

async function getHomepageSetting() {
  const res = await Api.themeConfigs.get('marketing');
  homepageSetting.value = initHomepageSettingData(res);
}
onMounted(async () => {
  await getHomepageSetting();
  initTour();
})

const synchronizationNav = ref(false);
const synchronizationFriendlyLink = ref(false);
const synchronizationQualifications = ref(false);
const scrollContainer = ref(null);
const willInsertIndex = ref(-1);

const tourVisible = ref(false);
const componentSettingRef = ref(null);
const previewRef = ref(null);
const configRef = ref(null);
const tourCurrent = ref(0);
const tourSteps = [
  {
    title: '添加组件',
    description: '拖动组件至右侧预览区进行添加',
    target: () => componentSettingRef.value && componentSettingRef.value.$el,
    placement: 'right',
    type: 'primary',
  },
  {
    title: '选择模块',
    description: '选中需要配置的模块进行个性化编辑',
    target: () => previewRef.value && previewRef.value.$el,
    placement: 'top',
    type: 'primary',
    arrow: false,
    prevButtonProps: {
      style: { display: 'none' }
    }
  },
  {
    title: '编辑模块',
    description: '在右侧操作区进行模块编辑',
    target: () => configRef.value && configRef.value.$el,
    placement: 'left',
    type: 'primary',
    prevButtonProps: {
      style: { display: 'none' }
    }
  },
];

function initTour() {
  const marketingTour = localStorage.getItem('marketing-tour');
  if (marketingTour !== '1') {
    onChangeTour(true);
  }
}

function onChangeTour(val) {
  tourVisible.value = val;
}

function onFinishTour() {
  localStorage.setItem('marketing-tour', '1');
}
</script>

<template>
  <AntConfigProvider>
    <div class="flex flex-col h-full" :class="{ 'min-w-[1720px]': mode === 'edit', 'min-w-[1200px]': mode === 'preview' }">
      <div class="fixed z-[90] left-0 w-full flex justify-between items-center border border-solid border-[#F0F0F0] border-x-0 border-t-0 px-20 py-16 bg-white">
        <div class="flex items-center gap-4">
          <LeftOutlined class="text-[rgba(0,0,0,0.88)] cursor-pointer" @click="showReturnConfirm"/>
          <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px]">营销主题</div>
        </div>
        <a-radio-group v-if="mode === 'preview'" v-model:value="clientSide">
          <a-radio-button value="web">Web 端</a-radio-button>
          <a-radio-button value="h5">H5 端</a-radio-button>
        </a-radio-group>
        <div class="flex gap-12">
          <a-button :loading="previewBtnLoading" @click="preview">{{ mode === 'preview' ? '取消预览' : '预览' }}</a-button>
          <a-button type="primary" :loading="saveBtnLoading" @click="save">保存</a-button>
        </div>
      </div>
      <div class="flex h-full">
        <transition name="slide-left">
          <div v-if="mode === 'edit'"
               class="transition-all duration-500 ease-in-out fixed z-[90] left-0 top-65 border border-solid border-[#F0F0F0] border-y-0 border-l-0 w-240 shrink-0 h-[calc(100vh-65px)] bg-white px-20 py-8 flex flex-col overflow-auto"
          >
            <a-tabs v-model:activeKey="activeKey">
              <a-tab-pane key="component-setting" tab="组件设置">
                <ComponentSetting
                  ref="componentSettingRef"
                  :homepage-setting="homepageSetting"
                  :synchronization-nav="synchronizationNav"
                  v-model:show-placeholder="showPlaceholder"
                  v-model:will-insert-index="willInsertIndex"
                />
              </a-tab-pane>
              <a-tab-pane key="theme-setting" tab="主题设置">
                <ThemeSetting
                  v-model:homepage-setting="homepageSetting"
                />
              </a-tab-pane>
            </a-tabs>
          </div>
        </transition>
        <div v-if="mode === 'edit'"
             ref="scrollContainer"
             class="transition-all duration-500 ease-in-out w-full bg-[#C6C6C6] mt-65 flex flex-col overflow-auto"
             :class="{ 'ml-240 scroll-pl-[240px]': mode === 'edit', 'mr-280 scroll-pr-[280px]': mode === 'edit' && selectedIndex >= 0, 'ml-0 mr-0 scroll-x-0': mode === 'preview' }"
        >
          <Preview
            ref="previewRef"
            :show-placeholder="showPlaceholder"
            :mode="mode"
            :scroll-container="scrollContainer"
            :will-insert-index="willInsertIndex"
            :synchronization-nav="synchronizationNav"
            :synchronization-friendly-link="synchronizationFriendlyLink"
            :synchronization-qualifications="synchronizationQualifications"
            v-model:homepage-setting="homepageSetting"
            v-model:selected-index="selectedIndex"
          />
        </div>
        <div v-else-if="mode === 'preview'" class="mt-65" :class="{ 'w-full': clientSide === 'web','mx-auto': clientSide === 'h5' }">
          <iframe
            src="/?themeEditing=1"
            class="border-none h-full"
            :class="{ 'w-full': clientSide === 'web', 'w-389': clientSide === 'h5' }"
          ></iframe>
        </div>
        <transition name="slide-right">
          <div v-if="mode === 'edit' && selectedIndex >= 0"
               class="transition-all duration-500 ease-in-out fixed z-[90] right-0 top-65 border border-solid border-[#F0F0F0] border-y-0 border-r-0 w-280 shrink-0 h-[calc(100vh-65px)] bg-white overflow-y-auto"
          >
            <component
              ref="configRef"
              :is="configMap[homepageSetting.content[selectedIndex]?.type]"
              :selected-index="selectedIndex"
              :type="homepageSetting.content[selectedIndex]?.type"
              v-model:homepage-setting="homepageSetting"
              @synchronization-nav="synchronizationNav = !synchronizationNav"
              @synchronization-friendly-link="synchronizationFriendlyLink = !synchronizationFriendlyLink"
              @synchronization-qualifications="synchronizationQualifications = !synchronizationQualifications"
            />
          </div>
        </transition>
      </div>
    </div>
    <a-tour v-model:current="tourCurrent"
            :open="tourVisible"
            :steps="tourSteps"
            @close="onChangeTour(false)"
            @finish="onFinishTour"
    >
      <template #indicatorsRender="{ current, total }">
        <span>{{ current + 1 }} / {{ total }}</span>
      </template>
    </a-tour>
  </AntConfigProvider>
</template>

<style scoped>
.slide-left-enter-from,
.slide-left-leave-to {
  transform: translateX(-100%);
  opacity: 0;
}

.slide-right-enter-from,
.slide-right-leave-to {
  transform: translateX(100%);
  opacity: 0;
}
</style>


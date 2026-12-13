<script setup>
import draggable from 'vuedraggable';
import {computed} from 'vue';
import navigationContentIcon from '../../../../../img/themes/marketing/navigation-content-icon.jpg'
import courseIcon from '../../../../../img/themes/marketing/course-icon.jpg'
import classroomIcon from '../../../../../img/themes/marketing/classroom-icon.jpg'
import itemBankExerciseIcon from '../../../../../img/themes/marketing/item-bank-exercise-icon.jpg'
import bannerIcon from '../../../../../img/themes/marketing/banner-icon.jpg'
import openCourseIcon from '../../../../../img/themes/marketing/open-course-icon.jpg'
import teacherIcon from '../../../../../img/themes/marketing/teacher-icon.jpg'
import vipIcon from '../../../../../img/themes/marketing/vip-icon.jpg'
import articleIcon from '../../../../../img/themes/marketing/article-icon.jpg'
import {cloneDeep} from 'lodash';

const components = computed(() =>[
  {
    type: 'base',
    children: [
      {
        type: 'navigationContent',
        data: {
          displayNum: null,
        }
      },
    ]
  },
  {
    type: 'product',
    children: [
      {
        type: 'course',
        data: {
          name: '课程',
          displayNum: 4,
          displayType: '-createdTime',
          displayData: [],
          displayCategory: false,
          categories: [],
        },
      },
      {
        type: 'classroom',
        data: {
          name: '班级',
          displayNum: 4,
          displayType: '-createdTime',
          displayData: [],
          displayCategory: false,
          categories: [],
        },
      },
      {
        type: 'itemBankExercise',
        data: {
          name: '题库练习',
          displayType: '-createdTime',
          displayData: [],
          displayCategory: false,
          categories: [],
        },
      },
    ]
  },
  {
    type: 'marketing',
    children: [
      {
        type: 'banner',
        data: {
          content: [
            {
              uri: '',
              url: '',
            }
          ],
          displayCategory: false,
          displayType: 'course'
        }
      },
      {
        type: 'openCourse',
        data: {
          name: '公开课',
          displayNum: 4,
          displayType: '-createdTime',
          displayData: [],
          displayCategory: false,
          categories: [],
        },
      },
      {
        type: 'teacher',
        data: {
          name: '名师',
          content: [
            {
              userId: '',
              avatar: '',
              userName: '',
              title: '',
              introduce: '',
            }
          ],
        },
      },
      ...(props.homepageSetting.vipEnabled
        ? [{
            type: 'vip',
            data: {
              name: '会员',
              color: '#EEBA59',
            },
          }]
        : []
      ),
      {
        type: 'article',
        data: {
          name: '资讯',
          categories: [],
          displayNum: 8,
          displayType: 'published',
        },
      },
    ]
  },
]);

const componentNameMap = {
  'base': '基础组件',
  'product': '商品组件',
  'marketing': '营销组件',
  'navigationContent': '导航栏',
  'course': '课程',
  'classroom': '班级',
  'itemBankExercise': '题库练习',
  'banner': '轮播 Banner',
  'openCourse': '公开课',
  'teacher': '名师',
  'vip': '会员',
  'article': '资讯',
}
const componentIconMap = {
  'navigationContent': navigationContentIcon,
  'course': courseIcon,
  'classroom': classroomIcon,
  'itemBankExercise': itemBankExerciseIcon,
  'banner': bannerIcon,
  'openCourse': openCourseIcon,
  'teacher': teacherIcon,
  'vip': vipIcon,
  'article': articleIcon,
}
const componentLimitMap = {
  'vip': 1,
  'navigationContent': 4,
  'banner': 4,
  'teacher': 4,
  'article': 4,
  'course': 8,
  'classroom': 8,
  'itemBankExercise': 8,
  'openCourse': 8,
}

const showPlaceholder = defineModel("showPlaceholder",{ type: Boolean, default: false })
const willInsertIndex = defineModel("willInsertIndex",{ type: Number, default: -1 })
const props = defineProps({
  homepageSetting: Object,
});
function onStart(evt) {
  willInsertIndex.value = -1;
  if (!isExceedNumLimit(evt.item.__draggable_context.element.type)) {
    showPlaceholder.value = true
  }
}
function onEnd() {
  willInsertIndex.value = -1;
  showPlaceholder.value = false
}
function onClone(item) {
  return cloneDeep(item);
}

function checkMove(evt) {
  willInsertIndex.value = evt.willInsertAfter || evt.draggedContext.futureIndex === 0 ? evt.draggedContext.futureIndex + 1 : evt.draggedContext.futureIndex;
  return (
    !insertBeforeHeader(evt)
    && !insertAfterFooter(evt)
    && !isExceedNumLimit(evt.draggedContext.element.type)
  );
}

const isExceedNumLimit = (type) => {
  return props.homepageSetting.content.filter(item => item.type === type).length >= componentLimitMap[type]
}

const insertBeforeHeader = (evt) => {
  return evt.willInsertAfter === false && evt.relatedContext.index === 0
}

const insertAfterFooter = (evt) => {
  return evt.willInsertAfter === true && evt.relatedContext.index === props.homepageSetting.content.length - 1
}
</script>

<template>
  <div class="flex flex-col gap-12">
    <div v-for="component in components" class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.45)] text-[14px] font-normal leading-[22px]">{{ componentNameMap[component.type] }}</div>
      <div class="flex flex-col">
        <draggable
          v-model="component.children"
          :group="{ name: 'components', put: false, pull: 'clone' }"
          :sort="false"
          :clone="onClone"
          item-key="type"
          @start="onStart"
          @end="onEnd"
          :move="checkMove"
          class="flex flex-col gap-8"
        >
          <template #item="{ element }">
            <div class="bg-white rounded-[6px]" :class="{ 'opacity-40 cursor-not-allowed': isExceedNumLimit(element.type), 'cursor-move': !isExceedNumLimit(element.type) }">
              <a-tooltip placement="right" :trigger="isExceedNumLimit(element.type) ? 'hover' : 'none'">
                <template #title>组件已到达添加上限</template>
                <div class="p-8 flex gap-8 items-center">
                  <img class="size-44 rounded-[6px]" :src="componentIconMap[element.type]" alt="">
                  <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">{{ componentNameMap[element.type] }}</div>
                </div>
              </a-tooltip>
            </div>
          </template>
        </draggable>
      </div>
    </div>
  </div>
</template>


<script setup>
import {ref, toRaw, watch} from 'vue';
import Api from '../../../../../api';
import {TreeSelect} from 'ant-design-vue';
import Selector from './Selector.vue';
import {isObjectArray} from '../../index';

const props = defineProps({
  selectedIndex: Number,
  type: String,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

const componentNameMap = {
  'course': '课程',
  'classroom': '班级',
  'openCourse': '公开课',
  'itemBankExercise': '题库练习',
}

const categoryTypeMap = {
  'course': 'course',
  'classroom': 'classroom',
  'openCourse': 'course',
  'itemBankExercise': 'itemBankExercise',
}

function handleBlur() {
  if (homepageSetting.value.content[props.selectedIndex].data.name === '') {
    homepageSetting.value.content[props.selectedIndex].data.name = componentNameMap[props.type]
  }
}

const displayNumOptions = [
  {
    value: 4,
    label: '4',
  },
  {
    value: 8,
    label: '8',
  },
  {
    value: 12,
    label: '12',
  },
]

function transformToTree(data) {
  return data.map(item => {
    const node = {
      label: item.name,
      value: item.id,
      disabled: false,
    };
    if (item.children && item.children.length > 0) {
      node.children = transformToTree(item.children);
    }
    return node;
  });
}

function flattenCategories(categories) {
  return categories.flatMap(item => [
    { id: item.id, name: item.name },
    ...(item.children ? flattenCategories(item.children) : [])
  ]);
}

const originCategories = ref([]);
const categories = ref([]);
async function initCategories() {
  const res = await Api.category.get(categoryTypeMap[props.type]);
  originCategories.value = transformToTree(res);
  categories.value = transformToTree(res);
  if (isObjectArray(homepageSetting.value.content[props.selectedIndex].data.categories)) {
    return;
  }
  initGoodsCategories(props.type, flattenCategories(res))
}

function initGoodsCategories(type, res) {
  homepageSetting.value = {
    ...homepageSetting.value,
    content: homepageSetting.value.content.map(item => {
      if (item.type === type) {
        return {
          ...item,
          data: {
            ...item.data,
            categories: item.data.categories.map(id => {
              const foundCategory = res.find(category => category.id === id);
              return {
                label: foundCategory ? foundCategory.name : '',
                value: id,
                disabled: false,
              }
            }).filter(item => item.label !== '')
          }
        }
      }
      return item;
    })
  };
}

watch(() => props.type, async () => {
  await initCategories();
}, {immediate: true})

watch(() => homepageSetting.value.content[props.selectedIndex].data.categories, (newVal) => {
  if (newVal && newVal.length >= 5) {
    disableUnselectedNodes(categories.value, newVal);
  } else {
    enableAllNodes(categories.value);
  }
});

function disableUnselectedNodes(nodes, selectedValues) {
  nodes.forEach(node => {
    if (!selectedValues.map(item => item.value).includes(node.value)) {
      node.disabled = true;
    }
    if (node.children && node.children.length > 0) {
      disableUnselectedNodes(node.children, selectedValues);
    }
  });
}

function enableAllNodes(nodes) {
  nodes.forEach(node => {
    node.disabled = false;
    if (node.children && node.children.length > 0) {
      enableAllNodes(node.children);
    }
  });
}

const selectorDrawerVisible = ref(false)
function openSelectorDrawer() {
  selectorDrawerVisible.value = true
}

function onFinish(val) {
  homepageSetting.value.content[props.selectedIndex].data.displayData = val.selectedIds;
}
</script>

<template>
  <div class="p-20 flex flex-col gap-24">
    <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px]">{{ componentNameMap[props.type] }}</div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">组件名称</div>
      <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.name" placeholder="请输入" show-count :maxlength="30" class="w-full" @blur="handleBlur"/>
    </div>
    <div v-if="['course', 'classroom', 'openCourse'].includes(type)" class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">展示个数</div>
      <a-select v-model:value="homepageSetting.content[selectedIndex].data.displayNum" :options="displayNumOptions" class="w-120"></a-select>
    </div>
    <div class="flex flex-col gap-8">
      <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">展示设置</div>
      <a-radio-group v-model:value="homepageSetting.content[selectedIndex].data.displayType" class="flex flex-col gap-12">
        <div class="flex">
          <a-radio value="-createdTime" class="flex-1">
            <a-tooltip>
              <template #title>最新发布的优先展示</template>
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 decoration-gray-400">按最新</div>
            </a-tooltip>
          </a-radio>
          <a-radio value="-studentNum" class="flex-1">
            <a-tooltip>
              <template #title>浏览量最多的优先展示</template>
              <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px] underline decoration-dashed underline-offset-4 decoration-gray-400">按最热</div>
            </a-tooltip>
          </a-radio>
        </div>
        <div class="flex">
          <a-radio value="-recommendedSeq" class="flex-1">按推荐</a-radio>
          <a-radio value="custom" class="flex-1">自定义</a-radio>
        </div>
      </a-radio-group>
    </div>
    <div v-if="['-createdTime', '-studentNum'].includes(homepageSetting.content[selectedIndex].data.displayType)" class="flex flex-col gap-12">
      <div class="flex justify-between items-center">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">分类显示</div>
        <a-switch v-model:checked="homepageSetting.content[selectedIndex].data.displayCategory" />
      </div>
      <a-tree-select
        v-if="homepageSetting.content[selectedIndex].data.displayCategory"
        v-model:value="homepageSetting.content[selectedIndex].data.categories"
        :show-search="true"
        class="w-full"
        :dropdown-style="{ maxHeight: '400px', overflow: 'auto' }"
        placeholder="请选择分类"
        treeCheckStrictly
        allow-clear
        tree-checkable
        tree-default-expand-all
        :tree-data="categories"
        tree-node-filter-prop="label"
        :show-checked-strategy="TreeSelect.SHOW_ALL"
      >
      </a-tree-select>
    </div>
    <a-button v-if="homepageSetting.content[selectedIndex].data.displayType === 'custom'" type="primary" ghost class="border-dashed" @click="openSelectorDrawer">
      {{`选择${ componentNameMap[props.type] }${ homepageSetting.content[selectedIndex].data.displayData.length > 0 ? ` (${homepageSetting.content[selectedIndex].data.displayData.length})` : ''}` }}
    </a-button>
  </div>
  <Selector
    v-model:selector-drawer-visible="selectorDrawerVisible"
    :selected-index="selectedIndex"
    :homepage-setting="homepageSetting"
    :origin-categories="originCategories"
    :type="type"
    @finish="onFinish"
  ></Selector>
</template>

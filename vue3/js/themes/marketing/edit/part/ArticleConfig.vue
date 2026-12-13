<script setup>
import {onMounted, ref, toRaw, watch} from 'vue';
import Api from '../../../../../api';
import {TreeSelect} from 'ant-design-vue';

const props = defineProps({
  selectedIndex: Number,
  type: String,
});
const homepageSetting = defineModel('homepageSetting', { type: Object })
const emit = defineEmits(['synchronizationNav', 'synchronizationFriendlyLink', 'synchronizationQualifications']);

function handleBlur() {
  if (homepageSetting.value.content[props.selectedIndex].data.name === '') {
    homepageSetting.value.content[props.selectedIndex].data.name = '资讯'
  }
}

function buildCategoryTree(flatData) {
  const nodeMap = new Map();
  flatData.forEach(item => {
    nodeMap.set(item.id, {
      label: item.name,
      value: item.id,
      disabled: false,
      children: []
    });
  });
  const tree = [];
  flatData.forEach(item => {
    const node = nodeMap.get(item.id);
    if (item.parentId === "0") {
      tree.push(node);
    } else {
      const parent = nodeMap.get(item.parentId);
      if (parent) {
        parent.children.push(node);
      } else {
        tree.push(node);
      }
    }
  });
  return tree;
}

const categories = ref([]);
const categoryTreeData = ref([]);
async function getCategories() {
  const res = await Api.article.getCategories();
  categories.value = res;
  categoryTreeData.value = buildCategoryTree(res);
}

function initArticleCategories() {
  const rawHomepageSetting = toRaw(homepageSetting.value);
  const updatedContent = rawHomepageSetting.content.map(item => {
    if (item.type === 'article') {
      return {
        ...item,
        data: {
          ...item.data,
          categories: item.data.categories.map(id => {
            const foundCategory = categories.value.find(category => category.id === id);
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
  homepageSetting.value = {
    ...rawHomepageSetting,
    content: updatedContent
  };
}

onMounted(async () => {
  await getCategories();
  initArticleCategories();
})

watch(() => homepageSetting.value.content[props.selectedIndex].data.categories, (newVal) => {
  if (newVal && newVal.length >= 4) {
    disableUnselectedNodes(categoryTreeData.value, newVal);
  } else {
    enableAllNodes(categoryTreeData.value);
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

const sortOptions = [
  {
    value: 'published',
    label: '最新',
  },
  {
    value: 'featured',
    label: '头条',
  },
  {
    value: 'promoted',
    label: '推荐',
  },
  {
    value: 'sticky',
    label: '置顶',
  },
]
</script>

<template>
  <div class="p-20 flex flex-col">
    <div class="flex flex-col gap-24">
      <div class="text-[rgba(0,0,0,0.88)] text-[16px] font-medium leading-[24px]">资讯</div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">组件名称</div>
        <a-input v-model:value.trim="homepageSetting.content[selectedIndex].data.name" placeholder="请输入" show-count :maxlength="30" class="w-full" @blur="handleBlur"/>
      </div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">栏目设置</div>
        <a-tree-select
          v-model:value="homepageSetting.content[selectedIndex].data.categories"
          :show-search="true"
          class="w-full"
          :dropdown-style="{ maxHeight: '400px', overflow: 'auto' }"
          treeCheckStrictly
          allow-clear
          tree-checkable
          tree-default-expand-all
          :tree-data="categoryTreeData"
          tree-node-filter-prop="label"
          :show-checked-strategy="TreeSelect.SHOW_ALL"
        >
        </a-tree-select>
      </div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">资讯个数</div>
        <a-select v-model:value="homepageSetting.content[selectedIndex].data.displayNum" :options="displayNumOptions" class="w-120"></a-select>
      </div>
      <div class="flex flex-col gap-8">
        <div class="text-[rgba(0,0,0,0.88)] text-[14px] font-normal leading-[22px]">排序设置</div>
        <a-select v-model:value="homepageSetting.content[selectedIndex].data.displayType" :options="sortOptions" class="w-120"></a-select>
      </div>
    </div>
  </div>
</template>

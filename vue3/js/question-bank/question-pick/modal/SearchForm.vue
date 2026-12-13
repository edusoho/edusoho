<script setup>
import AntConfigProvider from '../../../components/AntConfigProvider.vue';
import {computed, nextTick, ref} from 'vue';
import TagSelectModal from '../../widgets/TagSelectModal.vue';
import Selector from 'app/js/question-bank/common/selector';
import {trans} from 'vue3/js/common';

const element = $('.js-select-container');
const table = $('.js-select-table');
const renderUrl = table.data('url');
const selector = new Selector(table);

const difficulty = ref('default')
const type = ref('default')
const keyword = ref()
const tagIds = ref([])

const difficultyList = [
  {label: trans('question_bank.question_pick.search_form.all_difficulty'), value: 'default'},
  {label: trans('question_bank.question_pick.search_form.difficulty_simple'), value: 'simple'},
  {label: trans('question_bank.question_pick.search_form.difficulty_normal'), value: 'normal'},
  {label: trans('question_bank.question_pick.search_form.difficulty_hard'), value: 'difficulty'},
]
const typeList = [
  {label: trans('question_bank.question_pick.search_form.all_type'), value: 'default'},
  {label: trans('question_bank.question_pick.search_form.type_single_choice'), value: 'single_choice'},
  {label: trans('question_bank.question_pick.search_form.type_choice'), value: 'choice'},
  {label: trans('question_bank.question_pick.search_form.type_uncertain_choice'), value: 'uncertain_choice'},
  {label: trans('question_bank.question_pick.search_form.type_essay'), value: 'essay'},
  {label: trans('question_bank.question_pick.search_form.type_determine'), value: 'determine'},
  {label: trans('question_bank.question_pick.search_form.type_fill'), value: 'fill'},
  {label: trans('question_bank.question_pick.search_form.type_material'), value: 'material'},
]

// 定义翻译文本供模板使用
const t = {
  keywordPlaceholder: trans('question_bank.question_pick.search_form.keyword_placeholder'),
  filterTag: trans('question_bank.question_pick.search_form.filter_tag'),
  searchButton: trans('question_bank.question_pick.search_form.search_button'),
}

// 计算属性：筛选标签按钮文本
const filterTagText = computed(() => {
  return tagIds.value.length > 0 
    ? trans('question_bank.question_pick.search_form.filter_tag_with_count', {count: tagIds.value.length})
    : t.filterTag
})

const tagSelectModalVisible = ref(false)
function openTagSelectModal() {
  tagSelectModalVisible.value = true
}

function onConfirm(ids) {
  tagIds.value = ids;
}

function onSearch() {
  element.find('.js-page').val(1);
  const conditions = `difficulty=${difficulty.value === 'default' ? '' : difficulty.value
                      }&type=${type.value === 'default' ? '' : type.value
                      }&keyword=${keyword.value || ''
                      }&tagIds=${tagIds.value
                      }&page=${element.find('.js-page').val()
                      }&exclude_ids=${$('.js-excludeIds').val()
                      }&category_id=${$('.js-category-choose').val()}`;
  $.ajax({
    type: 'GET',
    url: renderUrl,
    data: conditions
  }).done(
    function(resp) {
      nextTick(() => {
        table.html(resp);
        selector.updateTable();
        $('a[data-toggle=tooltip]').tooltip({container: 'body'});
      })
    }
  ).fail(
    function() {
      const loading = '<div class="empty" colspan="10" style="color:#999;padding:80px;">' + Translator.trans('加载出错了...') + '</div>';
      table.html(loading);
    }
  );
}
</script>

<template>
  <AntConfigProvider>
    <div class="flex justify-between items-center mb-24">
      <div class="flex gap-10">
        <a-select
          v-model:value="difficulty"
          class="w-100"
        >
          <a-select-option v-for="(item, index) in difficultyList" :value="item.value" :key="index">{{ item.label }}</a-select-option>
        </a-select>
        <a-select
          v-model:value="type"
          class="w-120"
        >
          <a-select-option v-for="(item, index) in typeList" :value="item.value" :key="index">{{ item.label }}</a-select-option>
        </a-select>
        <a-input v-model:value="keyword" class="w-200" :placeholder="t.keywordPlaceholder" />
        <a-button type="primary" ghost @click="openTagSelectModal">{{ filterTagText }}</a-button>
      </div>
      <a-button type="primary" @click="onSearch">{{ t.searchButton }}</a-button>
    </div>
    <TagSelectModal
      v-model="tagSelectModalVisible"
      :params="{mode: 'filter', tagIds: tagIds}"
      @ok="onConfirm"
    />
    <input type="hidden" class="js-search-form-difficulty" :value=difficulty>
    <input type="hidden" class="js-search-form-type" :value=type>
    <input type="hidden" class="js-search-form-keyword" :value=keyword>
    <input type="hidden" class="js-search-form-tagIds" :value=tagIds>
  </AntConfigProvider>
</template>


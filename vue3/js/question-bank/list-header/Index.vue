<script setup>
import {message} from 'ant-design-vue';
import Api from '../../../api';
import {goto} from '../../common';
import {nextTick, onMounted, ref, computed} from 'vue';
import Selector from 'app/js/question-bank/common/selector';
import AntConfigProvider from '../../components/AntConfigProvider.vue';
import TagSelectModal from '../widgets/TagSelectModal.vue';
import {trans} from 'vue3/js/common';

const categoryId = ref('')
const difficulty = ref('default')
const type = ref('default')
const keyword = ref('')
const tagIds = ref([])

const exportUrl = $('.js-export-value').val()
const selector = new Selector($('.js-question-html'))
const modal = $('#modal')
const importModalUrl = $('.js-list-header-import').val()
const element = $('.js-question-container')
const renderUrl = $('.js-question-html').data('url')
const table = $('.js-question-html')
const categoryContainer = $('.js-category-content')

const questionBankId = $('.js-questionBank-id').val()

const addQuestion = [
  {label: trans('question_bank.list_header.add_question.single_choice'), value: `/question_bank/${questionBankId}/question/single_choice/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.choice'), value: `/question_bank/${questionBankId}/question/choice/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.uncertain_choice'), value: `/question_bank/${questionBankId}/question/uncertain_choice/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.essay'), value: `/question_bank/${questionBankId}/question/essay/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.determine'), value: `/question_bank/${questionBankId}/question/determine/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.fill'), value: `/question_bank/${questionBankId}/question/fill/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
  {label: trans('question_bank.list_header.add_question.material'), value: `/question_bank/${questionBankId}/question/material/create?goto=/question_bank/${questionBankId}/questions&categoryId=`},
]

const difficultyList = [
  {label: trans('question_bank.list_header.difficulty.all'), value: 'default'},
  {label: trans('question_bank.list_header.difficulty.simple'), value: 'simple'},
  {label: trans('question_bank.list_header.difficulty.normal'), value: 'normal'},
  {label: trans('question_bank.list_header.difficulty.hard'), value: 'difficulty'},
]

const typeList = [
  {label: trans('question_bank.list_header.type.all'), value: 'default'},
  {label: trans('question_bank.list_header.type.single_choice'), value: 'single_choice'},
  {label: trans('question_bank.list_header.type.choice'), value: 'choice'},
  {label: trans('question_bank.list_header.type.uncertain_choice'), value: 'uncertain_choice'},
  {label: trans('question_bank.list_header.type.essay'), value: 'essay'},
  {label: trans('question_bank.list_header.type.determine'), value: 'determine'},
  {label: trans('question_bank.list_header.type.fill'), value: 'fill'},
  {label: trans('question_bank.list_header.type.material'), value: 'material'},
]

const filterTagText = computed(() => {
  return tagIds.value.length > 0 
    ? trans('question_bank.list_header.filter_tag_with_count', {count: tagIds.value.length})
    : trans('question_bank.list_header.filter_tag')
})

async function duplicateChecking() {
  if($("[name=question_count]").val() == 0) {
    message.warning(trans('question_bank.list_header.no_questions_in_category'));
  }
  const hide = message.loading(trans('question_bank.list_header.checking_duplicates'), 0);
  try {
    const res = await Api.questionBank.getDuplicativeMaterial($("[name=questionBankId]").val(), $("[name=category_id]").val())
    hide();
    if (res.length > 0) {
      goto(`/question_bank/${$('.js-questionBank-id').val()}/check_duplicative_questions?categoryId=${categoryId.value ? categoryId.value : ''}`)
    } else {
      message.warning(trans('question_bank.list_header.no_duplicate_questions'));
    }
  } catch (err) {
    hide()
    message.error(err.message)
  }
}

function exportQuestion() {
  const currentDifficulty = difficulty.value === 'default' ? '' : difficulty.value
  const currentType = type.value === 'default' ? '' : type.value
  const currentCategoryId = $('.js-category-choose').val()

  const a = document.createElement('a')
  a.href =  exportUrl + '?category_id=' + currentCategoryId + '&ids=' + selector.toJson() + '&difficulty=' + currentDifficulty + '&type=' + currentType + '&keyword=' + keyword.value
  a.click()
}

function importQuestion() {
  modal.load(importModalUrl)
  modal.modal('show');
}

const tagSelectModalVisible = ref(false)
function openTagSelectModal() {
  tagSelectModalVisible.value = true
}

function onConfirm(ids) {
  tagIds.value = ids;
}

function onReset() {
  difficulty.value = 'default';
  type.value = 'default';
  keyword.value = '';
  tagIds.value = [];
  resetPage();
  const params = {
    category_id: $('.js-category-choose').val(),
    difficulty: difficulty.value === 'default' ? '' : difficulty.value,
    type: type.value === 'default' ? '' : type.value,
    keyword: keyword.value,
    tagIds: tagIds.value,
    perpage: $('.js-current-perpage-count').children('option:selected').val(),
    page: element.find('.js-page').val()
  }

  $.ajax({
    type: 'GET',
    url: renderUrl,
    data: params
  }).done(
    function(resp) {
      nextTick(() => {
        table.html(resp);
        selector.updateTable();
      })
    }
  ).fail(
    function() {}
  );
}

function resetPage() {
  element.find('.js-page').val(1);
}

function onSearch(isPaginator, defaultPages) {
  isPaginator || resetPage();
  categoryId.value = $('.js-category-choose').val();
  const params = {
    category_id: categoryId.value,
    difficulty: difficulty.value === 'default' ? '' : difficulty.value,
    type: type.value === 'default' ? '' : type.value,
    keyword: keyword.value,
    tagIds: tagIds.value,
    perpage: defaultPages ? defaultPages : $('.js-current-perpage-count').children('option:selected').val(),
    page: element.find('.js-page').val()
  }

  $.ajax({
    type: 'GET',
    url: renderUrl,
    data: params
  }).done(
    function(resp) {
      nextTick(() => {
        table.html(resp);
        selector.updateTable();
      })
    }
  ).fail(
    function() {}
  );
}

function onClickPagination(event) {
  const target = $(event.currentTarget);
  element.find('.js-page').val(target.data('page'));
  onSearch(true);
  event.preventDefault();
}

function onChangePagination(event) {
  onSearch();
}

function onClickCategorySearch(event) {
  const target = $(event.currentTarget);
  categoryContainer.find('.js-active-set.active').removeClass('active');
  target.addClass('active');
  $('.js-category-choose').val(target.data('id'));
  const defaultPages = 10
  onSearch(false, defaultPages);
}

function onClickAllCategorySearch(event) {
  const target = $(event.currentTarget);
  categoryContainer.find('.js-active-set.active').removeClass('active');
  target.addClass('active');
  $('.js-category-choose').val('');
  const defaultPages = 10
  onSearch(false, defaultPages);
}

onMounted(() => {
  element.on('click', '.pagination li', (event) => {
    onClickPagination(event)
  })
  element.on('change', '.js-current-perpage-count', (event) => {
    onChangePagination(event)
  })
  element.on('click', '.js-category-search', (event) => {
    onClickCategorySearch(event)
  })
  element.on('click', '.js-all-category-search', (event) => {
    onClickAllCategorySearch(event)
  })
})
</script>

<template>
  <AntConfigProvider>
    <div class="flex flex-col gap-18 mb-36">
      <div class="flex items-center justify-between">
        <div class="text-[16px] text-[#37393D] font-medium">{{ trans('question_bank.list_header.title') }}</div>
        <div class="flex gap-10">
          <a-button @click="duplicateChecking">{{ trans('question_bank.list_header.duplicate_check') }}</a-button>
          <a-button @click="exportQuestion">{{ trans('question_bank.list_header.export_questions') }}</a-button>
          <a-dropdown>
            <a-button>{{ trans('question_bank.list_header.add_question') }}</a-button>
            <template #overlay>
              <a-menu>
                <a-menu-item v-for="(item, index) in addQuestion" :key="index">
                  <a :href="item.value + categoryId">{{ item.label }}</a>
                </a-menu-item>
              </a-menu>
            </template>
          </a-dropdown>
          <a-button @click="importQuestion">{{ trans('question_bank.list_header.import_questions') }}</a-button>
        </div>
      </div>
      <div class="flex justify-between">
        <div class="flex gap-10">
          <a-select
            v-model:value="difficulty"
            class="w-140"
          >
            <a-select-option v-for="(item, index) in difficultyList" :value="item.value" :key="index">{{ item.label }}</a-select-option>
          </a-select>
          <a-select
            v-model:value="type"
            class="w-140"
          >
            <a-select-option v-for="(item, index) in typeList" :value="item.value" :key="index">{{ item.label }}</a-select-option>
          </a-select>
          <a-input v-model:value="keyword" class="w-240" :placeholder="trans('question_bank.list_header.keyword_placeholder')" />
          <a-button type="primary" ghost @click="openTagSelectModal">{{ filterTagText }}</a-button>
        </div>
        <div class="flex gap-10">
          <a-button @click="onReset">{{ trans('question_bank.list_header.reset') }}</a-button>
          <a-button type="primary" @click="onSearch">{{ trans('question_bank.list_header.search') }}</a-button>
        </div>
      </div>
    </div>
    <input type="hidden" class="js-list-header-difficulty" :value=difficulty>
    <input type="hidden" class="js-list-header-type" :value=type>
    <input type="hidden" class="js-list-header-keyword" :value=keyword>
    <input type="hidden" class="js-list-header-tagIds" :value=tagIds>
    <TagSelectModal
      v-model="tagSelectModalVisible"
      :params="{mode: 'filter', tagIds: tagIds}"
      @ok="onConfirm"
    />
  </AntConfigProvider>
</template>

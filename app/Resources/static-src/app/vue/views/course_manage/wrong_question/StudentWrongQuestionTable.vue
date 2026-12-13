<template>
  <a-table
    :columns="columns"
    :row-key="record => record.itemId"
    :data-source="data"
    :pagination="pagination"
    :loading="loading"
    @change="handleTableChange"
  >
    <template slot="order" slot-scope="order, record, index">
      {{ (pagination.current - 1) * 10 + index + 1 }}
    </template>

    <template slot="itemTitle" slot-scope="itemTitle">
      <span class="stem" v-html="formateQuestionStem(itemTitle)"></span>
    </template>

    <template slot="sourceType" slot-scope="sourceType">
      {{ formateQuestionSource(sourceType) }}
    </template>

    <template slot="sourceName" slot-scope="sourceName">
      {{ sourceName.join('、') }}
    </template>

    <template slot="actions" slot-scope="actions, record, index">
      <a-button type="link" @click="handleClickViewDetails(record.itemId, (pagination.current - 1) * 10 + index + 1)">{{ 'course.manage.wrong_question.table.view_detail' | trans }}</a-button>
    </template>
  </a-table>
</template>

<script>
import _ from 'lodash';

const columns = [
  {
    title: '',
    dataIndex: 'order',
    width: '10%',
    scopedSlots: { customRender: 'order' }
  },
  {
    title: Translator.trans('course.manage.wrong_question.table.question'),
    dataIndex: 'itemTitle',
    width: '30%',
    scopedSlots: { customRender: 'itemTitle' }
  },
  {
    title: Translator.trans('course.manage.wrong_question.table.task_name'),
    dataIndex: 'sourceName',
    width: '15%',
    scopedSlots: { customRender: 'sourceName' }
  },
  {
    title: Translator.trans('course.manage.wrong_question.table.source'),
    dataIndex: 'sourceType',
    width: '20%',
    scopedSlots: { customRender: 'sourceType' }
  },
  {
    title: Translator.trans('course.manage.wrong_question.table.wrong_times'),
    dataIndex: 'wrong_times',
    width: '15%'
  },
  {
    title: Translator.trans('course.manage.wrong_question.table.operation'),
    width: '10%',
    scopedSlots: { customRender: 'actions' }
  },
];

export default {
  name: 'WrongQuestionTable',

  props: {
    data: {
      type: Array,
      required: true
    },

    pagination: {
      type: Object,
      required: true
    },

    loading: {
      type: Boolean,
      required: true
    }
  },

  data() {
    return {
      columns,
      sources: {
        testpaper: Translator.trans('course.manage.wrong_question.search.source.testpaper'),
        homework: Translator.trans('course.manage.wrong_question.search.source.homework'),
        exercise: Translator.trans('course.manage.wrong_question.search.source.exercise'),
        wrong_question_exercise: Translator.trans('course.manage.wrong_question.search.source.wrong_question_exercise'),
      }
    }
  },

  methods: {
    formateQuestionStem(text) {
      const reg = /\[\[\]\]/g;
      if (!text.match(reg)) {
        return text;
      }
      let index = 1;
      return text.replace(reg, function() {
        return `<span class="stem-fill-blank ph16">(${index++})</span>`;
      });
    },

    formateQuestionSource(sources) {
      const result = _.map(sources, sourceType => {
        return this.sources[sourceType];
      });

      return _.join(result, '、');
    },

    handleTableChange(pagination) {
      this.$emit('event-communication', {
        type: 'pagination',
        data: pagination
      });
    },

    handleClickViewDetails(id, order) {
      this.$emit('event-communication', {
        type: 'view-detail',
        data: {
          id,
          order
        }
      });
    }
  }
}
</script>

<style lang="less" scoped>
/deep/ .stem table {
    width: 100%;
    border-collapse: collapse;
    text-align: center;

    td {
      border: 1px solid #333;
    }

    th {
      border: 1px solid #333;
    }
  }

/deep/ .stem p {
  margin: 0;
}

/deep/ .stem img {
  max-width: 100%!important;
}

/deep/ .stem-fill-blank {
  padding-bottom: 2px;
  line-height: 20px;
  border-bottom: 1px solid #999;
  color: #aaa;
}
</style>

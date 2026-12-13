<template>
  <a-form-model
    ref="form"
    :model="form"
    layout="inline"
  >
    <a-form-model-item>
      <a-tooltip
        :title="sourceUnavailableTitle"
      >
        <span>
          <a-select
            show-search
            option-filter-prop="children"
            :filter-option="filterOption"
            :notFoundContent="'course.manage.wrong_question.search.no_data' | trans"
            style="width: 120px;"
            v-model="form.courseMediaType"
            @change="(value) => handleChange(value, 'source')"
          >
            <a-select-option value="default">{{ 'course.manage.wrong_question.search.source' | trans }}</a-select-option>

            <a-select-option
              v-for="item in conditions.source"
              :value="item"
              :key="item"
            >
              {{ item | sourceTitle }}
            </a-select-option>
          </a-select>
        </span>
      </a-tooltip>
    </a-form-model-item>

    <a-form-model-item>
      <a-tooltip
        :title="taskUnavailableTitle"
      >
        <span>
          <a-select
            show-search
            option-filter-prop="children"
            :filter-option="filterOption"
            :notFoundContent="'course.manage.wrong_question.search.no_data' | trans"
            style="width: 120px;"
            v-model="form.courseTaskId"
          >
            <a-select-option value="default">{{ 'course.manage.wrong_question.search.task_name' | trans }}</a-select-option>

            <a-select-option
              v-for="task in conditions.tasks"
              :value="task.id"
              :key="task.id"
            >
              {{ task.title }}
            </a-select-option>
          </a-select>
        </span>
      </a-tooltip>
    </a-form-model-item>

    <a-form-model-item>
      <a-select
        style="width: 120px;"
        v-model="form.wrongTimesSort"
      >
        <a-select-option value="default">
          {{ 'course.manage.wrong_question.search.wrong_times' | trans }}
        </a-select-option>
        <a-select-option value="DESC">
          {{ 'course.manage.wrong_question.search.desc' | trans }}
        </a-select-option>
        <a-select-option value="ASC">
          {{ 'course.manage.wrong_question.search.asc' | trans }}
        </a-select-option>
      </a-select>
    </a-form-model-item>

    <a-form-model-item>
      <a-select
        style="width: 120px;"
        v-model="form.itemType"
      >
        <a-select-option value="">{{ 'course.manage.wrong_question.search.type' | trans }}</a-select-option>

        <a-select-option
          v-for="(itemType, index) in itemTypes"
          :value="itemType.value"
          :key="index"
        >
          {{ itemType.name }}
        </a-select-option>
      </a-select>
    </a-form-model-item>

    <a-form-model-item>
      <a-input v-model="form.itemTitle" :placeholder="'course.manage.wrong_question.search.keyword_placeholder' | trans" allowClear>
      </a-input>
    </a-form-model-item>

    <a-form-model-item>
      <a-button type="primary" @click="onSearch">{{ 'course.manage.wrong_question.search.button' | trans }}</a-button>
    </a-form-model-item>
  </a-form-model>
</template>

<script>
import _ from "lodash";
import { WrongBookSourceManageCondition } from 'common/vue/service';

const sources = {
  testpaper: 'course.manage.wrong_question.search.source.testpaper',
  homework: 'course.manage.wrong_question.search.source.homework',
  exercise: 'course.manage.wrong_question.search.source.exercise'
};

export default {
  props: {
    targetId: 0,
    courseId: 0
  },
  created() {
    this.fetchWrongBookCondition();
  },
  data() {
    return {
      form: {
        courseMediaType: 'default',
        courseTaskId: 'default',
        wrongTimesSort: 'default',
        itemType: '',
        itemTitle: '',
      },
      conditions: {
        source: [],
        tasks: [],
      },
      conditionLoading: false,
      itemTypes: [
        {
          name: Translator.trans('course.manage.wrong_question.search.type.single_choice'),
          value: 'single_choice',
        },
        {
          name: Translator.trans('course.manage.wrong_question.search.type.choice'),
          value: 'choice',
        },
        {
          name: Translator.trans('course.manage.wrong_question.search.type.uncertain_choice'),
          value: 'uncertain_choice',
        },
        {
          name: Translator.trans('course.manage.wrong_question.search.type.determine'),
          value: 'determine',
        },
        {
          name: Translator.trans('course.manage.wrong_question.search.type.fill'),
          value: 'fill',
        },
        {
          name: Translator.trans('course.manage.wrong_question.search.type.material'),
          value: 'material',
        }
      ],
    }
  },
  filters: {
    sourceTitle(value) {
      return Translator.trans(sources[value]);
    }
  },
  computed: {
    sourceUnavailableTitle() {
      if (this.conditionLoading || this.conditions.source.length) {
        return '';
      }

      return Translator.trans('course.manage.wrong_question.search.source_unavailable');
    },
    taskUnavailableTitle() {
      if (this.conditionLoading || this.conditions.tasks.length) {
        return '';
      }

      return Translator.trans('course.manage.wrong_question.search.task_unavailable');
    }
  },
  methods: {
    onSearch() {
      this.$refs.form.validate(valid => {
        if (valid) {
          const params = {};
          _.forEach(_.keys(this.form), item => {
            const value = this.form[item];
            if (value !== 'default') {
              params[item] = value;
            }
          });
          this.$emit('on-search', params);
        }
      })
    },
    filterOption(input, option) {
      return (
        option.componentOptions.children[0].text.toLowerCase().indexOf(input.toLowerCase()) >= 0
      );
    },
    handleChange(value, type) {
      this.fetchWrongBookCondition(type);
    },
    async fetchWrongBookCondition(type) {
      const params = this.getParams(type);
      this.conditionLoading = true;

      try {
        const result = await WrongBookSourceManageCondition.get(params) || {};

        this.conditions = {
          source: type === 'source' ? this.conditions.source : (result.source || []),
          tasks: result.tasks || [],
        };
      } finally {
        this.conditionLoading = false;
      }
    },
    getParams(type) {
      const { courseMediaType } = this.form;
      const apiParams = {
        query: {
          targetType: 'course',
          targetId: this.targetId,
        },
        params: {
          courseId: this.courseId,
        }
      };

      const params = apiParams.params;

      if (type === 'plan') {
        _.assign(this.form, {
          courseMediaType: 'default',
          courseTaskId: 'default'
        });
      }

      if (type === 'source') {
        _.assign(this.form, {
          courseTaskId: 'default'
        });

        courseMediaType !== 'default' && (params.courseMediaType = courseMediaType);
      }

      return apiParams;
    },
  }
}
</script>

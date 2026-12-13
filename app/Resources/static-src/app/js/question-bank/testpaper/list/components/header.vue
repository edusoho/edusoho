<template>
  <div class="test-paper-list-header">
    <div class="testpaper-title-left">
      <div
        v-for="tab in tabList"
        :key="tab.code"
        :class="{ active: activeTab === tab.code }"
        @click="activeTab = tab.code"
      >
        <span>
          <img :src="tab.img" alt="" v-if="tab.img">
          {{ tab.name }}
        </span>
      </div>
    </div>
    <div class="testpaper-title-right">
      <button class="testpaper-title-right-create" @click="showCreatePaperModal">
        {{ $t('question.bank.paper.create') }}
      </button>
      <button v-if="activeTab === 'all'" class="testpaper-title-right-import" @click="showImportPaperModal">{{ $t('question.bank.paper.import.regular') }}</button>
    </div>

    <a-modal
      :width="492"
      class="create-test-paper-modal"
      v-model="modalVisible"
      :title="$t('question.bank.paper.modal.title')"
      :cancelText="$t('question.bank.paper.modal.cancel')"
      :okText="$t('question.bank.paper.modal.ok')"
      @ok="handleOk"
    >
      <div v-if="activeTab === 'all'" class="create-test-paper-modal-body">
        <div class="create-test-paper-modal-body-label">
          <span class="create-test-paper-modal-body-label-placeholder"></span>
          <span class="create-test-paper-modal-body-label-text">{{ $t('question.bank.paper.modal.select.type') }}</span>
        </div>
        <div class="create-test-paper-modal-body-list">
          <div
            v-for="type in typeList"
            :key="type.code"
            class="create-test-paper-modal-body-list-item"
            :class="{ active: chooseType === type.code }"
            @click="chooseType = type.code"
          >
            <div class="create-test-paper-modal-body-list-item-content">
              <div class="create-test-paper-modal-body-list-item-content-title">
                <img :src="type.img" alt=""
                     class="create-test-paper-modal-body-list-item-content-title-icon list-image"/>
                <img :src="type.activeImg" alt=""
                     class="create-test-paper-modal-body-list-item-content-title-icon list-active-image"/>
                <span class="create-test-paper-modal-body-list-item-content-title-text">{{ type.title }}</span>
              </div>
              <div class="create-test-paper-modal-body-list-item-content-description">{{ type.description }}</div>
            </div>
            <img
              src="/static-dist/app/img/question-bank/select-image.png"
              alt=""
              class="create-test-paper-modal-body-list-item-checked"
            />
          </div>
        </div>
      </div>
      <div v-else-if="activeTab === 'aiPersonality'" class="create-test-paper-modal-body flex-col">
        <img src="/static-dist/app/img/question-bank/create-ai-paper.png" alt=""/>
        <a-form :form="form" layout="horizontal">
          <div class="test-paper-save-form-item">
            <div class="test-paper-save-form-item-label">
              <span class="test-paper-save-form-item-label-required">*</span>
              <span class="test-paper-save-form-item-label-text">{{ $t('question.bank.paper.modal.name.label') }}</span>
            </div>
            <a-form-item>
              <a-input
                :placeholder="$t('question.bank.paper.modal.name.placeholder')"
                @change="handleChangeName"
                v-decorator="[
                  'testpaperName',
                  { initialValue: testpaperName, rules: [{ required: true, message: $t('question.bank.paper.modal.name.required') }] },
                ]"
                :maxLength="50"
              />
              <span class="max-num">{{ testpaperName ? testpaperName.length : 0 }}/50</span>
            </a-form-item>
          </div>
        </a-form>
      </div>
    </a-modal>
  </div>
</template>

<script>
import axios from 'axios';

export default {
  data() {
    return {
      tabList: [
        {
          name: window.Translator.trans('question.bank.paper.list'),
          code: 'all'
        },
        {
          name: window.Translator.trans('question.bank.paper.personality'),
          code: 'aiPersonality',
          img: '/static-dist/app/img/question-bank/testpaperAi.png',
        },
      ],
      activeTab: 'all',
      typeList: [
        {
          code: 'fixed-manual',
          img: '/static-dist/app/img/question-bank/fixed-image.png',
          activeImg:
            '/static-dist/app/img/question-bank/active-fixed-image.png',
          title: window.Translator.trans('question.bank.paper.type.fixed.manual'),
          description: window.Translator.trans('question.bank.paper.type.fixed.manual.desc'),
        },
        {
          code: 'fixed-auto',
          img: '/static-dist/app/img/question-bank/fixed-image.png',
          activeImg:
            '/static-dist/app/img/question-bank/active-fixed-image.png',
          title: window.Translator.trans('question.bank.paper.type.fixed.auto'),
          description: window.Translator.trans('question.bank.paper.type.fixed.auto.desc'),
        },
        {
          code: 'random',
          img: '/static-dist/app/img/question-bank/random-image.png',
          activeImg:
            '/static-dist/app/img/question-bank/active-random-image.png',
          title: window.Translator.trans('question.bank.paper.type.random.title'),
          description: window.Translator.trans('question.bank.paper.type.random.desc'),
        },
        {
          code: 'personal',
          img: '/static-dist/app/img/question-bank/ai-image.png',
          activeImg: '/static-dist/app/img/question-bank/active-ai-image.png',
          title: window.Translator.trans('question.bank.paper.type.personal.title'),
          description: window.Translator.trans('question.bank.paper.type.personal.desc'),
        },
      ],
      chooseType: 'fixed-manual',
      modalVisible: false,
      form: this.$form.createForm(this, {name: 'create-ai-paper'}),
      testpaperName: undefined,
    };
  },
  methods: {
    $t(key, params) {
      return window.Translator ? window.Translator.trans(key, params) : key;
    },
    showCreatePaperModal() {
      this.modalVisible = true;
    },
    showImportPaperModal() {
      axios.get(document.getElementById('importUrl').value).then(res => {
        $('#modal').modal('show').html(res.data);
      });
    },
    handleOk() {
      this.modalVisible = false;
      if (this.activeTab === 'all') {
        this.routeByChooseType();
      } else if (this.activeTab === 'aiPersonality') {
        this.$router.push({
          name: 'create',
          query: {type: 'aiPersonality', name: this.testpaperName}
        });
      }
    },
    routeByChooseType() {
      if (this.chooseType === 'fixed-manual') {
        window.location.href = document.getElementById('fixedTestPaperCreatePath').value;
      } else if (this.chooseType === 'fixed-auto') {
        window.location.href = document.getElementById('fixedAutoTestPaperCreatePath').value;
      } else if (this.chooseType === 'random') {
        this.$router.push({name: 'create'});
      } else {
        this.$router.push({name: 'create', query: {type: 'aiPersonality'}});
      }
    },
    handleChangeName(value) {
      this.testpaperName = value.target.value;
      this.form.setFieldsValue({
        testpaperName: value,
      });
    },
  },
  watch: {
    activeTab: function (val) {
      this.$emit('changeTab', val);
    }
  },
  mounted() {
    const type = this.$route.query.type;
    if (type === 'aiPersonality') {
      this.activeTab = 'aiPersonality';
    } else {
      this.activeTab = 'all';
    }
  }
}
</script>

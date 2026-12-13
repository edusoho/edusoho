<script setup>
import {ref, reactive, nextTick, onMounted, computed} from 'vue';
import {
  ExclamationCircleOutlined,
  CloseOutlined,
  LeftOutlined,
  EditOutlined,
} from '@ant-design/icons-vue';
import {message} from 'ant-design-vue';
import SmoothSignature from 'smooth-signature';
import {t} from './vue-lang';
import Api from '../../../api';
import {useI18n} from 'vue-i18n';
import AntConfigProvider from '../AntConfigProvider.vue';
import {goto} from '../../common';

const contractTemplate = ref();
const contract = ref();
const goodsKey = ref();

const signContractConfirmVisible = ref(false);
const signContractVisible = ref(false);
const contractDetailVisible = ref(false);
const signVisible = ref(false);

const courseId = ref();
const exerciseId = ref();
const moduleId = ref();
const contractId = ref();
const pathname = ref();
const sign = ref();
const targetTitle = ref();
const nickname = ref();

const formState = reactive({
  truename: '',
  IDNumber: '',
  phoneNumber: '',
  handSignature: '',
});
onMounted(async () => {
  goodsKey.value = document.querySelector('input[name="goods-key"]').value;
  if (goodsKey.value.includes('itemBankExercise')) {
    const path = window.location.pathname;
    const parts = path.split('/');
    exerciseId.value = parts[2];
    moduleId.value = parts[4];
    pathname.value = parts[5];
  } else {
    courseId.value = document.querySelector('input[name="course-id"]').value;
  }
  contractId.value = document.querySelector('input[name="contract-id"]').value;
  sign.value = document.querySelector('input[name="sign"]').value;
  targetTitle.value = document.querySelector('input[name="target-title"]').value;
  nickname.value = document.querySelector('input[name="nickname"]').value;
  contractTemplate.value = await Api.contract.getContractSignTemplate(contractId.value, goodsKey.value);
  signContractConfirmVisible.value = true;
  formState.truename = contractTemplate.value.signFields.find(item => item.field === 'truename')?.default;
  formState.IDNumber = contractTemplate.value.signFields.find(item => item.field === 'IDNumber')?.default;
  formState.phoneNumber = contractTemplate.value.signFields.find(item => item.field === 'phoneNumber')?.default;
});

const showContractDetailModal = () => {
  contractDetailVisible.value = true;
};

const toSignContract = async () => {
  contract.value = await Api.contract.get(contractId.value);
  signContractConfirmVisible.value = false;
  signContractVisible.value = true;
};

const toCoursePage = () => {
  if (sign.value === 'required') {
    if (goodsKey.value.includes('itemBankExercise')) {
      goto(`/my/item_bank_exercise/${exerciseId.value}/${pathname.value}/${moduleId.value}`);
    } else {
      goto(`/my/course/${courseId.value}`);
    }
  } else if (sign.value === 'optional') {
    signContractConfirmVisible.value = false;
    signContractVisible.value = false;
  }
};

const signature = ref();

const showSignModal = async () => {
  signVisible.value = true;
  signContractVisible.value = false;
  await nextTick();
  const canvas = document.getElementById('canvas');
  const canvasContainer = canvas.parentElement;
  signature.value = new SmoothSignature(canvas, {
    width: canvasContainer.clientWidth,
    height: canvasContainer.clientHeight,
  });
};

const closeSignModal = () => {
  signVisible.value = false;
  signContractVisible.value = true;
};

const submitSignature = () => {
  if (!signature.value.isEmpty()) {
    formState.handSignature = signature.value.getPNG();
    signVisible.value = false;
    signContractVisible.value = true;
    message.success(t('message.submitSuccessfully'));
  } else {
    message.error(t('message.enterHandwrittenSignature'));
  }
};

const clearSignature = () => {
  signature.value.clear();
};

const submitContract = async () => {
  const baseParams = {
    contractCode: contractTemplate.value.code,
    goodsKey: goodsKey.value,
    truename: formState.truename,
  };
  const optionalFields = {
    IDNumber: contract.value.sign.IDNumber === 1 ? formState.IDNumber : undefined,
    phoneNumber: contract.value.sign.phoneNumber === 1 ? formState.phoneNumber : undefined,
    handSignature: contract.value.sign.handSignature === 1 ? formState.handSignature : undefined,
  };
  const params = {...baseParams, ...Object.fromEntries(Object.entries(optionalFields).filter(([_, v]) => v !== undefined))};
  try {
    await Api.contract.sign(contractId.value, params);
    message.success(t('message.signedSuccessfully'));
  } catch (e) {

  } finally {
    signContractVisible.value = false;
  }
};

const isValidInfo = (str, regex) => {
  return regex.test(str);
}

const submitIsDisabled = () => {
  const {IDNumber, phoneNumber, handSignature} = contract.value.sign;
  const fieldsToCheck = [
    {key: 'truename', value: formState.truename, required: true, pattern: /^[\u4e00-\u9fa5a-zA-Z]+$/},
    {key: 'IDNumber', value: formState.IDNumber, required: IDNumber === 1, pattern: /^[1-9]\d{5}(19|20)\d{2}((0[1-9])|(10|11|12))(([0-2][1-9])|10|20|30|31)\d{3}[\dXx]$/},
    {key: 'phoneNumber', value: formState.phoneNumber, required: phoneNumber === 1, pattern: /^1\d{10}$/},
    {key: 'handSignature', value: formState.handSignature, required: handSignature === 1}
  ];

  return !fieldsToCheck.every(({key, value, required, pattern}) => {
    if (!required) return true;
    return value !== undefined && value !== '' && (!pattern || isValidInfo(value, pattern));
  });
};

const { locale } = useI18n();
const bgClass = computed(() => {
  return locale.value.startsWith('zh')
    ? "bg-[url('img/sign-contract/bg-01.svg')]"
    : "bg-[url('img/sign-contract/bg-02.svg')]";
});
</script>

<template>
  <AntConfigProvider>
    <!--    签署合同确认框-->
    <a-modal v-model:open="signContractConfirmVisible" :centered="true" :maskClosable="false" :closable=false
             :cancelText="t('btn.cancel')" :okText="t('btn.goToSign')" width="416px"
             wrapClassName="to-sign-contract-modal" :onCancel="toCoursePage" :onOk="toSignContract">
      <div class="flex">
        <ExclamationCircleOutlined class="mr-16 w-22 h-22 text-[#FAAD14]" style="font-size: 22px"/>
        <div class="flex flex-col">
          <div class="text-16 text-[#1E2226] font-medium mb-8">{{ t('modal.SignAnElectronicContract') }}</div>
          <div class="max-w-314 text-14 text-[#626973] font-normal">
            {{ `${t('modal.confirmContentPart01')}《${contractTemplate.name}》${t('modal.confirmContentPart02')}` }}
          </div>
        </div>
      </div>
    </a-modal>

    <!--  签署合同页面-->
    <a-modal v-model:open="signContractVisible" :centered="true" :maskClosable="false" :closable=false width="900px"
             wrapClassName="sign-contract-modal sign-contract-form-modal">
      <template #title>
        <div class="sign-contract-modal-title flex justify-between items-center px-24 py-16 border border-solid border-x-0 border-t-0 border-[#DCDEE0]">
          <div class="text-16 text-[#1E2226] font-medium">{{ t('modal.signContract') }}</div>
          <CloseOutlined class="h-16 w-16" @click="toCoursePage"/>
        </div>
      </template>
      <div class="sign-contract-layout p-24 flex">
        <div class="contract-preview flex flex-1 border border-solid border-[#DCDEE0] rounded-8 relative min-h-380 max-h-414">
          <div class="contract-preview-scroll flex flex-col overflow-auto overscroll-auto pt-20 w-425 rounded-8 px-32">
            <div v-html="contractTemplate.content" class="text-12 text-[#626973] font-normal leading-20 mb-32 contract-content"></div>
          </div>
          <div
            class="absolute bottom-0 z-10 flex justify-center items-center rounded-b-8 w-full py-16 border-t border-x-0 border-b-0 border-[#DCDEE0] border-solid hover:cursor-pointer bg-white"
            @click="showContractDetailModal">
            <img src="../../../img/sign-contract/icon-01.jpg" class="w-16 h-16 mr-10" alt="">
            <div class="text-[#3DCD7F] text-14 font-normal">{{ t('modal.viewContractDetails') }}</div>
          </div>
        </div>
        <div class="contract-sign-form flex flex-1">
          <a-form
            ref="form"
            :model="formState"
            name="basic"
            autocomplete="off"
            class="w-full"
          >
            <a-form-item
              :label="t('label.partyBName')"
              :validateTrigger="['blur']"
              :label-col="{ span: 8 }"
              :wrapper-col="{ span: 10 }"
              name="truename"
              :rules="[
              { required: true, message: t('validation.enterName') },
              { pattern: /^[\u4e00-\u9fa5a-zA-Z]+$/, message: t('validation.enterNumberOrChineseCharacters') }
            ]"
            >
              <a-input v-model:value="formState.truename" :placeholder="t('placeholder.pleaseEnter')"/>
            </a-form-item>
            <a-form-item
              :label="t('label.partyBiDNumber')"
              :validateTrigger="['blur']"
              :label-col="{ span: 8 }"
              :wrapper-col="{ span: 16 }"
              name="IDNumber"
              v-if="contract.sign.IDNumber === 1"
              :rules="[
              { required: true, message: t('validation.enterIDNumber') },
              { pattern: /^[1-9]\d{5}(19|20)\d{2}((0[1-9])|(10|11|12))(([0-2][1-9])|10|20|30|31)\d{3}[\dXx]$/, message: t('validation.IDNumberFormat') }
            ]"
            >
              <a-input v-model:value="formState.IDNumber" class="w-full" :placeholder="t('placeholder.pleaseEnter')"/>
            </a-form-item>
            <a-form-item
              :label="t('label.contactInformationOfPartyB')"
              :validateTrigger="['blur']"
              :label-col="{ span: 8 }"
              :wrapper-col="{ span: 12 }"
              name="phoneNumber"
              v-if="contract.sign.phoneNumber === 1"
              :rules="[
              { required: true, message: t('validation.enterContactInformation') },
              { pattern:  /^1\d{10}$/, message: t('validation.enterNumber') }
            ]"
            >
              <a-input v-model:value="formState.phoneNumber" :maxlength="11"
                       :placeholder="t('placeholder.pleaseEnter')"/>
            </a-form-item>
            <a-form-item
              :label="t('label.handwrittenSignature')"
              :label-col="{ span: 8 }"
              :wrapper-col="{ span: 12 }"
              name="handSignature"
              v-if="contract.sign.handSignature === 1"
              :rules="[
              { required: true, message: t('validation.enterHandwrittenSignature') },
            ]"
            >
              <div
                class="hand-signature-field border-[#DCDEE0] border-dashed border h-200 rounded-4 flex justify-center items-center mb-6 hover:cursor-pointer"
                @click="showSignModal">
                <div class="flex items-center" v-if="!formState.handSignature">
                  <EditOutlined class="h-16 mr-8"/>
                  <div class="text-[#1E2226] text-14 font-normal">{{ t('label.startSigning') }}</div>
                </div>
                <img v-if="formState.handSignature" class="w-160" :src="formState.handSignature" alt="">
                <div
                  class="hand-signature-mask absolute bg-black/40 rounded-4 justify-center items-center h-200 w-full flex opacity-0 hover:opacity-100"
                  v-if="formState.handSignature">
                  <div class="bg-white px-15 py-6 flex border h-fit border-solid border-[#DCDEE0] rounded-6">
                    <EditOutlined class="h-16 mr-8"/>
                    <div class="text-[#1E2226] text-14 font-normal">{{ t('label.reSign') }}</div>
                  </div>
                </div>
              </div>
              <div class="text-12 text-[#8A9099] font-normal">{{ t('tip.clickOnThisArea') }}</div>
            </a-form-item>

          </a-form>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-center px-24 py-20 border border-solid border-x-0 border-b-0 border-[#DCDEE0]">
          <a-button class="mr-8" @click="toCoursePage">{{ t('btn.close') }}</a-button>
          <a-button type="primary" @click="submitContract"
                    :disabled="submitIsDisabled()">
            {{ t('btn.confirmationSignature') }}
          </a-button>
        </div>
      </template>
    </a-modal>

    <!--  合同详情页面-->
    <a-modal v-model:open="contractDetailVisible" :maskClosable="false" width="100vw"
             wrapClassName="contract-detail-modal" :closable=false :footer="null">
      <template #title>
        <div class="px-20 py-16 flex items-center border border-solid border-x-0 border-t-0 border-[#DCDEE0]">
          <div class="hover:cursor-pointer flex items-center" @click="contractDetailVisible = false;">
            <LeftOutlined class="h-14 mr-8"/>
            <div class="text-14 text-[#1E2226] font-normal">{{ t('btn.return') }}</div>
          </div>
          <a-divider type="vertical" class="mx-16" style="border-color: #DCDEE0;"/>
          <div class="text-14 text-[#1E2226] font-normal mr-16">{{ t('label.contractParticular') }}</div>
        </div>
      </template>
      <div class="flex w-full justify-center">
        <div v-html="contractTemplate.content" class="contract-detail-content text-12 mt-24 text-[#626973] font-normal w-900 leading-20 contract-content"></div>
      </div>
    </a-modal>

    <!--合同签字-->
    <a-modal v-model:open="signVisible" :centered="true" :maskClosable="false" :closable=false
             :cancelText="t('btn.close')" :okText="t('btn.confirmationSignature')" width="572px"
             wrapClassName="sign-contract-modal sign-contract-signature-modal">
      <template #title>
        <div class="sign-contract-modal-title flex justify-between items-center px-24 py-16 border border-solid border-x-0 border-t-0 border-[#DCDEE0]">
          <div class="sign-contract-modal-title-text text-16 text-[#1E2226] font-medium">
            {{ `${targetTitle}-${nickname}-${t('modal.title.electronicContractSigning')}` }}
          </div>
          <CloseOutlined class="h-16 w-16" @click="closeSignModal"/>
        </div>
      </template>
      <div class="signature-modal-body p-24 flex flex-col">
        <div class="text-center text-14 text-[#37393D] font-normal mb-32">{{ t('tip.makeSure') }}</div>
        <div class="signature-canvas-container relative flex items-center justify-center border-[#DCDEE0] border bg-center bg-no-repeat border-dashed rounded-8 h-256 w-full mb-8" :class="bgClass">
          <canvas id="canvas" class="rounded-8"></canvas>
        </div>
      </div>
      <template #footer>
        <div class="py-20 flex justify-center border border-solid border-x-0 border-b-0 border-[#DCDEE0]">
          <a-button class="mr-8" @click="clearSignature">{{ t('btn.clear') }}</a-button>
          <a-button type="primary" @click="submitSignature">{{ t('btn.submit') }}</a-button>
        </div>
      </template>
    </a-modal>
  </AntConfigProvider>
</template>

<style lang="less">
.to-sign-contract-modal {
  .ant-modal-content {
    padding: 32px 32px 24px 32px;
    .ant-modal-body {
      padding: 0;
    }
    .ant-modal-footer {
      padding: 0;
      border: none;
    }
  }
}

.sign-contract-modal {
  .ant-modal-content {
    padding: 0;
  }
  .ant-modal-header {
    margin-bottom: 0;
    padding: 0;
    border: none;
  }
  .ant-modal-footer {
    margin-top: 0;
    padding: 0;
    border: none;
  }
  .ant-modal-body {
    padding: 0;
    .ant-form-item-label {
      .ant-form-item-required {
        color: #626973;
        font-size: 14px;
        font-weight: 400;
        margin-right: 10px;
        margin-bottom: 0;
      }
    }
  }
}

.contract-detail-modal {
  .ant-modal {
    height: 100vh;
    top: 0;
    padding-bottom: 0;
    max-width: 100%;
    .ant-modal-content {
      display: flex;
      flex-direction: column;
      height: 100%;
      padding: 0;
      border-radius: 0;
      top: 0;
      .ant-modal-body {
        width: 100%;
        background-color: white;
        padding-bottom: 120px;
      }
      .ant-modal-header {
        margin-bottom: 0;
        padding: 0;
        border: none;
      }
    }
  }
}

.contract-content {
  max-width: 100%;
  overflow-wrap: anywhere;

  img {
    max-width: 100% !important;
  }
}

.contract-preview {
  overflow: hidden;
}

.contract-preview-scroll {
  position: absolute;
  top: 0;
  right: 0;
  bottom: 53px;
  left: 0;
  width: 100%;
  min-height: 0;
}

@media (max-width: 991px) {
  .to-sign-contract-modal {
    .ant-modal {
      max-width: calc(100vw - 32px);
      margin: 0 auto;
    }

    .ant-modal-content {
      padding: 24px 20px 20px;
    }
  }

  .sign-contract-modal {
    .ant-modal {
      top: 0;
      margin: 8px auto;
      padding-bottom: 0;
    }

    .ant-modal-content {
      display: flex;
      flex-direction: column;
      max-height: calc(100vh - 16px);
      max-height: calc(100dvh - 16px);
      overflow: hidden;
    }

    .ant-modal-header,
    .ant-modal-footer {
      flex: none;
    }

    .ant-modal-body {
      flex: 1;
      min-height: 0;
      overflow-x: hidden;
      overflow-y: auto;
    }

    .sign-contract-modal-title {
      padding: 16px;
      gap: 16px;

      .sign-contract-modal-title-text {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }

      .anticon-close {
        flex: none;
      }
    }

    .ant-modal-footer > div {
      padding-bottom: calc(20px + env(safe-area-inset-bottom));
    }
  }

  .sign-contract-form-modal {
    .ant-modal {
      width: calc(100vw - 16px) !important;
      max-width: 900px;
    }

    .sign-contract-layout {
      flex-direction: column;
      gap: 20px;
      padding: 16px;
    }

    .contract-preview {
      flex: none;
      width: 100%;
      min-height: 320px;
      max-height: 320px;
    }

    .contract-preview-scroll {
      width: 100%;
      padding-right: 16px;
      padding-left: 16px;
    }

    .contract-sign-form {
      flex: none;
      width: 100%;
      padding-top: 4px;
    }

    .ant-form-item {
      margin-bottom: 24px;
    }

    .ant-form-item-with-help {
      margin-bottom: 0;
      padding-bottom: 16px;
    }

    .ant-form-item-row {
      display: block;
    }

    .ant-form-item-label,
    .ant-form-item-control {
      flex: 0 0 100%;
      max-width: 100%;
    }

    .ant-form-item-label {
      padding: 0 0 8px;
      line-height: 22px;
      text-align: left;
    }

    .ant-form-item-label > label {
      height: auto;
      min-height: 22px;
      line-height: 22px;
    }

    .ant-form-item-explain {
      padding-top: 6px;
      line-height: 20px;
    }

    .hand-signature-field {
      height: 160px;
    }

    .hand-signature-mask {
      height: 100%;
    }
  }

  .sign-contract-signature-modal {
    .ant-modal {
      width: calc(100vw - 16px) !important;
      max-width: 572px;
    }

    .signature-modal-body {
      padding: 20px 16px;
    }

    .signature-canvas-container {
      height: 200px;
    }
  }

  .contract-detail-modal {
    .ant-modal-body {
      flex: 1;
      min-height: 0;
      overflow-x: hidden;
      overflow-y: auto;
      padding-bottom: 32px !important;
    }

    .contract-detail-content {
      width: 100%;
      padding-right: 16px;
      padding-left: 16px;
    }
  }
}
</style>

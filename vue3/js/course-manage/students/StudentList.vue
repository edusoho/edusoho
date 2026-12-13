<template>
  <ant-config-provider>
    <div class="flex flex-col grow shrink-0 justify-start items-start self-stretch gap-20 bg-white min-h-800">
      <div class="flex w-full justify-between items-center">
        <span class="text-16 font-medium leading-24 text-black/[.88]">{{ trans('course.manage.students.title') }}</span>
        <div v-if="isNormalCourse && isEnableAddAndRemove && ['published', 'unpublished'].includes(courseStatus)"
             class="flex items-center gap-20">
          <button class="bulk-import-btn"
                  data-toggle="modal"
                  data-target="#modal"
                  data-backdrop="static"
                  data-keyboard="false"
                  :data-url="`/importer/course-member/index?courseId=${courseId}`"
          >
            <ImportOutlined class="w-16 text-[--primary-color]"/>
            <span>{{ trans('course.manage.students.bulk_import') }}</span>
          </button>
          <button class="add-students-btn"
                  data-toggle="modal"
                  data-target="#modal"
                  data-backdrop="static"
                  data-keyboard="false"
                  :data-url="`/course_set/${courseSetId}/manage/course/${courseId}/students/add`"
          >
            <UserAddOutlined class="w-16 text-white"/>
            <span>{{ trans('course.manage.students.add_student') }}</span>
          </button>
        </div>
      </div>
      <div class="flex flex-col w-full items-start gap-20">
        <div class="flex items-start gap-32 self-stretch border-0 border-b border-solid border-b-[#F0F2F5]">
          <div v-for="tab in tabs" class="flex px-0 py-12 justify-center items-center cursor-pointer"
               :class="tab.key === 'students' ? 'border-0 border-b-2 border-solid border-b-[--primary-color]' : ''">
            <span class="text-[#1E2226] text-14 font-normal leading-22"
                  :class="tab.key === 'students' ? 'text-[--primary-color] font-semibold' : ''" @click="goto(tab.link)">{{
                trans(tab.text)
              }}</span>
          </div>
        </div>
        <div class="flex flex-col items-start self-stretch gap-20">
          <div class="flex flex-col items-start self-stretch gap-20 p-20 rounded-6 bg-[#FAFAFA]">
            <div class="flex flex-wrap items-center gap-20 self-stretch">
              <a-input
                class="h-32 w-160 rounded-6 border border-solid border-[#E5E6EB]"
                :placeholder="trans('course.manage.students.search_placeholder')"
                v-model:value="formState.userKeyword"
              />
              <span class="shrink-0">
                {{ trans('course.manage.students.join_time') }}：<a-range-picker
                class="rounded-6 border border-solid border-[#DFE2E6]"
                @change="onDateChange"
                :value="formState.joinDate"
              />
              </span>
              <a-select
                allowClear
                :placeholder="trans('course.manage.students.join_channel')"
                :options="joinedChannelSelectOptions"
                v-model:value="formState.joinedChannel"
              />
              <a-select
                allowClear
                :placeholder="trans('course.manage.students.learn_deadline')"
                :options="learnDeadlineSelectOptions"
                v-model:value="formState.learnDeadline"
              />
              <a-select
                v-model:value="formState.memberStatus"
                :options="memberStatusOptions"
                :dropdown-match-select-width="false"
              />
            </div>
            <div class="flex items-center gap-20 self-stretch">
              <button
                class="flex py-0 px-15 justify-center items-center rounded-6 border border-solid border-[--primary-color] bg-white h-32"
                @click="pagination.current = 1; fetchStudents()">
                <span class="text-[--primary-color] text-14 font-normal leading-22">{{ trans('course.manage.students.search') }}</span>
              </button>
              <button
                class="flex py-0 px-15 justify-center items-center rounded-6 border border-solid border-[#E5E6EB] bg-white shadow-[0_2px_0_0_rgba(0, 0, 0, 0.02)] h-32"
                @click="resetForm">
                <span class="text-[#37393D] text-14 font-normal leading-22">{{ trans('course.manage.students.reset') }}</span>
              </button>
              <div v-if="exportBtnVisible" class="flex items-center gap-8 cursor-pointer" @click="onExport">
                <ExportOutlined class="text-16 text-[--primary-color]"/>
                <span class="text-[--primary-color] text-14 font-normal leading-22">{{ trans('course.manage.students.export_results') }}</span>
              </div>
            </div>
          </div>
          <div v-show="students.length > 0 && isNormalCourse" class="flex items-start gap-20">
            <button v-show="isEnableAddAndRemove" class="student-operate-button" @click="onBatchRemove">{{ trans('course.manage.students.batch_remove') }}
            </button>
            <button class="student-operate-button" @click="onBatchUpdateExpiryDate">{{ trans('course.manage.students.batch_update_expiry') }}</button>
            <button class="student-operate-button" @click="onUpdateAllExpiryDate">{{ trans('course.manage.students.update_all_expiry') }}</button>
          </div>
        </div>
        <div class="flex flex-col items-start gap-16 w-full">
          <a-table
            class="w-full"
            :columns="table.columns"
            :data-source="students"
            :row-key="student => student.user.id"
            :pagination="false"
            :loading="table.loading"
            :row-selection="{selectedRowKeys: table.rowSelection.selectedRowKeys, onChange: table.rowSelection.onChange, getCheckboxProps: record => ({disabled: record.memberStatus === 'exited'})}"
          >
            <template #headerCell="{ column }">
              <template v-if="column.key === 'joinTime'">
                <div class="flex items-center self-stretch gap-4 whitespace-nowrap">
                  {{ trans('course.manage.students.table.join_time_deadline') }}
                  <a-tooltip placement="top" :title="trans('course.manage.students.table.join_time_tooltip')">
                    <InfoCircleOutlined class="w-16 text-[#919399]"/>
                  </a-tooltip>
                </div>
              </template>
            </template>
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'user'">
                <div class="flex items-center gap-12 shrink-0">
                  <img :src="record.user.avatar.small" class="w-40 h-40 rounded-40 cursor-pointer" alt=""
                       @click="open(`/user/${record.user.uuid}`)">
                  <div class="flex flex-col">
                    <a-tooltip placement="top">
                      <template #title>{{ record.user.nickname }}</template>
                      <div @click="open(`/user/${record.user.uuid}`)"
                           class="w-fit max-w-100 truncate text-14 text-[#1D2129] cursor-pointer hover:text-[--primary-color]">
                        {{ record.user.nickname }}
                      </div>
                    </a-tooltip>
                    <span v-if="record.memberStatus === 'exited'" class="cd-tag cd-tag-red w-fit">{{ trans('student.learning_status.exited') }}</span>
                    <div class="w-100 truncate text-12 text-[#87898F]" v-if="record.remark">{{ record.remark }}</div>
                  </div>
                </div>
              </template>
              <template v-else-if="column.key === 'mobile'">
                <div class="flex flex-col">
                  <div class="flex">
                    <div class="flex gap-8 min-w-50">
                    <span class="text-[#37393D] text-14 font-normal leading-22">
                      {{ mobile(record.user.id, record.user.verifiedMobile) }}
                    </span>
                      <EyeOutlined v-if="record.user.encryptedMobile"
                                   v-show="openEyeVisible(record.user.id, record.user.verifiedMobile)"
                                   class="w-24 text-[#919399]"/>
                      <EyeInvisibleOutlined v-if="record.user.encryptedMobile"
                                            v-show="closeEyeVisible(record.user.id, record.user.verifiedMobile)"
                                            @click="showWholeMobile(record.user.id, record.user.encryptedMobile)"
                                            class="w-24 cursor-pointer text-[#919399]"/>
                    </div>
                  </div>
                  <div class="w-111 truncate text-12 text-[#87898F]">{{ record.joinedChannelText }}</div>
                </div>
              </template>
              <template v-else-if="column.key === 'joinTime'">
                <div class="flex flex-col">
                  <div>{{ record.createdTime ? formatDate(record.createdTime, 'YYYY-MM-DD HH:mm') : trans('student.learning_status.unknown') }}</div>
                  <div class="text-12 text-[#87898F]">
                    {{ record.deadline == null ? trans('student.learning_status.unknown') : record.deadline == 0 ? trans('course.manage.students.permanent_valid') : formatDate(record.deadline, 'YYYY-MM-DD HH:mm') }}
                  </div>
                  <div v-if="record.memberStatus === 'exited'" class="text-12 text-[#87898F]">
                    {{ trans('student.learning_status.exit_time') }}
                    {{ record.exitedAt ? formatDate(record.exitedAt, 'YYYY-MM-DD HH:mm') : trans('student.learning_status.unknown') }}
                  </div>
                </div>
              </template>
              <template v-else-if="column.key === 'learnProgress'">
                <div class="flex gap-8 items-center cursor-pointer" data-toggle="modal" data-target="#modal"
                     :data-url="`/course_set/${courseSetId}/manage/course/${courseId}/students/${record.user.id}/process`">
                  <div class="flex flex-col justify-center items-start h-16 w-100 p-2 rounded-99 bg-[#F5F5F5]">
                    <div class="h-12 rounded-99" :style="`width: ${record.learningProgressPercent}px;`"
                         style="background-image: linear-gradient(90deg, rgba(0, 194, 97, 0.4), rgb(0, 194, 97));"></div>
                  </div>
                  <div class="flex items-center gap-4">
                    <span class="text-[#37393D] hover:text-[--primary-color] text-14 font-normal leading-22">{{
                        record.learningProgressPercent
                      }}%</span>
                    <RightOutlined class="w-16 text-[#919399]"/>
                  </div>
                </div>
              </template>
              <template v-else-if="column.key === 'operation'">
                <div class="flex items-center gap-16">
                  <div v-if="record.memberStatus !== 'exited' && (isAdmin || isTeacher)"
                       class="text-[--primary-color] text-14 font-normal leading-22 cursor-pointer" data-toggle="modal"
                       data-target="#modal"
                       :data-url="`/course_set/${courseSetId}/manage/course/${courseId}/student/deadline?ids=${record.user.id}`">
                    {{ trans('course.manage.students.update_expiry') }}
                  </div>
                  <div v-else class="text-[#C0C0C2] text-14 font-normal leading-22 cursor-not-allowed">{{ trans('course.manage.students.update_expiry') }}</div>
                  <a-dropdown v-if="isNormalCourse" placement="bottomRight" trigger="['click']">
                    <span class="flex items-center cursor-pointer">
                      <EllipsisOutlined class="w-20 text-[--primary-color]"/>
                    </span>
                    <template #overlay>
                      <a-menu>
                        <a-menu-item v-if="isNormalCourse && record.user.canSendMessage" data-toggle="modal"
                                     data-target="#modal" :data-url="`/message/create/${record.user.id}`">
                          {{ trans('course.manage.students.send_message') }}
                        </a-menu-item>
                        <a-menu-item v-if="isAdmin" data-toggle="modal" data-target="#modal"
                                     :data-url="`/course_set/${courseSetId}/manage/course/${courseId}/students/${record.user.id}/show`">
                          {{ trans('course.manage.students.view_profile') }}
                        </a-menu-item>
                        <a-menu-item v-if="record.memberStatus !== 'exited'" data-toggle="modal" data-target="#modal"
                                     :data-url="`/course_set/${courseSetId}/manage/course/${courseId}/student/${record.user.id}/remark`">
                          {{ trans('course.manage.students.remark') }}
                        </a-menu-item>
                        <a-menu-item @click="followOrUnfollow(record.user.id)">
                          {{ followUsers[record.user.id] ? trans('course.manage.students.unfollow') : trans('course.manage.students.follow') }}
                        </a-menu-item>
                        <a-menu-item v-if="record.memberStatus !== 'exited'" @click="removeStudent(record.user.id)" :disabled="!isEnableAddAndRemove">
                          {{ trans('course.manage.students.remove') }}
                        </a-menu-item>
                      </a-menu>
                    </template>
                  </a-dropdown>
                </div>
              </template>
            </template>
          </a-table>
          <div class="flex justify-between items-center self-stretch pb-28 px-8 w-full">
            <div class="">
              <a-checkbox
                :indeterminate="table.rowSelection.selectedRowKeys.length > 0 && !table.isSelectAll"
                :checked="table.isSelectAll"
                :disabled="students.length === 0"
                @change="table.onSelectAllChange">
                <span class="text-[#37393D] text-14 font-normal leading-22">{{ trans('course.manage.students.select_all') }}</span>
              </a-checkbox>
              <span class="text-[#37393D] text-14 font-normal leading-22">{{ trans('course.manage.students.selected_count', {count: table.rowSelection.selectedRowKeys.length}) }}</span>
            </div>
            <a-pagination
              show-quick-jumper
              show-size-changer
              :show-total="pagination.showTotal"
              :total="pagination.total"
              v-model="pagination.current"
              :disabled="pagination.total === 0"
              @change="pagination.onChange"
            />
          </div>
        </div>
      </div>
    </div>
  </ant-config-provider>
</template>

<script setup>
import {computed, reactive, ref} from 'vue';
import {message} from 'ant-design-vue';
import AntConfigProvider from '../../components/AntConfigProvider';
import {trans, formatDate, getData, goto, open} from '../../common';
import Api from 'vue3/api';
import {
  ImportOutlined,
  UserAddOutlined,
  InfoCircleOutlined,
  EyeInvisibleOutlined,
  EyeOutlined,
  RightOutlined,
  EllipsisOutlined,
  ExportOutlined,
} from '@ant-design/icons-vue';

const courseId = getData('student-list-app', 'course-id');
const courseSetId = getData('student-list-app', 'course-set-id');
const courseStatus = getData('student-list-app', 'course-status');
const isNormalCourse = !!getData('student-list-app', 'is-normal-course');
const isEnableAddAndRemove = getData('student-list-app', 'enable-add-and-remove');
const isEnableExport = getData('student-list-app', 'enable-export');
const requireSmsVerification = getData('student-list-app', 'require-sms-verification');

const permissions = ref([]);
const fetchPermissions = async () => {
  permissions.value = await Api.me.getPermissions(['admin_v2', 'web']);
};
fetchPermissions();

const isAdmin = computed(() => {
  return permissions.value.includes('admin_v2');
});

const isTeacher = computed(() => {
  return permissions.value.includes('web');
});

const tabs = [
  {
    key: 'students',
    text: 'course.manage.students.tabs.students',
    link: `/course_set/${courseSetId}/manage/course/${courseId}/students`,
  },
  {
    key: 'joinRecords',
    text: 'course.manage.students.tabs.join_records',
    link: `/course_set/${courseSetId}/manage/course/${courseId}/join/records`,
  },
  {
    key: 'exitRecords',
    text: 'course.manage.students.tabs.exit_records',
    link: `/course_set/${courseSetId}/manage/course/${courseId}/exit/records`,
  },
];

const joinedChannelSelectOptions = [
  {
    value: 'buy_join',
    label: trans('course.manage.students.channel.buy_join'),
  },
  {
    value: 'free_join',
    label: trans('course.manage.students.channel.free_join'),
  },
  {
    value: 'vip_join',
    label: trans('course.manage.students.channel.vip_join'),
  },
  {
    value: 'import_join',
    label: trans('course.manage.students.channel.import_join'),
  },
];

const learnDeadlineSelectOptions = [
  {
    value: 'deadlineAfter',
    label: trans('course.manage.students.deadline.within'),
  },
  {
    value: 'deadlineBefore',
    label: trans('course.manage.students.deadline.expired'),
  },
];

const memberStatusOptions = ['all', 'active', 'exited'].map(value => ({value, label: trans('student.learning_status.' + value)}));
const defaultMemberStatus = 'active';

const formState = reactive({
  memberStatus: defaultMemberStatus,
  joinDate: undefined,
  joinDateGreaterThan: undefined,
  joinDateLessThan: undefined,
  joinedChannel: undefined,
  learnDeadline: undefined,
  userKeyword: undefined,
});

const resetForm = () => {
  formState.memberStatus = defaultMemberStatus;
  pagination.current = 1;
  formState.joinDate = undefined;
  formState.joinDateGreaterThan = undefined;
  formState.joinDateLessThan = undefined;
  formState.joinedChannel = undefined;
  formState.learnDeadline = undefined;
  formState.userKeyword = undefined;
  fetchStudents();
};

const onDateChange = (date, dateString) => {
  formState.joinDate = date;
  formState.joinDateGreaterThan = dateString[0] ? Date.parse(dateString[0] + ' 00:00:00') / 1000 : undefined;
  formState.joinDateLessThan = dateString[1] ? Date.parse(dateString[1] + ' 00:00:00') / 1000 + 86400 : undefined;
};

const table = {
  columns: [
    {
      key: 'user',
      title: trans('course.manage.students.table.student'),
    },
    {
      key: 'mobile',
      title: trans('course.manage.students.table.mobile_channel'),
    },
    {
      key: 'joinTime',
      title: trans('course.manage.students.table.join_time_deadline'),
    },
    {
      key: 'learnProgress',
      title: trans('course.manage.students.table.learn_progress'),
    },
    {
      key: 'operation',
      title: trans('course.manage.students.table.operation'),
    },
  ],
  loading: false,
  rowSelection: reactive({
    hideDefaultSelections: true,
    onChange: (selectedRowKeys) => {
      table.rowSelection.selectedRowKeys = selectedRowKeys;
      table.isSelectAll = selectedRowKeys.length > 0 && selectedRowKeys.length === students.value.filter(student => student.memberStatus !== 'exited').length;
    },
    selectedRowKeys: [],
  }),
  isSelectAll: false,
  onSelectAllChange: () => {
    table.isSelectAll = !table.isSelectAll;
    if (table.isSelectAll) {
      table.rowSelection.selectedRowKeys = students.value.filter(student => student.memberStatus !== 'exited').map(student => student.user.id);
    } else {
      table.rowSelection.selectedRowKeys = [];
    }
  },
};

const pagination = {
  current: 1,
  total: 0,
  pageSize: 10,
  showTotal: total => {
    return trans('question.bank.paper.pageTotal', {total});
  },
  onChange: (page, pageSize) => {
    pagination.current = page;
    pagination.pageSize = pageSize;
    fetchStudents();
  },
};

const followUsers = reactive({});

const students = ref([]);

function getFormParams() {
  const params = {
    startTimeGreaterThan: formState.joinDateGreaterThan,
    startTimeLessThan: formState.joinDateLessThan,
    joinedChannel: formState.joinedChannel,
    userKeyword: formState.userKeyword,
    memberStatus: formState.memberStatus,
  };
  if (formState.learnDeadline) {
    params[formState.learnDeadline] = Math.round(Date.now() / 1000);
  }
  return params;
}

const fetchStudents = async () => {
  table.loading = true;
  const params = getFormParams();
  params.role = 'student';
  params.offset = (pagination.current - 1) * pagination.pageSize;
  params.limit = pagination.pageSize;
  const resp = await Api.course.searchMember(courseId, params);
  students.value = resp.data;
  table.rowSelection.selectedRowKeys = [];
  table.isSelectAll = false;
  pagination.total = resp.paging.total;
  table.loading = false;

  const followStatus = await Api.me.getFollowStatus(students.value.map(student => student.user.id));
  students.value.forEach((student, index) => {
    followUsers[student.user.id] = ['friend', 'following'].includes(followStatus[index]);
  });
};

fetchStudents();

const wholeMobiles = reactive({});

const mobile = computed(() => {
  return (userId, maskMobile) => {
    if (wholeMobiles[userId]) {
      return wholeMobiles[userId];
    }

    return maskMobile ? maskMobile : '-';
  };
});

const openEyeVisible = computed(() => {
  return (userId, mobile) => {
    if (mobile.length === 0) {
      return false;
    }

    return !!wholeMobiles[userId];
  };
});

const closeEyeVisible = computed(() => {
  return (userId, mobile) => {
    if (mobile.length === 0) {
      return false;
    }

    return !wholeMobiles[userId];
  };
});

const exportBtnVisible = computed(() => {
  return isNormalCourse && isEnableExport;
});

const showWholeMobile = async (userId, encryptedMobile) => {
  const result = await Api.security.decryptMobile(encryptedMobile);
  wholeMobiles[userId] = result?.mobile;
};

const followOrUnfollow = async userId => {
  if (followUsers[userId]) {
    await Api.me.unfollow(userId);
    message.success(trans('course.manage.students.unfollow_success'));
  } else {
    await Api.me.follow(userId);
    message.success(trans('course.manage.students.follow_success'));
  }
  followUsers[userId] = !followUsers[userId];
};

let exporting = false;
let totalCount = 0;
const $modal = $('#modal');

const onExport = async () => {
  const params = getFormParams();
  params.courseSetId = courseSetId;
  params.courseId = courseId;
  params.name = name;
  const filterParams = Object.fromEntries(
    Object.entries(params).filter(([_, v]) => v !== undefined)
  );

  if (requireSmsVerification!=='off') {
    const verificationResponse = await fetch(`/secondary/verification?exportFileName=courseStudent&targetFormId=${courseId}&` + new URLSearchParams(filterParams));
    const html = await verificationResponse.text();
    $modal.html(html).modal('show');
    return;
    if (exporting) {
      return;
    }
  }
  exporting = true;
  const response = await Api.exportData.try('course-students', {
    ...getFormParams(),
    courseSetId,
    courseId,
  });
  if (response.success) {
    totalCount = response.counts.reduce((accumulator, currentValue) => accumulator + currentValue);
  } else {
    message.error(trans(response.message, response.parameters));
    return;
  }
  $modal.html($('#export-modal').html());
  $modal.modal({backdrop: 'static', keyboard: false});
  await exportData(0, '', '');

  exporting = false;
};

const exportData = async (start, fileName, name) => {
  const params = getFormParams();
  params.courseSetId = courseSetId;
  params.courseId = courseId;
  params.start = start;
  params.fileName = fileName;
  params.name = name;
  const response = await Api.exportData.pre('course-students', params);
  if (!response.success) {
    message.error(trans(response.message));
    return;
  }
  if (response.status === 'finish') {
    if (!response.csvName) {
      $modal.modal('hide');
      message.warning(trans('course.manage.students.export_error'));
    }
    goto(`/export/course-students?fileNames[]=${response.csvName}`);
    $modal.find('#progress-bar').width('100%').parent().removeClass('active');
    setTimeout(() => {
      message.success($modal.find('.modal-title').data('success'));
      $modal.modal('hide');
    }, 500);
  } else {
    const progress = response.start / totalCount * 100 + '%';
    $modal.find('#progress-bar').width(progress);
    await exportData(response.start, response.fileName, response.name);
  }
};

const onBatchUpdateExpiryDate = async () => {
  if (table.rowSelection.selectedRowKeys.length === 0) {
    message.error(trans('course.manage.student.add_expiry_day.select_tips'));
    return;
  }
  const response = await fetch(`/course_set/${courseSetId}/manage/course/${courseId}/student/deadline?` + new URLSearchParams({ids: table.rowSelection.selectedRowKeys}));
  const html = await response.text();
  $modal.html(html).modal('show');
};

const onUpdateAllExpiryDate = async () => {
  const response = await fetch(`/course_set/${courseSetId}/manage/course/${courseId}/student/deadline?all=1`);
  const html = await response.text();
  $modal.html(html).modal('show');
};

const onBatchRemove = async () => {
  if (table.rowSelection.selectedRowKeys.length === 0) {
    message.error(trans('course.manage.student.batch_remove.select_tips'));
    return;
  }
  if (!confirm(trans('course.manage.students_delete_hint'))) {
    return;
  }
  const result = await Api.courseSet.batchRemoveStudent(courseSetId, courseId, table.rowSelection.selectedRowKeys);
  if (result.success) {
    message.success(trans('member.delete_success_hint'));
    table.rowSelection.selectedRowKeys = [];
    await fetchStudents();
  } else {
    message.error(`${trans('member.delete_fail_hint')}:${result.message}`);
  }
};

const removeStudent = async userId => {
  if (!confirm(trans('course.manage.student_delete_hint'))) {
    return;
  }
  const result = await Api.courseSet.removeStudent(courseSetId, courseId, userId);
  if (result.success) {
    message.success(trans('member.delete_success_hint'));
    table.rowSelection.selectedRowKeys = table.rowSelection.selectedRowKeys.filter(key => key !== userId);
    await fetchStudents();
  } else {
    message.error(`${trans('member.delete_fail_hint')}:${result.message}`);
  }
};

</script>

<style lang="less">
.bulk-import-btn {
  display: flex;
  height: 32px;
  padding: 0 15px;
  justify-content: center;
  align-items: center;
  gap: 8px;
  border-radius: 6px;
  border: 1px solid var(--primary-color);
  background: #fff;

  span {
    color: var(--primary-color);
    font-size: 14px;
    font-style: normal;
    font-weight: 400;
    line-height: 22px;
  }
}

.add-students-btn {
  display: flex;
  height: 32px;
  padding: 0 15px;
  justify-content: center;
  align-items: center;
  gap: 8px;
  border-radius: 6px;
  border: 1px solid var(--primary-color);
  background: var(--primary-color);

  span {
    color: #FFF;
    font-size: 14px;
    font-style: normal;
    font-weight: 400;
    line-height: 22px;
  }
}

.student-operate-button {
  display: flex;
  height: 32px;
  padding: 0 15px;
  justify-content: center;
  align-items: center;
  border-radius: 6px;
  border: 1px solid #E5E6EB;
  background: #FFF;
  box-shadow: 0 2px 0 0 rgba(0, 0, 0, 0.02);

  color: #37393D;
  font-size: 14px;
  font-style: normal;
  font-weight: 400;
  line-height: 22px;
}
</style>

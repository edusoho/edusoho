import {ajaxClient, apiClient} from '../api-client';

export default {
  async search(params) {
    return apiClient.get('/classroom', {params});
  },
  async searchMember(classroomId, params) {
    return apiClient.get(`/classroom/${classroomId}/member`, {params});
  },
  async removeStudent(classroomId, userId) {
    return ajaxClient.post(`/classroom/${classroomId}/manage/student/${userId}/remove`);
  },
  async batchRemoveStudent(classroomId, studentIds) {
    return ajaxClient.post(`/classroom/${classroomId}/manage/student/remove`, new URLSearchParams({studentIds}));
  },
  async updateClassroom(classroomId, params) {
    return ajaxClient.post(`/classroom/${classroomId}/manage/set_info`, new URLSearchParams(params));
  },
  async exportStudent(classroomId, params) {
    return ajaxClient.get(`/classroom/${classroomId}/manage/student/export/student/datas`, {params});
  },
};
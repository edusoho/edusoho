import {ajaxClient, apiClient} from '../api-client';

export default {
  async updateCourseSet(courseSetId, courseId, params) {
    return ajaxClient.post(`/course_set/${courseSetId}/manage/course/${courseId}/info`, new URLSearchParams(params));
  },
  async removeStudent(courseSetId, courseId, userId) {
    return ajaxClient.post(`/course_set/${courseSetId}/manage/course/${courseId}/students/${userId}/remove`);
  },
  async batchRemoveStudent(courseSetId, courseId, studentIds) {
    return ajaxClient.post(`/course_set/${courseSetId}/manage/course/${courseId}/students/remove`, new URLSearchParams({studentIds}));
  },
  async search(params) {
    return apiClient.get('/course_set', {params});
  },
};
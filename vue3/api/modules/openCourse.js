import {apiClient} from '../api-client';
import {ajaxClient} from '../api-client';

export default {
  async search(params) {
    return apiClient.get('/open_course2', {params});
  },
  async get(courseId) {
    return apiClient.get(`/open_course/${courseId}`);
  },
  async addLesson(courseId, params) {
    return apiClient.post(`/open_course/${courseId}/lesson`, params);
  },
  async searchLesson(courseId) {
    return apiClient.get(`/open_course/${courseId}/lesson`);
  },
  async deleteLesson(courseId, lessonId) {
    return apiClient.delete(`/open_course/${courseId}/lesson/${lessonId}`);
  },
  async publishLesson(courseId, lessonId) {
    return apiClient.post(`/open_course/${courseId}/lesson/${lessonId}/publish`);
  },
  async unpublishLesson(courseId, lessonId) {
    return apiClient.delete(`/open_course/${courseId}/lesson/${lessonId}/publish`);
  },
  async getLesson(courseId, lessonId) {
    return apiClient.get(`/open_course/${courseId}/lesson/${lessonId}`);
  },
  async updateLesson(courseId, lessonId, params) {
    return apiClient.patch(`/open_course/${courseId}/lesson/${lessonId}`, params);
  },
  async searchComment(courseId, params) {
    return ajaxClient.get(`/open/course/${courseId}/comment`, {params})
  },
  async addLessonSort(courseId, params) {
    return apiClient.post(`/open_course/${courseId}/lesson_sort`, params);
  },
}
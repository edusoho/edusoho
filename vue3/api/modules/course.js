import {apiClient} from '../api-client';

export default {
  async search(params) {
    return apiClient.get('/course', {params});
  },
  async searchMember(courseId, params) {
    return apiClient.get(`/course/${courseId}/member`, {params});
  },
}
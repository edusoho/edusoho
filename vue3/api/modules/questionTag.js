import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/question_tag', params);
  },
  async search(params) {
    return apiClient.get('/question_tag', {params});
  },
  async update(id, params) {
    return apiClient.patch(`/question_tag/${id}`, params);
  },
  async remove(id) {
    return apiClient.delete(`/question_tag/${id}`);
  },
};
import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/question_tag_relation', params);
  },
  async searchTag(itemId) {
    return apiClient.get(`/question_tag_relation/${itemId}/tag`);
  },
}
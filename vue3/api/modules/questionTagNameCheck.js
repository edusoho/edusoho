import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/question_tag_name_check', params);
  },
}
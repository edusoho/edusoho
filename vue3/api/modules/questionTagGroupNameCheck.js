import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/question_tag_group_name_check', params);
  },
}
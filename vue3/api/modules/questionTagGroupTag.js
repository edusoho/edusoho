import {apiClient} from '../api-client';

export default {
  async search() {
    return apiClient.get('/question_tag_group_tag');
  },
}
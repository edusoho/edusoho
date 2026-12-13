import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/upload_file_category', params);
  },
};
import {apiClient} from '../api-client';

export default {
  async getCategories() {
    return apiClient.get('/article_categories');
  },
  async search(params) {
    return apiClient.get('/articles', {params});
  },
};
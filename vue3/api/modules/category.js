import {ajaxClient, apiClient} from '../api-client';

export default {
  async get(type) {
    return apiClient.get(`/category/${type}`);
  },
  async getChoices(type) {
      return ajaxClient.get(`/category/choices/${type}`);
  },
};
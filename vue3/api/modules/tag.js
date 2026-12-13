import {ajaxClient, apiClient} from '../api-client';

export default {
  async search() {
    return apiClient.get(`/tag`);
  },
  async searchMatchJsonp(params) {
    return ajaxClient.get('/tag/match_jsonp', {params});
  },
}
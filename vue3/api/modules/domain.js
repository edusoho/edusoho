import {apiClient} from '../api-client';

export default {
  async search() {
    return apiClient.get('/domains');
  },
  async addMatch(params) {
    return apiClient.post('/domain_match', params);
  },
}
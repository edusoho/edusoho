import {apiClient} from '../api-client';

export default {
  async get() {
    return apiClient.get('/itemBankCategory');
  },
}
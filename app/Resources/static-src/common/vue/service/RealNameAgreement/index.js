import { apiClient } from 'common/vue/service/api-client.js';

export const RealNameAgreement = {
  get() {
    return apiClient.get('/api/realNameAgreement');
  },
  update({ data }) {
    return apiClient.post('/api/realNameAgreement', data);
  }
};

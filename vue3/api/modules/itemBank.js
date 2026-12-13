import {apiClient} from '../api-client';

export default {
  async get(itemBankId) {
    return apiClient.get(`/item_bank_exercises/${itemBankId}`, );
  },
  async addAgent(exerciseId, params) {
    return apiClient.post(`/item_bank_exercise/${exerciseId}/agent`, params);
  },
}
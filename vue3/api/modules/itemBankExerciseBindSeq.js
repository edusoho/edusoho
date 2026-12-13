import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/itemBankExerciseBindSeq', params);
  },
}
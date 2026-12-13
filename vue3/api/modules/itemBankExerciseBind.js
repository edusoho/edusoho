import {apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/itemBankExerciseBind', params);
  },
  async search(params) {
    return apiClient.get('/itemBankExerciseBind', {params});
  },
  async remove(id) {
    return apiClient.delete(`/itemBankExerciseBind/${id}`);
  },
}
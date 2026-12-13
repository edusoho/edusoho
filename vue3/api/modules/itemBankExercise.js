import {ajaxClient, apiClient} from '../api-client';

export default {
  async search(params) {
    return apiClient.get('/itemBankExercise', {params});
  },
  async searchMember(exerciseId, params) {
    return apiClient.get(`/item_bank_exercise/${exerciseId}/member`, {params});
  },
  async removeStudent(exerciseId, userId) {
    return ajaxClient.post(`/item_bank_exercise/${exerciseId}/manage/student/${userId}/remove`);
  },
  async batchRemoveStudent(exerciseId, studentIds) {
    return ajaxClient.post(`/item_bank_exercise/${exerciseId}/manage/students/remove`, new URLSearchParams({studentIds}));
  },
}
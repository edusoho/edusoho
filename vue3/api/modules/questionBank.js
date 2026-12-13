import {apiClient} from '../api-client';

export default {
  async getDuplicativeMaterial(bank_id, categoryId = '') {
    return apiClient.get(`/question_bank/${bank_id}/duplicative_material?categoryId=${categoryId}`)
  },
}
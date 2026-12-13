import {ajaxClient, apiClient} from '../api-client';

export default {
  async add(params) {
    return apiClient.post('/file', params);
  },
  async addCrop(params) {
    return ajaxClient.post('/file/img/crop', params);
  },
  async getFileUsage(fileId, params) {
    return apiClient.get(`/upload_file/${fileId}/usage`, {params});
  },
  async searchUploadFile(params) {
    return apiClient.get('/upload_file', {params});
  },
  async replaceUploadFile(fileId, params) {
    return apiClient.post(`/upload_file/${fileId}/replace`, params);
  },
};

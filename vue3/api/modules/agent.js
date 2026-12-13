import {apiClient} from '../api-client';

export default {
  async getConfig(courseId) {
    return apiClient.get(`/agent_config/${courseId}`);
  },
  async addConfig(params) {
    return apiClient.post('/agent_config', params);
  },
  async updateConfig(courseId, params) {
    return apiClient.patch(`/agent_config/${courseId}`, params);
  },
  async searchStatus() {
    return apiClient.get(`/agent/status`);
  },
}
import {apiClient} from '../api-client';

export default {
  async get(name) {
    return apiClient.get(`/theme_configs/${name}`);
  },
  async update(name, params, preview = false) {
    return apiClient.patch(`/theme_configs/${name}`, params, {params: preview ? {preview: 1} : {}});
  },
}
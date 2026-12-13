import {apiClient} from '../api-client';

export default {
  getSetting() {
    return apiClient.get('/registration_setting');
  },
  updateSetting(params) {
    return apiClient.post('/registration_setting', params);
  },
  searchTypes() {
    return apiClient.get('/registration_types');
  },
  createType(params) {
    return apiClient.post('/registration_type', params);
  },
  getType(typeCode) {
    return apiClient.get(`/registration_type/${typeCode}`);
  },
  updateType(typeCode, params) {
    return apiClient.patch(`/registration_type/${typeCode}`, params);
  },
  deleteType(typeCode) {
    return apiClient.delete(`/registration_type/${typeCode}`);
  },
  sortTypes(typeCodes) {
    return apiClient.post('/registration_type_sort', {typeCodes});
  },
  searchProjects(params) {
    return apiClient.get('/registrations', {params});
  },
  createProject(params) {
    return apiClient.post('/registration', params);
  },
  getProject(id) {
    return apiClient.get(`/registration/${id}`);
  },
  updateProject(id, params) {
    return apiClient.patch(`/registration/${id}`, params);
  },
  searchUserFields() {
    return apiClient.get('/registration_user_fields');
  },
  deleteProject(id) {
    return apiClient.delete(`/registration/${id}`);
  },
  publishProject(id) {
    return apiClient.post(`/registration/${id}/publish`);
  },
  offlineProject(id) {
    return apiClient.post(`/registration/${id}/offline`);
  },
  searchRecords(params) {
    return apiClient.get('/registration_records', {params});
  },
  getRecord(recordNo) {
    return apiClient.get(`/registration_record/${encodeURIComponent(recordNo)}`);
  },
  createRecordExport(recordNos) {
    return apiClient.post('/registration_record_export', {recordNos});
  },
  getRecordExport(token) {
    return apiClient.get(`/registration_record_export/${encodeURIComponent(token)}`);
  },
};

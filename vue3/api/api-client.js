import axios from 'axios';
import {message} from 'ant-design-vue';
import { loginAgain } from 'common/ajaxError';

const apiClient = axios.create({
  baseURL: '/api',
  timeout: 15000,
});

const csrfToken = document.getElementsByTagName('meta')['csrf-token'];
if (csrfToken) {
  localStorage.setItem('csrf-token', csrfToken.content);
}

apiClient.interceptors.request.use(
  config => {
    config.headers['X-Requested-With'] = 'XMLHttpRequest';
    config.headers['X-CSRF-Token'] = localStorage.getItem('csrf-token');
    config.headers.Accept = 'application/vnd.edusoho.v2+json';

    return config;
  },
  error => {
    return Promise.reject(error);
  }
);

apiClient.interceptors.response.use(
  (response) => {
    return response.data;
  },
  (error) => {
    const response = error.response;
    if (response && response.status === 401) {
      loginAgain();

      return Promise.reject(error);
    }

    const apiError = response && response.data && response.data.error;
    const fallback = window.app && window.app.lang === 'en'
      ? 'Request failed. Please try again.'
      : '请求失败，请稍后重试';
    message.error(apiError && apiError.message ? apiError.message : fallback);

    return Promise.reject(error);
  }
);

const ajaxClient = axios.create({
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    'Content-Type': 'application/x-www-form-urlencoded',
    'X-CSRF-Token': csrfToken?.content,
  },
  timeout: 15000,
});

ajaxClient.interceptors.response.use(
  response => {
    return response.data;
  },
  error => {
    return Promise.reject(error);
  }
);

export { apiClient, ajaxClient };

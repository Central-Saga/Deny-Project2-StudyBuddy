import Axios from 'axios';
import { publicEnv } from '@/lib/env';

const axios = Axios.create({
  baseURL: publicEnv.NEXT_PUBLIC_API_URL,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
  withCredentials: true,
});

axios.interceptors.response.use(
  (response) => response,
  (error) => {
    if (typeof window === 'undefined') {
      return Promise.reject(error);
    }

    const endpoint = (error.config?.url || '')
      .split('?')[0]
      .replace(/\/+$/, '');

    const isAuthEndpoint = /\/(login|register)$/.test(endpoint);

    if (
      error.response?.status === 401 &&
      !isAuthEndpoint &&
      window.location.pathname !== '/login'
    ) {
      window.location.replace('/login');
    }

    return Promise.reject(error);
  }
);

export default axios;

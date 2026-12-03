// Cấu hình axios dùng chung để gọi backend.
import axios from 'axios'

export default axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  withCredentials: true,
  withXSRFToken: true,
  timeout: 10000,
  headers: { Accept: 'application/json' },
})

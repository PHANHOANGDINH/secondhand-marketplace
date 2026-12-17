// Gọi API báo cáo vi phạm.
import { read, mutate } from './domain.api'
export const createReport = async (data) => (await mutate('post', 'reports', data)).data
export const listReports = (admin, params) => read(admin ? 'admin/reports' : 'my-reports', params)
export const getReport = async (admin, id) =>
  (await read(`${admin ? 'admin/reports' : 'my-reports'}/${id}`)).data
export const updateReportStatus = async (id, data) =>
  (await mutate('patch', `admin/reports/${id}/status`, data)).data
// A report about a shop: the order, messages and history behind it, then a decision (dismiss or a sanction).
export const reportContext = async (id) => (await read(`admin/reports/${id}/context`)).data
export const decideReport = async (id, data) =>
  (await mutate('post', `admin/reports/${id}/decide`, data)).data

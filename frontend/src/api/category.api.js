// Gọi API danh mục.
import { read, mutate } from './domain.api'
export const listCategories = (params) => read('categories', params)
export const getCategory = async (slug) =>
  (await read(`categories/${encodeURIComponent(slug)}`)).data
export const listAdminCategories = (params) => read('admin/categories', params)
export const createCategory = async (data) => (await mutate('post', 'admin/categories', data)).data
export const updateCategory = async (id, data) =>
  (await mutate('patch', `admin/categories/${id}`, data)).data
export const deleteCategory = (id, reason) => mutate('delete', `admin/categories/${id}`, { reason })
/** Tên danh mục người bán đề xuất cho các món "Khác", gom theo tên. */
export const listCategorySuggestions = async () => (await read('admin/categories/suggestions')).data
/** Xếp các món "Khác" mang một tên đề xuất vào danh mục có sẵn (category_id) hoặc danh mục mới (name, parent_id). */
export const placeCategorySuggestion = async (data) =>
  (await mutate('post', 'admin/categories/suggestions/place', data)).data

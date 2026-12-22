// Gọi API nội dung trang web: đọc công khai và quản trị (/admin/content).
import { read, mutate } from './domain.api'

export const getPage = async (slug) => (await read(`content/pages/${slug}`)).data
export const getFaqs = async () => (await read('content/faqs')).data
export const getSite = async () => (await read('content/site')).data

const admin = (path) => `admin/content/${path}`
/** Danh sách của một mục: packages, pages, slides, announcements, faqs, assistant. */
export const listContent = async (section) => (await read(admin(section))).data
/** Thêm hoặc sửa một dòng. Sửa phải kèm phiên bản đang xem: máy chủ trả 409 nếu người khác vừa sửa. */
export async function saveContent(section, row, data) {
  const body = row ? { ...data, expected_updated_at: row.updated_at } : data
  return (await mutate(row ? 'patch' : 'post', admin(row ? `${section}/${row.id}` : section), body)).data
}
export const removeContent = (section, row) => mutate('delete', admin(`${section}/${row.id}`))
export const listRevisions = async (page) => (await read(admin(`pages/${page.id}/revisions`))).data
export const restoreRevision = async (page, revision) =>
  (
    await mutate('post', admin(`pages/${page.id}/restore`), {
      revision_id: Number(revision.id),
      expected_updated_at: page.updated_at,
    })
  ).data
export const switchNudge = async (type, enabled) =>
  (await mutate('patch', admin(`assistant/switches/${type}`), { is_enabled: enabled })).data


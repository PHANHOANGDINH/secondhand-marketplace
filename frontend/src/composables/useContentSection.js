// Trạng thái chung của một mục trong trang Quản lý nội dung: danh sách, form đang mở, lưu, xóa.
import { onMounted, ref } from 'vue'
import { listContent, removeContent, saveContent } from '../api/content.api'
import { useFeedback } from './useFeedback'
import { refreshSiteContent } from './useSiteContent'

/**
 * `section` là tên mục trên API. `blank` tạo dữ liệu form trống, `toForm` đổi một dòng thành dữ liệu form,
 * `toData` đổi form thành dữ liệu gửi đi.
 */
export function useContentSection(section, { blank = () => ({}), toForm = (row) => ({ ...row }), toData = (form) => form } = {}) {
  const rows = ref(null)
  const editing = ref(null) // null: closed, { row: null } a new one, { row } an existing one
  const form = ref(blank())
  const feedback = useFeedback()
  const fetchRows = async () => {
    rows.value = await listContent(section)
  }
  const load = () => feedback.run(fetchRows)
  function open(row = null) {
    feedback.clear()
    form.value = row ? toForm(row) : blank()
    editing.value = { row }
  }
  const close = () => {
    editing.value = null
  }
  async function save() {
    const saved = await feedback.run(async () => {
      await saveContent(section, editing.value.row, await toData(form.value))
      await fetchRows()
    }, 'Đã lưu. Nội dung mới hiển thị ngay.')
    if (saved) {
      close()
      refreshSiteContent()
    }
    return saved
  }
  async function remove(row) {
    await feedback.run(async () => {
      await removeContent(section, row)
      await fetchRows()
    }, 'Đã xóa.')
    if (editing.value?.row?.id === row.id) close()
    refreshSiteContent()
  }
  onMounted(load)
  return { ...feedback, rows, editing, form, load, open, close, save, remove }
}
/** Giờ trong ô chọn ngày giờ (giờ máy người dùng) và ngược lại. */
export function toLocalInput(value) {
  if (!value) return ''
  const at = new Date(value)
  return new Date(at.getTime() - at.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}
export const fromLocalInput = (value) => (value ? new Date(value).toISOString() : null)
/** Tình trạng hiển thị của banner hoặc thông báo lúc này. */
export function scheduleState(row, now = Date.now()) {
  if (!row.is_active) return { label: 'Đang tắt', tone: 'neutral' }
  if (row.starts_at && Date.parse(row.starts_at) > now) return { label: 'Chưa tới ngày', tone: 'warning' }
  if (row.ends_at && Date.parse(row.ends_at) <= now) return { label: 'Đã hết hạn', tone: 'neutral' }
  return { label: 'Đang hiển thị', tone: 'success' }
}

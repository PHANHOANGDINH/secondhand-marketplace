// Trạng thái đang xử lý, lỗi, thành công của biểu mẫu.
import { localizeValidationErrors } from '../utils/validationLabels'
import { ref } from 'vue'
import { domainError } from '../api/domain.api'
/** Tạo bộ trạng thái phản hồi cho một màn hình. */
export function useFeedback() {
  const busy = ref(false)
  const error = ref('')
  const errors = ref({})
  const success = ref('')
  /** Xóa thông báo cũ. */
  function clear() {
    error.value = ''
    errors.value = {}
    success.value = ''
  }
  /** Chạy một thao tác và tự ghi nhận kết quả. */
  async function run(action, message = '') {
    if (busy.value) return false
    busy.value = true
    clear()
    try {
      await action()
      success.value = message
      return true
    } catch (failure) {
      error.value = domainError(failure)
      errors.value = localizeValidationErrors(failure.response?.data?.errors)
      return false
    } finally {
      busy.value = false
    }
  }
  return { busy, error, errors, success, clear, run }
}

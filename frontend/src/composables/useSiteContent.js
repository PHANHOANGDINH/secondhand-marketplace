// Dòng thông báo và banner trang chủ do quản trị viên đặt (tải một lần khi mở trang web).
import { ref } from 'vue'
import { getSite } from '../api/content.api'

const site = ref({ announcement: null, banners: [] })
let loading = null
/** Nội dung chung của trang web; lỗi mạng thì coi như không có gì để hiện. */
export function useSiteContent() {
  loading ||= getSite()
    .then((data) => {
      site.value = { announcement: data?.announcement || null, banners: Array.isArray(data?.banners) ? data.banners : [] }
    })
    .catch(() => {})
  return site
}
/** Tải lại sau khi quản trị viên lưu. */
export function refreshSiteContent() {
  loading = null
  return useSiteContent()
}
/** Trang trong sàn mở bằng router, địa chỉ ngoài mở tab mới. */
export const linkProps = (link) =>
  /^\/(?!\/)/.test(link || '') ? { to: link } : { href: link, target: '_blank', rel: 'noopener' }

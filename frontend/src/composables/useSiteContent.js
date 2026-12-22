// Dòng thông báo, slide trang chủ và tình huống Passi do quản trị viên đặt (tải một lần khi mở trang web).
import { ref } from 'vue'
import { getSite } from '../api/content.api'

// passi: situations administrators made for Passi that are running now ({ id, page, delay_seconds, audience }).
const site = ref({ announcement: null, slides: [], passi: [] })
let loading = null
/** Nội dung chung của trang web; lỗi mạng thì coi như không có gì để hiện. */
export function useSiteContent() {
  loading ||= getSite()
    .then((data) => {
      site.value = {
        announcement: data?.announcement || null,
        slides: Array.isArray(data?.slides) ? data.slides : [],
        passi: Array.isArray(data?.passi) ? data.passi : [],
      }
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

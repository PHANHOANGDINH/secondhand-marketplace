// Tên tiếng Việt của từng loại lời chào, lời mời của Passi.
export const nudgeLabels = {
  greet_new: 'Chào khách lần đầu',
  greet_return: 'Chào người quay lại',
  greet_offers: 'Chào theo buổi, mời xem ưu đãi',
  greet_auctions: 'Chào, báo phiên đấu giá trong ngày',
  auction_spotlight: 'Giới thiệu một phiên đấu giá',
  product_spotlight: 'Mời món khác khi lời mời trước không được trả lời',
  product_dwell: 'Ở lâu trang sản phẩm',
  auction_upcoming: 'Món sắp lên đấu giá',
  search_empty: 'Tìm kiếm không có kết quả',
  cart_combine: 'Giỏ hàng: gộp đơn, mã giảm giá',
  price_hint: 'Người bán nhập giá',
  outbid: 'Bị trả giá cao hơn',
  price_drop: 'Món quan tâm giảm giá',
  low_stock: 'Món quan tâm sắp hết',
  new_in_category: 'Tin mới trong danh mục hay xem',
  cart_abandoned: 'Giỏ hàng bỏ quên',
  service_bump: 'Mời người bán đẩy tin ít người xem',
  auction_ending: 'Phiên quan tâm sắp kết thúc',
  auction_reminder: 'Nhắc trước giờ mở phiên',
  auction_opened: 'Nhắc lúc phiên mở',
  custom: 'Tình huống quản trị viên tạo',
}
// Sentence sets that are part of others.
const parts = {
  hello: 'Lời chào theo buổi',
  auction_line: 'Câu thêm vào lời chào: phiên đấu giá',
  price_note: 'Câu so giá trong gợi ý giá',
}
const variants = {
  alone: 'chưa có món tương tự mới',
  any: 'phiên bất kỳ',
  live: 'phiên đang diễn ra',
  upcoming: 'phiên sắp mở',
  cheaper: 'rẻ hơn giá trung bình',
  vouchers: 'có mã giảm giá',
  only_vouchers: 'chỉ có mã giảm giá',
  morning: 'buổi sáng',
  noon: 'buổi trưa',
  afternoon: 'buổi chiều',
  evening: 'buổi tối',
  high: 'giá cao hơn',
  low: 'giá thấp hơn',
  within: 'giá trong khoảng',
  sponsored: 'món là tin ưu tiên (người bán đã mua gói)',
}
/** Nhóm của một câu: "product_dwell.live" và "product_dwell#2" thuộc "product_dwell". */
export const templateGroup = (code) => code.split(/[.#]/)[0]
export const groupLabel = (group) => nudgeLabels[group] || parts[group] || 'Lời mời khác'
/** Tên một bộ câu trong nhóm. */
export function variantLabel(code) {
  const [set, extra] = code.split('#')
  const variant = set.split('.')[1]
  const label = variant ? `Khi ${variants[variant] || variant}` : 'Câu chung'
  return extra ? `${label} · câu thêm ${extra}` : label
}
/** Tên đầy đủ của một tình huống có sẵn, để chọn khi thêm câu. */
export const setLabel = (set) => `${groupLabel(templateGroup(set))}: ${variantLabel(set).toLowerCase()}`

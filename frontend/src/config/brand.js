// Tên thương hiệu và tiêu đề trang.
// Single source for the product name. A rebrand touches this file and components/ui/BrandLogo.vue only.
export const brand = {
  name: 'Passdi',
  slogan: 'Không dùng nữa? Passdi!',
  sellerArea: 'Kênh người bán',
  adminArea: 'Quản trị',
}
export const brandLine = `${brand.name} · ${brand.slogan}`
export const sellerBrand = `${brand.name} · ${brand.sellerArea}`
export const adminBrand = `${brand.name} · ${brand.adminArea}`

/**
 * Tiêu đề hiển thị trên tab trình duyệt.
 *
 * "<page> · Passdi"; without a page name, the brand line.
 */
export const pageTitle = (page) => (page ? `${page} · ${brand.name}` : brandLine)

// Document titles by route name.
export const pageNames = {
  home: '',
  products: 'Sản phẩm',
  product: 'Chi tiết sản phẩm',
  shops: 'Gian hàng',
  shop: 'Gian hàng',
  auctions: 'Sàn đấu giá',
  auction: 'Phiên đấu giá',
  'auction-checkout': 'Thanh toán phiên đấu giá',
  cart: 'Giỏ hàng',
  checkout: 'Thanh toán',
  orders: 'Đơn mua',
  order: 'Chi tiết đơn mua',
  'payment-result': 'Kết quả thanh toán',
  wishlist: 'Sản phẩm yêu thích',
  'my-vouchers': 'Kho voucher',
  'my-offers': 'Trả giá của tôi',
  passi: 'Hỏi Passi',
  notifications: 'Thông báo',
  reports: 'Báo cáo của tôi',
  login: 'Đăng nhập',
  register: 'Đăng ký',
  'forgot-password': 'Quên mật khẩu',
  'verify-email': 'Xác minh thư điện tử',
  'reset-password': 'Đặt lại mật khẩu',
  account: 'Tài khoản',
  'account-password': 'Đổi mật khẩu',
  profile: 'Hồ sơ',
  addresses: 'Địa chỉ',
  'seller-shop': 'Gian hàng của tôi',
  'seller-dashboard': 'Thống kê gian hàng',
  'seller-products': 'Sản phẩm của tôi',
  'seller-product-create': 'Đăng sản phẩm',
  'seller-product-edit': 'Sửa sản phẩm',
  'seller-inventory': 'Tồn kho',
  'seller-orders': 'Đơn bán',
  'seller-offers': 'Thỏa thuận giá',
  'seller-returns': 'Trả hàng',
  'seller-finance': 'Thu nhập',
  'seller-order': 'Chi tiết đơn bán',
  'seller-auctions': 'Phiên đấu giá của tôi',
  'seller-vouchers': 'Mã giảm giá của gian hàng',
  'seller-services': 'Dịch vụ của tôi',
  'seller-services-pro': 'Gian hàng Mall',
  'seller-services-report': 'Hiệu quả tin',
  'seller-services-history': 'Lịch sử mua dịch vụ',
  'my-ads': 'Quản lý tin',
  'static-help': 'Trợ giúp',
  'static-safety': 'An toàn mua bán',
  'static-contact': 'Liên hệ',
  'static-about': 'Giới thiệu',
  'static-terms': 'Quy chế hoạt động',
  'static-privacy': 'Chính sách bảo mật',
  'admin-vouchers': 'Mã giảm giá',
  'seller-auction': 'Phiên đấu giá của tôi',
  'admin-dashboard': 'Tổng quan quản trị',
  'admin-users': 'Người dùng',
  'admin-shops': 'Gian hàng',
  'admin-products': 'Tin đăng',
  'admin-categories': 'Quản lý danh mục',
  'admin-reviews': 'Duyệt đánh giá',
  'admin-orders': 'Tổng quan đơn hàng',
  'admin-returns': 'Trả hàng',
  'admin-finance': 'Doanh thu sàn',
  'admin-content': 'Quản lý nội dung',
  'admin-assistant': 'Lời mời của trợ lý',
  'admin-shop-appeals': 'Kháng nghị gian hàng',
  'admin-payments': 'Đối soát thanh toán',
  'admin-auctions': 'Giám sát đấu giá',
  'admin-reports': 'Báo cáo vi phạm',
  forbidden: 'Không có quyền truy cập',
  'not-found': 'Không tìm thấy trang',
}

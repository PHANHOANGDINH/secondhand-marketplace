<!-- Danh sách thông báo. -->
<script setup>
import { formatPrice } from '../../composables/productPresentation'
defineProps({ rows: { type: Array, required: true }, busy: Boolean })
defineEmits(['open', 'read'])
const dateLabel = (value) =>
  new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' })
// The link text under each notification; auction notices without their own entry open the auction.
const ACTION_LABELS = {
  REPORT_RESULT: 'Xem báo cáo',
  PRODUCT_HIDDEN: 'Xem tin đăng',
  OUTBID: 'Ra giá lại',
  AUCTION_WON: 'Hoàn tất mua hàng',
  WINNER_CHECKOUT_EXPIRING: 'Hoàn tất mua hàng',
  AUCTION_ORDER_CREATED: 'Xem đơn hàng',
  ORDER_PLACED: 'Xem đơn hàng',
  ORDER_PAID: 'Xem đơn hàng',
  ORDER_STATUS_CHANGED: 'Xem đơn hàng',
  RETURN_UPDATED: 'Xem đơn hàng',
  AUCTION_CHECKOUT_UNAVAILABLE: 'Xem các phiên khác',
  AUCTION_OPENED: 'Vào đặt giá',
  OFFER_UPDATED: 'Xem thỏa thuận giá',
  LEDGER_PAYMENT: 'Xem tài chính',
  PRODUCT_CATEGORY_PLACED: 'Xem sản phẩm',
  DEPOSIT_RELEASED: 'Xem tài chính',
  SERVICE_ACTIVATED: 'Xem dịch vụ',
  SERVICE_ENDED: 'Xem dịch vụ',
  SERVICE_REFUND_STARTED: 'Xem dịch vụ',
  SERVICE_REFUNDED: 'Xem dịch vụ',
  SHOP_CLOSED: 'Xem tài chính',
  SHOP_REOPENED: 'Xem tài chính',
  VOUCHER_AWARDED: 'Xem mã giảm giá',
  SHOP_APPEAL_RESULT: 'Xem gian hàng',
  SHOP_SANCTIONED: 'Xem chế tài',
  SHOP_SANCTION_LIFTED: 'Xem gian hàng',
  SHOP_REPORT_DISMISSED: 'Xem gian hàng',
  ADMIN_REPORT: 'Xử lý báo cáo',
  ADMIN_PRODUCT_REVIEW: 'Xem xét tin đăng',
  ADMIN_SHOP_APPEAL: 'Xét kháng nghị',
  // Older notices: returns are now settled between buyer and seller, administrators only look.
  ADMIN_RETURN_DISPUTE: 'Xem trả hàng',
  ADMIN_PAYMENT_RECONCILE: 'Đối soát ngay',
}
const actionLabel = (type) => ACTION_LABELS[type] || 'Xem phiên'
</script>
<template>
  <TransitionGroup tag="ul" name="motion-list" class="notification-list">
    <li
      v-for="row in rows"
      :key="row.id"
      :class="{ 'is-unread': !row.read_at }"
      :data-notification-id="row.id"
    >
      <button type="button" class="notification-open" :disabled="busy" @click="$emit('open', row)">
        <span v-if="!row.read_at" class="notification-dot"
          ><span class="visually-hidden">Chưa đọc</span></span
        >
        <span
          ><strong>{{ row.message }}</strong
          ><small v-if="row.winning_amount">Giá thắng: {{ formatPrice(row.winning_amount) }}</small
          ><time :datetime="row.created_at">{{ dateLabel(row.created_at) }}</time
          ><span class="notification-action">{{ actionLabel(row.type) }} →</span></span
        >
      </button>
      <button
        v-if="!row.read_at"
        type="button"
        class="btn btn-sm btn-outline-secondary notification-read"
        :disabled="busy"
        :aria-label="`Đánh dấu đã đọc: ${row.product_name || row.message}`"
        @click="$emit('read', row)"
      >
        Đã đọc
      </button>
    </li>
  </TransitionGroup>
</template>

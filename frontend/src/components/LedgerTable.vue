<!-- Bảng sổ công nợ. -->
<script setup>
import { computed } from 'vue'
import { formatPrice, formatSignedPrice, subtractPrice } from '../composables/productPresentation'

// Ledger rows: settled orders and transfers between the platform and the shop. For an administrator (admin) an order
// row has no revenue. Selling is free; rows from before keep the platform fee they were charged ("Phí sàn cũ"), and the
// column shows only when such a row is listed.
const props = defineProps({
  entries: { type: Array, default: () => [] },
  seller: Boolean,
  admin: Boolean,
})
const hadFee = computed(() => props.entries.some((row) => Number(row.commission) > 0))
// Transfers and deposit movements, in words.
function movement(row) {
  if (row.type === 'DEPOSIT') return 'Trả lại ký quỹ (sàn bỏ ký quỹ)'
  if (Number(row.amount) > 0) return 'Phí sàn cũ trừ vào ký quỹ'
  if (row.reference?.startsWith('BU-KQ-')) return 'Chuyển vào ký quỹ (cách tính cũ)'
  return 'Sàn chuyển tiền cho gian hàng'
}
const day = (value) => new Date(value).toLocaleDateString('vi-VN')
</script>
<template>
  <div class="table-responsive">
    <table class="table align-middle ledger-table">
      <thead>
        <tr>
          <th scope="col">Ngày</th>
          <th scope="col">Nội dung</th>
          <th v-if="!admin" scope="col" class="text-end">Doanh thu</th>
          <th v-if="hadFee" scope="col" class="text-end">Phí sàn cũ</th>
          <th scope="col" class="text-end">{{ admin ? 'Chuyển khoản' : 'Số dư thay đổi' }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in entries" :key="row.id" :data-ledger="row.id">
          <td>{{ day(row.created_at) }}</td>
          <td>
            <template v-if="row.type === 'ORDER'">
              Đơn
              <RouterLink
                v-if="seller && row.shop_order_id"
                :to="`/seller/orders/${row.shop_order_id}`"
                >{{ row.order_code }}</RouterLink
              >
              <template v-else>{{ row.order_code }}</template>
              <small class="d-block text-secondary"
                >{{
                  row.payment_method === 'ZALOPAY'
                    ? 'ZaloPay (sàn giữ tiền)'
                    : 'COD (gian hàng giữ tiền)'
                }}
                <template v-if="Number(row.refunds) > 0">
                  · đã hoàn {{ formatPrice(row.refunds) }}</template
                >
                <template v-if="Number(row.platform_subsidy) > 0">
                  · sàn bù mã {{ formatPrice(row.platform_subsidy) }}</template
                ></small
              >
            </template>
            <template v-else>
              {{ movement(row) }}
              <small class="d-block text-secondary"
                >Mã {{ row.reference }}<template v-if="row.note"> · {{ row.note }}</template></small
              >
            </template>
          </td>
          <td v-if="!admin" class="text-end">
            {{ row.type === 'ORDER' ? formatPrice(subtractPrice(row.gross, row.refunds)) : '' }}
          </td>
          <td
            v-if="hadFee"
            class="text-end"
            :data-ledger-fee="row.type === 'ORDER' ? '' : undefined"
          >
            {{ Number(row.commission) > 0 ? '−' + formatPrice(row.commission) : '' }}
          </td>
          <td v-if="admin && row.type === 'ORDER'" class="text-end"></td>
          <td
            v-else
            class="text-end"
            :class="Number(row.amount) >= 0 ? 'text-success' : 'text-danger'"
            data-ledger-amount
          >
            {{ formatSignedPrice(row.amount) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
<style scoped>
.ledger-table td,
.ledger-table th {
  white-space: nowrap;
}
.ledger-table td:nth-child(2) {
  white-space: normal;
  min-width: 220px;
}
</style>

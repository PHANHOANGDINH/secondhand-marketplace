<!-- Bảng sổ công nợ. -->
<script setup>
import { formatPrice, formatSignedPrice, subtractPrice } from '../composables/productPresentation'

// Ledger rows: settled orders (revenue, commission) and payments between the platform and the shop.
defineProps({ entries: { type: Array, default: () => [] }, seller: Boolean })
const day = (value) => new Date(value).toLocaleDateString('vi-VN')
</script>
<template>
  <div class="table-responsive">
    <table class="table align-middle ledger-table">
      <thead>
        <tr>
          <th scope="col">Ngày</th>
          <th scope="col">Nội dung</th>
          <th scope="col" class="text-end">Doanh thu</th>
          <th scope="col" class="text-end">Phí sàn</th>
          <th scope="col" class="text-end">Số dư thay đổi</th>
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
              {{
                Number(row.amount) < 0
                  ? 'Sàn chuyển tiền cho gian hàng'
                  : 'Gian hàng thanh toán phí sàn'
              }}
              <small class="d-block text-secondary"
                >Mã {{ row.reference }}<template v-if="row.note"> · {{ row.note }}</template></small
              >
            </template>
          </td>
          <td class="text-end">
            {{ row.type === 'ORDER' ? formatPrice(subtractPrice(row.gross, row.refunds)) : '' }}
          </td>
          <td class="text-end">
            {{ row.type === 'ORDER' ? '−' + formatPrice(row.commission) : '' }}
          </td>
          <td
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

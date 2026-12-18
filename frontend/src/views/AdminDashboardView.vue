<!-- Quản trị: tổng quan. -->
<script setup>
import { getRoleLabel } from '../utils/labels'
import AppIcon from '../components/ui/AppIcon.vue'
import LteCard from '../components/lte/LteCard.vue'
import LteContentHeader from '../components/lte/LteContentHeader.vue'
import LteInfoBox from '../components/lte/LteInfoBox.vue'
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadingState from '../components/ui/LoadingState.vue'
import { computed, onMounted, ref } from 'vue'
import { getAdminDashboard } from '../api/admin.api'
import { useAuthStore } from '../stores/auth'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import { orderStatuses } from '../composables/orderPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import RevenueChart from '../components/RevenueChart.vue'
const auth = useAuthStore(),
  data = ref(null)
const { busy, error, run } = useFeedback()
// Totals on top, each with the list it opens.
const totals = [
  ['total_users', 'Tổng người dùng', 'users', 'primary', '/admin/users'],
  ['total_shops', 'Tổng gian hàng', 'store', 'success', '/admin/shops'],
  ['total_products', 'Tổng sản phẩm', 'box', 'warning', '/admin/products'],
  ['total_orders', 'Tổng đơn mua', 'receipt', 'danger', '/admin/orders'],
]
// Part of each total, drawn as a bar against it.
const shares = [
  ['active_users', 'Người dùng hoạt động', 'total_users', 'primary'],
  ['active_shops', 'Gian hàng hoạt động', 'total_shops', 'success'],
  ['active_products', 'Sản phẩm đang hoạt động', 'total_products', 'warning'],
  ['completed_orders', 'Đơn hoàn tất toàn bộ', 'total_orders', 'success'],
  ['cancelled_orders', 'Đơn hủy toàn bộ', 'total_orders', 'danger'],
]
const reviews = [
  ['pending_products', 'Tin cần xem xét', 'eye', '/admin/products?status=PENDING'],
  ['pending_shops', 'Gian hàng chờ duyệt (cũ)', 'store', '/admin/shops?status=PENDING'],
]
const share = (part, whole) => (Number(whole) ? (Number(part) / Number(whole)) * 100 : 0)
const revenueSeries = computed(() =>
  (data.value?.platform_fee_by_month ?? []).map((row) => {
    const [year, month] = row.period.split('-')
    return { ...row, period: `T${Number(month)}/${year}` }
  }),
)
const hasRecentRevenue = computed(() => revenueSeries.value.some((row) => row.completed_orders > 0))
const load = () =>
  run(async () => {
    data.value = null
    if (!auth.isAdmin) return
    const actor = auth.user.id
    const result = await getAdminDashboard()
    if (auth.isAdmin && auth.user.id === actor) data.value = result
  })
onMounted(load)
</script>
<template>
  <section v-if="auth.isAdmin" class="admin-dash">
    <LteContentHeader title="Tổng quan quản trị" :crumbs="['Quản trị', 'Tổng quan']">
      <template #meta
        >Số liệu toàn thời gian về người dùng, gian hàng và hoạt động mua bán.</template
      >
      <button class="btn btn-outline-primary btn-sm" :disabled="busy" @click="load">Tải lại</button>
    </LteContentHeader>
    <DomainFeedback :error="error" /><LoadingState
      layout="summary"
      v-if="busy"
      label="Đang tải tổng quan quản trị…"
    />
    <template v-if="data">
      <div class="lte-row">
        <LteSmallBox
          v-for="[field, label, icon, tone, to] in totals"
          :key="field"
          :value="data[field]"
          :format="String"
          :label="label"
          :icon="icon"
          :tone="tone"
          :to="to"
          more="Mở danh sách"
          :value-attrs="{ 'data-metric': field }"
        />
      </div>
      <div class="lte-grid">
        <div class="lte-stack">
          <LteCard
            title="Phí sàn thu được"
            subtitle="Theo tháng ghi nhận phí, 6 tháng gần nhất (giờ Việt Nam)"
            class="admin-revenue"
          >
            <p class="admin-revenue-total">
              <strong data-platform-fee>{{ formatPrice(data.platform_fee) }}</strong>
              <span>toàn thời gian</span>
            </p>
            <p v-if="!hasRecentRevenue" class="alert alert-info" data-no-recent-revenue>
              Chưa có phí sàn nào trong 6 tháng gần nhất.
            </p>
            <RevenueChart
              :series="revenueSeries"
              amount-label="Phí sàn"
              count-label="Đơn đã tính phí"
              chart-label="Biểu đồ phí sàn theo tháng"
            />
            <template #footer>
              <p class="admin-note">
                Phí sàn tính trên các đơn đã qua hạn trả hàng. Doanh thu hàng hóa thuộc về từng gian
                hàng nên không hiển thị cho quản trị viên.
              </p>
              <RouterLink to="/admin/finance" class="lte-footer-link"
                >Xem Doanh thu sàn <AppIcon name="arrow-right" :size="14"
              /></RouterLink>
            </template>
          </LteCard>
          <LteCard title="5 đơn mới nhất" tone="dark" flush>
            <EmptyState
              v-if="!data.recent_orders.length"
              title="Chưa có đơn hàng."
              description="Các đơn mua gần đây sẽ xuất hiện tại đây."
            />
            <table v-else class="lte-table">
              <thead>
                <tr>
                  <th scope="col">Mã đơn</th>
                  <th scope="col" class="lte-hide-sm">Người mua</th>
                  <th scope="col" class="is-end">Tổng tiền</th>
                  <th scope="col">Trạng thái</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="order in data.recent_orders" :key="order.id" data-recent-order>
                  <td>
                    <RouterLink
                      :to="{ path: '/admin/orders', query: { order: order.id } }"
                      class="admin-order-code"
                      >{{ order.order_code }}</RouterLink
                    >
                  </td>
                  <td class="lte-hide-sm">{{ order.buyer.name }}</td>
                  <td class="is-end lte-money">{{ formatPrice(order.total_amount) }}</td>
                  <td>
                    <StatusBadge
                      :status="order.overall_status"
                      :label="orderStatuses[order.overall_status]"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
            <template #footer>
              <RouterLink to="/admin/orders" class="lte-footer-link"
                >Xem tất cả đơn <AppIcon name="arrow-right" :size="14"
              /></RouterLink>
            </template>
          </LteCard>
        </div>
        <div class="lte-stack">
          <div class="admin-reviews">
            <LteInfoBox
              v-for="[field, label, icon, to] in reviews"
              :key="field"
              :to="to"
              :label="label"
              :value="data[field]"
              :icon="icon"
              :tone="data[field] ? 'warning' : 'muted'"
              :value-attrs="{ 'data-metric': field }"
            />
          </div>
          <LteCard
            title="Tình trạng hoạt động"
            subtitle="Phần đang hoạt động trên tổng"
            tone="success"
          >
            <ul class="admin-shares">
              <li
                v-for="[field, label, whole, tone] in shares"
                :key="field"
                class="lte-progress-group"
                :class="`lte-tone-${tone}`"
              >
                <span class="lte-progress-head">
                  <span>{{ label }}</span>
                  <span
                    ><strong :data-metric="field">{{ data[field] }}</strong
                    >/{{ data[whole] }}</span
                  >
                </span>
                <span class="lte-progress" aria-hidden="true"
                  ><span :style="{ width: `${share(data[field], data[whole])}%` }"></span
                ></span>
              </li>
            </ul>
            <template #footer>
              <p class="admin-note">
                Người dùng, gian hàng và sản phẩm không gồm bản ghi đã xóa. Đơn hàng giữ toàn bộ
                lịch sử.
              </p>
            </template>
          </LteCard>
          <LteCard title="5 người dùng mới nhất" tone="primary" flush>
            <EmptyState v-if="!data.recent_users.length" title="Chưa có người dùng." />
            <ul v-else class="admin-users">
              <li v-for="user in data.recent_users" :key="user.id" data-recent-user>
                <span class="admin-avatar" aria-hidden="true">{{
                  (user.name || '?').trim().charAt(0).toUpperCase()
                }}</span>
                <span class="admin-user-text">
                  <strong>{{ user.name }}</strong>
                  <small>{{ getRoleLabel(user.role) }}</small>
                </span>
                <StatusBadge :status="user.status" />
              </li>
            </ul>
            <template #footer>
              <RouterLink to="/admin/users" class="lte-footer-link"
                >Xem tất cả người dùng <AppIcon name="arrow-right" :size="14"
              /></RouterLink>
            </template>
          </LteCard>
        </div>
      </div>
    </template>
  </section>
</template>
<style scoped>
.admin-dash {
  display: grid;
  gap: var(--space-4);
  min-width: 0;
}
.admin-revenue-total {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: var(--space-2);
  margin: 0 0 var(--space-3);
}
.admin-revenue-total span {
  font-size: var(--font-size-small);
  color: var(--muted);
}
.admin-dash .admin-revenue-total [data-platform-fee] {
  font-family: var(--font-money);
  font-size: clamp(1.6rem, 1.2rem + 1.2vw, 2.2rem);
  letter-spacing: normal;
}
.admin-note {
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.admin-note + .lte-footer-link {
  margin-top: var(--space-2);
}
.admin-order-code {
  font-family: var(--font-money);
  white-space: nowrap;
  font-weight: 700;
}
.admin-reviews {
  display: grid;
  gap: var(--space-3);
}
.admin-shares,
.admin-users {
  margin: 0;
  padding: 0;
  list-style: none;
}
.admin-users li {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: 0.65rem var(--space-4);
}
.admin-users li + li {
  border-top: 1px solid var(--border);
}
.admin-avatar {
  display: grid;
  flex: none;
  place-items: center;
  width: 2.25rem;
  height: 2.25rem;
  font-weight: 700;
  color: var(--primary-ink);
  background: var(--primary-soft);
  border-radius: 50%;
}
.admin-user-text {
  display: grid;
  flex: 1;
  min-width: 0;
}
.admin-user-text small {
  color: var(--muted);
}
@media (min-width: 576px) and (max-width: 991px) {
  .admin-reviews {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>

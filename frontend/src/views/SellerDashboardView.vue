<!-- Người bán: tổng quan gian hàng. -->
<script setup>
import SellerActionCenter from '../components/seller/SellerActionCenter.vue'
import { localizeValidationErrors } from '../utils/validationLabels'

import { useSellerIdentity } from '../components/seller/useSellerIdentity'
import StatusBadge from '../components/ui/StatusBadge.vue'
import AppIcon from '../components/ui/AppIcon.vue'

import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useAuthStore } from '../stores/auth'
import { getSellerDashboard, getSellerRevenue } from '../api/sellerDashboard.api'
import { reportPreset } from '../composables/dashboardPresentation'
import { formatPrice } from '../composables/productPresentation'
import { orderStatuses } from '../composables/orderPresentation'
import { domainError } from '../api/domain.api'
import DomainFeedback from '../components/DomainFeedback.vue'
import RevenueChart from '../components/RevenueChart.vue'
const auth = useAuthStore(),
  preset = ref('30'),
  filters = reactive({ ...reportPreset(), group_by: 'day' })
const dashboard = ref(null),
  revenue = ref(null),
  previous = ref(null),
  busy = ref(false),
  error = ref(''),
  errors = ref({}),
  noShop = ref(false)
let sequence = 0
const presets = [
  ['7', '7 ngày'],
  ['30', '30 ngày'],
  ['month', 'Tháng này'],
  ['custom', 'Tùy chọn'],
]
const productCards = [
  ['active_products', 'Đang bán', 'tag'],
  ['pending_products', 'Chờ duyệt', 'eye'],
  ['sold_products', 'Đã bán hết', 'check'],
  ['total_products', 'Tổng sản phẩm', 'box'],
]
// Order statuses in the order an order moves through them, with the colour of each segment.
const statusSteps = [
  ['PENDING', 'is-pending', 'pending_orders'],
  ['CONFIRMED', 'is-confirmed', null],
  ['PROCESSING', 'is-processing', null],
  ['SHIPPING', 'is-shipping', null],
  ['COMPLETED', 'is-completed', 'completed_orders'],
  ['CANCELLED', 'is-cancelled', 'cancelled_orders'],
]
// The period just before the chosen one, as long: what the figures are compared with.
function previousRange({ from, to }) {
  const day = 86400000
  const start = Date.parse(`${from}T00:00:00Z`)
  const days = Math.round((Date.parse(`${to}T00:00:00Z`) - start) / day) + 1
  const iso = (time) => new Date(time).toISOString().slice(0, 10)
  return { from: iso(start - days * day), to: iso(start - day) }
}
const dayMonth = (value, year = false) => {
  const [y, m, d] = String(value).split('-')
  return year ? `${d}/${m}/${y}` : `${d}/${m}`
}
const span = (range) => `${dayMonth(range.from)} – ${dayMonth(range.to, true)}`
async function load() {
  const ticket = ++sequence
  dashboard.value = null
  revenue.value = null
  previous.value = null
  error.value = ''
  errors.value = {}
  noShop.value = false
  if (!auth.isAuthenticated) {
    busy.value = false
    return
  }
  busy.value = true
  const range = { from: filters.from, to: filters.to }
  // The comparison is extra: without it the figures still show, only without the change.
  const before = getSellerDashboard(previousRange(range)).catch(() => null)
  try {
    const [stats, chart, earlier] = await Promise.all([
      getSellerDashboard(range),
      getSellerRevenue({ ...range, group_by: filters.group_by }),
      before,
    ])
    if (ticket === sequence) {
      dashboard.value = stats
      revenue.value = chart
      previous.value = earlier
    }
  } catch (failure) {
    if (ticket === sequence) {
      noShop.value = failure.response?.status === 404
      error.value = noShop.value ? 'Không tìm thấy gian hàng của bạn.' : domainError(failure)
      errors.value = localizeValidationErrors(failure.response?.data?.errors)
    }
  } finally {
    if (ticket === sequence) busy.value = false
  }
}
function pick(value) {
  preset.value = value
  if (value === 'custom') return
  Object.assign(filters, reportPreset(value))
  load()
}
function submit() {
  preset.value = 'custom'
  load()
}
// Change against the previous period, in whole percent (more is better for these figures).
function change(now, before) {
  if (before === null || before === undefined) return null
  const a = Number(now),
    b = Number(before)
  if (b === 0) return a === 0 ? { text: 'Không đổi', tone: 'flat' } : { text: 'Mới có', tone: 'up' }
  const percent = Math.round(((a - b) / b) * 100)
  if (percent === 0) return { text: 'Không đổi', tone: 'flat' }
  return {
    text: `${percent > 0 ? '↑' : '↓'} ${Math.abs(percent)}%`,
    tone: percent > 0 ? 'up' : 'down',
  }
}
// A rate is compared in percentage points: from 2% to 5% is "3 điểm %", not "150%". More cancelling is worse.
function points(now, before) {
  const diff = now - before
  if (diff === 0) return { text: 'Không đổi', tone: 'flat' }
  return {
    text: `${diff > 0 ? '↑' : '↓'} ${Math.abs(diff)} điểm %`,
    tone: diff > 0 ? 'down' : 'up',
  }
}
const cancelRate = (stats) =>
  stats?.total_orders ? Math.round((stats.cancelled_orders / stats.total_orders) * 100) : 0
const kpis = computed(() => {
  if (!dashboard.value || !revenue.value) return []
  const stats = dashboard.value,
    before = previous.value
  return [
    {
      key: 'revenue',
      icon: 'wallet',
      label: 'Doanh thu',
      value: formatPrice(revenue.value.total_revenue),
      hint: 'tiền hàng, đơn hoàn tất',
      change: change(revenue.value.total_revenue, before?.total_revenue),
    },
    {
      key: 'completed',
      icon: 'check',
      label: 'Đơn hoàn tất',
      value: revenue.value.completed_orders,
      hint: 'theo ngày hoàn tất',
      change: change(revenue.value.completed_orders, before?.completed_in_range),
    },
    {
      key: 'total_orders',
      icon: 'receipt',
      label: 'Đơn mới',
      value: stats.total_orders,
      hint: 'theo ngày tạo',
      change: change(stats.total_orders, before?.total_orders),
      metric: 'total_orders',
    },
    {
      key: 'cancel',
      icon: 'close',
      label: 'Tỉ lệ hủy',
      value: `${cancelRate(stats)}%`,
      hint: `${stats.cancelled_orders} / ${stats.total_orders} đơn`,
      change: before ? points(cancelRate(stats), cancelRate(before)) : null,
    },
  ]
})
const statusBar = computed(() => {
  const counts = dashboard.value?.order_counts || {}
  const total = statusSteps.reduce((sum, [status]) => sum + Number(counts[status] || 0), 0)
  return statusSteps.map(([status, tone, metric]) => ({
    status,
    tone,
    metric,
    count: Number(counts[status] || 0),
    share: total ? (Number(counts[status] || 0) / total) * 100 : 0,
  }))
})
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', {
    timeZone: 'Asia/Ho_Chi_Minh',
    hour: '2-digit',
    minute: '2-digit',
    day: '2-digit',
    month: '2-digit',
  })
watch(() => auth.user?.id, load)
onMounted(load)
onBeforeUnmount(() => {
  sequence++
})
useSellerIdentity(() => dashboard.value?.shop)
</script>
<template>
  <section class="seller-dashboard dash">
    <header class="dash-head">
      <div class="dash-title">
        <p class="dash-eyebrow">Không gian người bán</p>
        <h1>Tổng quan gian hàng</h1>
        <p v-if="dashboard" class="dash-shop">
          <span>{{ dashboard.shop.name }}</span>
          <StatusBadge :status="dashboard.shop.status" />
        </p>
      </div>
      <form class="dash-period" @submit.prevent="submit">
        <div class="dash-presets" role="group" aria-label="Khoảng thời gian">
          <button
            v-for="[value, label] in presets"
            :key="value"
            type="button"
            class="dash-preset"
            :class="{ 'is-active': preset === value }"
            :aria-pressed="preset === value"
            :disabled="busy"
            :data-preset="value"
            @click="pick(value)"
          >
            {{ label }}
          </button>
        </div>
        <div v-show="preset === 'custom'" class="dash-custom">
          <label for="dashboard-from" class="visually-hidden">Từ ngày</label
          ><input
            id="dashboard-from"
            v-model="filters.from"
            name="from"
            type="date"
            min="2000-01-01"
            max="9998-12-31"
            required
            :disabled="busy"
            class="form-control form-control-sm"
          /><span aria-hidden="true">→</span
          ><label for="dashboard-to" class="visually-hidden">Đến ngày</label
          ><input
            id="dashboard-to"
            v-model="filters.to"
            name="to"
            type="date"
            :min="filters.from"
            max="9998-12-31"
            required
            :disabled="busy"
            class="form-control form-control-sm"
          /><button class="btn btn-sm btn-primary" :disabled="busy">Xem</button>
        </div>
        <p v-if="revenue" class="dash-range">
          {{ span(revenue.range)
          }}<template v-if="previous"> · so với {{ span(previousRange(revenue.range)) }}</template>
        </p>
      </form>
    </header>
    <DomainFeedback
      :loading-layout="dashboard ? undefined : 'summary'"
      :busy="busy"
      :error="error"
    />
    <p v-for="(messages, field) in errors" :key="field" class="text-danger">
      {{ messages.join(' ') }}
    </p>
    <p v-if="noShop"><RouterLink to="/seller/shop">Tạo hoặc kiểm tra gian hàng</RouterLink></p>
    <SellerActionCenter v-if="dashboard" />
    <template v-if="dashboard && revenue">
      <div class="dash-kpis">
        <article v-for="kpi in kpis" :key="kpi.key" class="dash-kpi" :data-kpi="kpi.key">
          <span class="dash-kpi-icon" aria-hidden="true"
            ><AppIcon :name="kpi.icon" :size="20"
          /></span>
          <span class="dash-kpi-label">{{ kpi.label }}</span>
          <strong
            class="dash-kpi-value"
            :data-total-revenue="kpi.key === 'revenue' ? '' : undefined"
            :data-metric="kpi.metric"
            >{{ kpi.value }}</strong
          >
          <span class="dash-kpi-foot">
            <span
              v-if="kpi.change"
              class="dash-change"
              :class="`is-${kpi.change.tone}`"
              data-change
              >{{ kpi.change.text }}</span
            >
            <small>{{ kpi.hint }}</small>
          </span>
        </article>
      </div>

      <div class="dash-grid">
        <section class="dash-card dash-chart" aria-labelledby="dash-revenue-title">
          <div class="dash-card-head">
            <div>
              <h2 id="dash-revenue-title">Doanh thu từ đơn hoàn tất trong kỳ</h2>
              <p>
                {{ revenue.completed_orders }} đơn hoàn tất · không gồm phí giao hàng, chưa trừ hoa
                hồng
              </p>
            </div>
            <label for="dashboard-group" class="visually-hidden">Nhóm doanh thu</label>
            <select
              id="dashboard-group"
              v-model="filters.group_by"
              :disabled="busy"
              class="form-select form-select-sm dash-group"
              @change="load"
            >
              <option value="day">Theo ngày</option>
              <option value="month">Theo tháng</option>
            </select>
          </div>
          <p v-if="!revenue.completed_orders" class="dash-empty">
            Chưa có đơn hoàn tất trong khoảng thời gian này.
          </p>
          <RevenueChart :series="revenue.series" />
        </section>

        <section class="dash-card" aria-labelledby="dash-orders-title">
          <div class="dash-card-head">
            <div>
              <h2 id="dash-orders-title">Đơn được tạo trong kỳ</h2>
              <p>{{ dashboard.total_orders }} đơn, chia theo trạng thái hiện tại</p>
            </div>
          </div>
          <div class="dash-status-bar" aria-hidden="true">
            <span
              v-for="step in statusBar"
              v-show="step.count"
              :key="step.status"
              :class="step.tone"
              :style="{ width: `${step.share}%` }"
            ></span>
          </div>
          <ul class="dash-status-list">
            <li v-for="step in statusBar" :key="step.status" :data-status="step.status">
              <span class="dash-dot" :class="step.tone" aria-hidden="true"></span>
              <span>{{ orderStatuses[step.status] || step.status }}</span>
              <strong :data-metric="step.metric || undefined">{{ step.count }}</strong>
            </li>
          </ul>
          <RouterLink to="/seller/orders" class="dash-more"
            >Xem đơn hàng <AppIcon name="arrow-right" :size="14"
          /></RouterLink>
        </section>

        <section class="dash-card" aria-labelledby="dash-products-title">
          <div class="dash-card-head">
            <div>
              <h2 id="dash-products-title">Sản phẩm hiện tại</h2>
              <p>Tồn hiện tại, không theo khoảng ngày</p>
            </div>
          </div>
          <div class="dash-products">
            <div v-for="[field, label, icon] in productCards" :key="field" class="dash-product">
              <AppIcon :name="icon" :size="16" aria-hidden="true" />
              <span>{{ label }}</span>
              <strong :data-metric="field">{{ dashboard[field] }}</strong>
            </div>
          </div>
          <p class="dash-note">
            Nháp {{ dashboard.product_counts.DRAFT }} · Đang ẩn
            {{ dashboard.product_counts.HIDDEN }} · Từ chối {{ dashboard.product_counts.REJECTED }}.
            Không gồm sản phẩm đã xóa.
          </p>
          <RouterLink to="/seller/inventory" class="dash-more"
            >Quản lý tồn kho <AppIcon name="arrow-right" :size="14"
          /></RouterLink>
        </section>

        <section class="dash-card dash-recent" aria-labelledby="dash-recent-title">
          <div class="dash-card-head">
            <div>
              <h2 id="dash-recent-title">Đơn mới nhất</h2>
              <p>5 đơn được tạo gần nhất trong kỳ</p>
            </div>
          </div>
          <p v-if="!dashboard.recent_orders.length" class="dash-empty">
            Chưa có đơn hàng trong khoảng thời gian này.
          </p>
          <ul v-else class="dash-orders">
            <li v-for="order in dashboard.recent_orders" :key="order.id" data-recent-order>
              <RouterLink :to="`/seller/orders/${order.id}`" class="dash-order-code">{{
                order.code
              }}</RouterLink>
              <span class="dash-order-buyer"
                >{{ order.buyer.name }} · {{ when(order.created_at) }}</span
              >
              <strong class="dash-order-amount">{{ formatPrice(order.total_amount) }}</strong>
              <StatusBadge :status="order.status" :label="orderStatuses[order.status]" />
            </li>
          </ul>
        </section>
      </div>
    </template>
  </section>
</template>
<style scoped>
.dash {
  display: grid;
  gap: var(--space-5);
  min-width: 0;
}
.dash-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: var(--space-4);
}
.dash-eyebrow {
  margin: 0 0 var(--space-1);
  font-size: var(--font-size-small);
  font-weight: 600;
  color: var(--muted);
}
.dash-title h1 {
  margin: 0;
  font-family: var(--font-display);
  font-size: clamp(1.5rem, 3vw, 2rem);
}
.dash-shop {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  margin: var(--space-1) 0 0;
  color: var(--muted);
}
.dash-period {
  display: grid;
  justify-items: end;
  gap: var(--space-2);
  min-width: 0;
}
.dash-presets {
  display: inline-flex;
  max-width: 100%;
  padding: 0.25rem;
  overflow-x: auto;
  background: var(--surface-2);
  border-radius: var(--radius-pill);
  scrollbar-width: none;
}
.dash-preset {
  padding: 0.4rem 0.9rem;
  font-weight: 600;
  color: var(--muted);
  white-space: nowrap;
  background: none;
  border: 0;
  border-radius: var(--radius-pill);
}
.dash-preset.is-active {
  color: var(--text);
  background: var(--surface);
  box-shadow: var(--shadow-card);
}
.dash-preset:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.dash-custom {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
}
.dash-custom .form-control {
  width: auto;
}
.dash-range {
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.dash-kpis {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--space-3);
}
.dash-kpi {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: var(--space-1) var(--space-3);
  min-width: 0;
  padding: var(--space-4);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-card);
}
.dash-kpi-icon {
  display: inline-grid;
  grid-row: span 2;
  width: 2.75rem;
  height: 2.75rem;
  place-items: center;
  color: var(--primary);
  background: var(--primary-soft);
  border-radius: var(--radius-md);
}
.dash-kpi-label {
  font-size: var(--font-size-small);
  font-weight: 600;
  color: var(--muted);
}
.dash-kpi-value {
  min-width: 0;
  overflow: hidden;
  font-family: var(--font-money);
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  line-height: 1.2;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.dash-kpi-foot {
  display: flex;
  flex-wrap: wrap;
  grid-column: 1 / -1;
  align-items: center;
  gap: var(--space-2);
  padding-top: var(--space-2);
  border-top: 1px solid var(--border);
}
.dash-kpi-foot small {
  color: var(--muted);
}
.dash-change {
  padding: 0.05rem 0.5rem;
  font-size: var(--font-size-small);
  font-weight: 700;
  border-radius: var(--radius-pill);
}
.dash-change.is-up {
  color: var(--success-ink);
  background: var(--success-soft);
}
.dash-change.is-down {
  color: var(--danger-ink);
  background: rgba(var(--danger-rgb), 0.12);
}
.dash-change.is-flat {
  color: var(--muted);
  background: var(--surface-2);
}
.dash-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);
  gap: var(--space-4);
  align-items: start;
}
.dash-card {
  display: grid;
  gap: var(--space-3);
  min-width: 0;
  padding: var(--space-5);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-card);
}
.dash-chart {
  grid-row: span 2;
}
.dash-recent {
  grid-column: 1 / -1;
}
.dash-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-3);
}
.dash-card-head h2 {
  margin: 0;
  font-size: 1.05rem;
}
.dash-card-head p {
  margin: var(--space-1) 0 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.dash-group {
  width: auto;
  flex: none;
}
.dash-empty {
  margin: 0;
  padding: var(--space-3);
  font-size: var(--font-size-small);
  color: var(--muted);
  background: var(--surface-2);
  border-radius: var(--radius-sm);
}
.dash-status-bar {
  display: flex;
  height: 0.75rem;
  overflow: hidden;
  background: var(--surface-2);
  border-radius: var(--radius-pill);
}
.dash-status-bar span + span {
  border-left: 2px solid var(--surface);
}
.is-pending {
  background: var(--warning);
}
.is-confirmed {
  background: rgba(var(--primary-rgb), 0.45);
}
.is-processing {
  background: rgba(var(--primary-rgb), 0.7);
}
.is-shipping {
  background: var(--primary);
}
.is-completed {
  background: var(--success);
}
.is-cancelled {
  background: var(--muted);
}
.dash-status-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-2) var(--space-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.dash-status-list li {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  min-width: 0;
  font-size: var(--font-size-small);
}
.dash-status-list strong {
  margin-left: auto;
  font-family: var(--font-money);
}
.dash-dot {
  flex: none;
  width: 0.6rem;
  height: 0.6rem;
  border-radius: var(--radius-pill);
}
.dash-products {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-2);
}
.dash-product {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 0 var(--space-2);
  padding: var(--space-3);
  background: var(--surface-2);
  border-radius: var(--radius-md);
  color: var(--muted);
}
.dash-product span {
  font-size: var(--font-size-small);
}
.dash-product strong {
  grid-column: 1 / -1;
  font-family: var(--font-money);
  font-size: 1.35rem;
  color: var(--text);
}
.dash-note {
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.dash-more {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  justify-self: start;
  font-size: var(--font-size-small);
  font-weight: 600;
}
.dash-orders {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}
.dash-orders li {
  display: grid;
  grid-template-columns: minmax(7rem, auto) minmax(0, 1fr) auto auto;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-3) 0;
  border-top: 1px solid var(--border);
}
.dash-orders li:first-child {
  border-top: 0;
}
.dash-order-code {
  font-family: var(--font-money);
  font-weight: 600;
}
.dash-order-buyer {
  min-width: 0;
  overflow: hidden;
  font-size: var(--font-size-small);
  color: var(--muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.dash-order-amount {
  font-family: var(--font-money);
  white-space: nowrap;
}
@media (max-width: 1199px) {
  .dash-kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 991px) {
  .dash-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .dash-chart {
    grid-row: auto;
  }
  .dash-period {
    justify-items: start;
    width: 100%;
  }
}
@media (max-width: 575px) {
  .dash {
    gap: var(--space-4);
  }
  .dash-kpi {
    grid-template-columns: minmax(0, 1fr);
    padding: var(--space-3);
  }
  .dash-kpi-icon {
    display: none;
  }
  .dash-card {
    padding: var(--space-4);
  }
  .dash-presets {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    width: 100%;
  }
  .dash-preset {
    padding-inline: 0.25rem;
  }
  .dash-chart .dash-card-head {
    flex-wrap: wrap;
  }
  .dash-status-list {
    grid-template-columns: minmax(0, 1fr);
  }
  .dash-orders li {
    grid-template-columns: minmax(0, 1fr) auto;
    gap: var(--space-1) var(--space-3);
  }
  .dash-order-buyer {
    grid-row: 2;
  }
}
</style>

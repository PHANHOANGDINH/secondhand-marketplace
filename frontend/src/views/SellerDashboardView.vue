<!-- Người bán: tổng quan gian hàng. -->
<script setup>
import SellerActionCenter from '../components/seller/SellerActionCenter.vue'
import { localizeValidationErrors } from '../utils/validationLabels'

import { useSellerIdentity } from '../components/seller/useSellerIdentity'
import StatusBadge from '../components/ui/StatusBadge.vue'
import AppIcon from '../components/ui/AppIcon.vue'
import LteCard from '../components/lte/LteCard.vue'
import LteContentHeader from '../components/lte/LteContentHeader.vue'
import LteInfoBox from '../components/lte/LteInfoBox.vue'
import LteSmallBox from '../components/lte/LteSmallBox.vue'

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
  ['active_products', 'Đang bán', 'tag', 'success'],
  ['pending_products', 'Chờ duyệt', 'eye', 'warning'],
  ['sold_products', 'Đã bán hết', 'check', 'primary'],
  ['total_products', 'Tổng sản phẩm', 'box', 'dark'],
]
// Order statuses in the order an order moves through them, with the colour of each segment.
const statusSteps = [
  ['PENDING', 'warning', 'pending_orders'],
  ['CONFIRMED', 'dark', null],
  ['PROCESSING', 'dark', null],
  ['SHIPPING', 'primary', null],
  ['COMPLETED', 'success', 'completed_orders'],
  ['CANCELLED', 'danger', 'cancelled_orders'],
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
      tone: 'primary',
      to: '/seller/orders?status=COMPLETED',
      label: 'Doanh thu',
      value: revenue.value.total_revenue,
      format: formatPrice,
      hint: 'tiền hàng, đơn hoàn tất',
      change: change(revenue.value.total_revenue, before?.total_revenue),
    },
    {
      key: 'completed',
      icon: 'check',
      tone: 'success',
      to: '/seller/orders?status=COMPLETED',
      label: 'Đơn hoàn tất',
      value: revenue.value.completed_orders,
      format: String,
      hint: 'theo ngày hoàn tất',
      change: change(revenue.value.completed_orders, before?.completed_in_range),
    },
    {
      key: 'total_orders',
      icon: 'receipt',
      tone: 'warning',
      to: '/seller/orders',
      label: 'Đơn mới',
      value: stats.total_orders,
      format: String,
      hint: 'theo ngày tạo',
      change: change(stats.total_orders, before?.total_orders),
      metric: 'total_orders',
    },
    {
      key: 'cancel',
      icon: 'close',
      tone: 'danger',
      to: '/seller/orders?status=CANCELLED',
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
    total,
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
    <LteContentHeader title="Tổng quan gian hàng" :crumbs="['Kênh người bán', 'Tổng quan']">
      <template v-if="dashboard" #meta>
        <span>{{ dashboard.shop.name }}</span>
        <StatusBadge :status="dashboard.shop.status" />
      </template>
    </LteContentHeader>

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
        <AppIcon name="clock" :size="14" />{{ span(revenue.range)
        }}<template v-if="previous"> · so với {{ span(previousRange(revenue.range)) }}</template>
      </p>
    </form>

    <DomainFeedback
      :loading-layout="dashboard ? undefined : 'summary'"
      :busy="busy"
      :error="error"
    />
    <p v-for="(messages, field) in errors" :key="field" class="text-danger">
      {{ messages.join(' ') }}
    </p>
    <p v-if="noShop"><RouterLink to="/seller/shop">Tạo hoặc kiểm tra gian hàng</RouterLink></p>

    <div v-if="dashboard && revenue" class="lte-row motion-enter">
      <LteSmallBox
        v-for="kpi in kpis"
        :key="kpi.key"
        :data-kpi="kpi.key"
        :value="kpi.value"
        :format="kpi.format"
        :label="kpi.label"
        :icon="kpi.icon"
        :tone="kpi.tone"
        :to="kpi.to"
        more="Xem đơn hàng"
        :value-attrs="{
          'data-total-revenue': kpi.key === 'revenue' ? '' : undefined,
          'data-metric': kpi.metric,
        }"
      >
        <span v-if="kpi.change" class="dash-change" :class="`is-${kpi.change.tone}`" data-change>{{
          kpi.change.text
        }}</span>
        <span class="dash-hint">{{ kpi.hint }}</span>
      </LteSmallBox>
    </div>

    <SellerActionCenter v-if="dashboard" />

    <div v-if="dashboard && revenue" class="lte-grid">
      <div class="lte-stack">
        <LteCard
          title="Doanh thu từ đơn hoàn tất trong kỳ"
          :subtitle="`${revenue.completed_orders} đơn hoàn tất · không gồm phí giao hàng`"
          class="dash-chart"
        >
          <template #tools>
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
          </template>
          <p v-if="!revenue.completed_orders" class="dash-empty">
            Chưa có đơn hoàn tất trong khoảng thời gian này.
          </p>
          <RevenueChart :series="revenue.series" />
        </LteCard>

        <LteCard title="Đơn mới nhất" subtitle="5 đơn được tạo gần nhất trong kỳ" tone="dark" flush>
          <p v-if="!dashboard.recent_orders.length" class="dash-empty dash-empty-pad">
            Chưa có đơn hàng trong khoảng thời gian này.
          </p>
          <div v-else class="table-responsive">
            <table class="lte-table">
              <thead>
                <tr>
                  <th scope="col">Mã đơn</th>
                  <th scope="col" class="lte-hide-sm">Người mua</th>
                  <th scope="col" class="is-end">Tổng tiền</th>
                  <th scope="col">Trạng thái</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="order in dashboard.recent_orders" :key="order.id" data-recent-order>
                  <td>
                    <RouterLink :to="`/seller/orders/${order.id}`" class="dash-order-code">{{
                      order.code
                    }}</RouterLink>
                    <small class="dash-order-when">{{ when(order.created_at) }}</small>
                  </td>
                  <td class="lte-hide-sm">{{ order.buyer.name }}</td>
                  <td class="is-end lte-money">{{ formatPrice(order.total_amount) }}</td>
                  <td><StatusBadge :status="order.status" :label="orderStatuses[order.status]" /></td>
                </tr>
              </tbody>
            </table>
          </div>
          <template #footer>
            <RouterLink to="/seller/orders" class="lte-footer-link"
              >Xem tất cả đơn <AppIcon name="arrow-right" :size="14"
            /></RouterLink>
          </template>
        </LteCard>
      </div>

      <div class="lte-stack">
        <LteCard
          title="Đơn được tạo trong kỳ"
          :subtitle="`${dashboard.total_orders} đơn, chia theo trạng thái hiện tại`"
          tone="success"
        >
          <ul class="dash-status-list">
            <li
              v-for="step in statusBar"
              :key="step.status"
              class="lte-progress-group"
              :class="`lte-tone-${step.tone}`"
              :data-status="step.status"
            >
              <span class="lte-progress-head">
                <span>{{ orderStatuses[step.status] || step.status }}</span>
                <span
                  ><strong :data-metric="step.metric || undefined">{{ step.count }}</strong
                  >/{{ step.total }}</span
                >
              </span>
              <span class="lte-progress" aria-hidden="true"
                ><span :style="{ width: `${step.share}%` }"></span
              ></span>
            </li>
          </ul>
          <template #footer>
            <RouterLink to="/seller/orders" class="lte-footer-link"
              >Xem đơn hàng <AppIcon name="arrow-right" :size="14"
            /></RouterLink>
          </template>
        </LteCard>

        <LteCard
          title="Sản phẩm hiện tại"
          subtitle="Tồn hiện tại, không theo khoảng ngày"
          tone="warning"
        >
          <div class="dash-products">
            <LteInfoBox
              v-for="[field, label, icon, tone] in productCards"
              :key="field"
              :label="label"
              :value="dashboard[field]"
              :icon="icon"
              :tone="tone"
              :value-attrs="{ 'data-metric': field }"
            />
          </div>
          <p class="dash-note">
            Nháp {{ dashboard.product_counts.DRAFT }} · Đang ẩn
            {{ dashboard.product_counts.HIDDEN }} · Từ chối {{ dashboard.product_counts.REJECTED }}.
            Không gồm sản phẩm đã xóa.
          </p>
          <template #footer>
            <RouterLink to="/seller/inventory" class="lte-footer-link"
              >Quản lý tồn kho <AppIcon name="arrow-right" :size="14"
            /></RouterLink>
          </template>
        </LteCard>
      </div>
    </div>
  </section>
</template>
<style scoped>
.dash {
  display: grid;
  gap: var(--space-4);
  min-width: 0;
}
.dash-period {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2) var(--space-3);
  min-width: 0;
}
.dash-presets {
  display: inline-flex;
  max-width: 100%;
  overflow: hidden;
  border: 1px solid var(--primary);
  border-radius: var(--radius-sm);
}
.dash-preset {
  padding: 0.35rem 0.85rem;
  font-size: 0.92rem;
  font-weight: 600;
  color: var(--primary-ink);
  white-space: nowrap;
  background: var(--surface);
  border: 0;
}
.dash-preset + .dash-preset {
  border-left: 1px solid var(--primary);
}
.dash-preset:hover:not(:disabled) {
  background: var(--primary-soft);
}
.dash-preset.is-active {
  color: #fff;
  background: var(--primary);
}
:root[data-theme='dark'] .dash-preset.is-active {
  color: #2e1218;
}
.dash-preset:focus-visible {
  position: relative;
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
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.dash-change {
  padding: 0.05rem 0.45rem;
  font-weight: 700;
  background: #fff;
  border-radius: var(--radius-pill);
}
.dash-change.is-up {
  color: #166534;
}
.dash-change.is-down {
  color: #b91c1c;
}
.dash-change.is-flat {
  color: #6b4c50;
}
.dash-hint {
  opacity: 0.9;
}
.dash-group {
  width: auto;
}
.dash-empty {
  margin: 0 0 var(--space-3);
  padding: var(--space-3);
  font-size: var(--font-size-small);
  color: var(--muted);
  background: var(--surface-2);
  border-radius: var(--radius-sm);
}
.dash-empty-pad {
  margin: var(--space-4);
}
.dash-order-code {
  font-family: var(--font-money);
  white-space: nowrap;
  font-weight: 700;
}
.dash-order-when {
  display: block;
  color: var(--muted);
}
.dash-status-list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.dash-products {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-2);
}
.dash-note {
  margin: var(--space-3) 0 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
@media (max-width: 575px) {
  .dash-period {
    display: grid;
  }
  .dash-presets {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
  .dash-preset {
    padding-inline: 0.2rem;
    font-size: 0.85rem;
  }
}
</style>

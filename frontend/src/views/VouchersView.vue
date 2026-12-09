<!-- Mã giảm giá và ưu đãi khách hàng (người bán và quản trị). -->
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import * as api from '../api/voucher.api'
import { domainError } from '../api/domain.api'
import { localizeValidationErrors } from '../utils/validationLabels'
import { formatPrice } from '../composables/productPresentation'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import AccessibleDialog from '../components/ui/AccessibleDialog.vue'
import MoneyInput from '../components/ui/MoneyInput.vue'
import CollectionPager from '../components/CollectionPager.vue'
import DomainFeedback from '../components/DomainFeedback.vue'
import VoucherMissionsPanel from '../components/VoucherMissionsPanel.vue'
import AppIcon from '../components/ui/AppIcon.vue'
// One screen for both areas: a seller manages the vouchers of their shop,
// an admin manages platform vouchers and can read shop vouchers.
const props = defineProps({ admin: Boolean })
const route = useRoute()
const router = useRouter()
const rows = ref([]),
  meta = ref(null),
  summary = ref(null),
  offers = ref([]),
  offersPanel = ref(null),
  busy = ref(false),
  error = ref(''),
  success = ref(''),
  scope = ref(''),
  editing = ref(null),
  saving = ref(false),
  formError = ref(''),
  formErrors = ref({})
const blank = () => ({
  code: '',
  type: 'FIXED',
  value: '',
  min_order: '0',
  max_discount: '',
  usage_limit: '',
  per_user_limit: '',
  starts_at: '',
  ends_at: '',
})
const form = reactive(blank())
const stateLabels = {
  ACTIVE: 'Đang áp dụng',
  INACTIVE: 'Đã tắt',
  SCHEDULED: 'Chưa bắt đầu',
  EXPIRED: 'Hết hạn',
  EXHAUSTED: 'Hết lượt',
}
const stateTones = {
  ACTIVE: 'success',
  INACTIVE: 'neutral',
  SCHEDULED: 'primary',
  EXPIRED: 'neutral',
  EXHAUSTED: 'warning',
}
const locked = computed(() => Boolean(editing.value?.has_redemptions))
// Two tabs: discount codes buyers type or pick, and customer offers (a voucher for the next order).
// The tab is kept in the address (?tab=offers) so a link or a reload opens the same one.
const tab = ref(route.query.tab === 'offers' ? 'offers' : 'codes')
function pick(value) {
  tab.value = value
  router.replace({ query: { ...route.query, tab: value === 'offers' ? 'offers' : undefined } })
}
const number = (value) => Number(value || 0).toLocaleString('vi-VN')
// The figures at the top: codes over every page (from the server), offers from their list.
const stats = computed(() => {
  const running = offers.value.filter((row) => row.status === 'ACTIVE').length
  const given = offers.value.reduce((sum, row) => sum + Number(row.awarded_count || 0), 0)
  return [
    ['active', 'ticket', 'Mã đang áp dụng', summary.value?.active, `trên ${number(summary.value?.total)} mã`],
    ['used', 'receipt', 'Lượt dùng mã', summary.value?.used, 'tổng của các mã'],
    ['offers', 'gift', 'Ưu đãi đang chạy', running, `trên ${number(offers.value.length)} ưu đãi`],
    ['given', 'star', 'Voucher đã tặng', given, 'cho khách hoàn tất đơn'],
  ]
})
const date = (value) =>
  new Date(value).toLocaleString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
// <input type="datetime-local"> works in local time without a zone.
const toLocal = (iso) => {
  const d = new Date(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}
const worth = (voucher) =>
  voucher.type === 'PERCENT'
    ? `Giảm ${Number(voucher.value)}%${voucher.max_discount ? `, tối đa ${formatPrice(voucher.max_discount)}` : ''}`
    : `Giảm ${formatPrice(voucher.value)}`
async function load(page = 1) {
  busy.value = true
  error.value = ''
  try {
    const result = await api.listVouchers(props.admin, {
      page,
      per_page: 20,
      ...(props.admin && scope.value ? { scope: scope.value } : {}),
    })
    rows.value = result.data
    meta.value = result.meta
    summary.value = result.summary || null
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
function open(voucher = null) {
  editing.value = voucher || {}
  formError.value = ''
  formErrors.value = {}
  Object.assign(
    form,
    voucher
      ? {
          code: voucher.code,
          type: voucher.type,
          value: String(Number(voucher.value)),
          min_order: String(Number(voucher.min_order)),
          max_discount: voucher.max_discount ? String(Number(voucher.max_discount)) : '',
          usage_limit: voucher.usage_limit ?? '',
          per_user_limit: voucher.per_user_limit ?? '',
          starts_at: toLocal(voucher.starts_at),
          ends_at: toLocal(voucher.ends_at),
        }
      : blank(),
  )
}
async function save() {
  if (saving.value) return
  saving.value = true
  formError.value = ''
  formErrors.value = {}
  const limit = (value) => (value === '' || value === null ? null : Number(value))
  // A used voucher only accepts its end date and total limit.
  const body = locked.value
    ? { ends_at: new Date(form.ends_at).toISOString(), usage_limit: limit(form.usage_limit) }
    : {
        code: form.code.trim().toUpperCase(),
        type: form.type,
        value: String(form.value).trim(),
        min_order: String(form.min_order || '0').trim(),
        max_discount:
          form.type === 'PERCENT' && String(form.max_discount).trim() !== ''
            ? String(form.max_discount).trim()
            : null,
        usage_limit: limit(form.usage_limit),
        per_user_limit: limit(form.per_user_limit),
        starts_at: form.starts_at ? new Date(form.starts_at).toISOString() : '',
        ends_at: form.ends_at ? new Date(form.ends_at).toISOString() : '',
      }
  try {
    if (editing.value.id) await api.updateVoucher(props.admin, editing.value.id, body)
    else await api.createVoucher(props.admin, body)
    success.value = editing.value.id ? 'Đã lưu mã giảm giá.' : 'Đã tạo mã giảm giá.'
    editing.value = null
    await load(meta.value?.current_page || 1)
  } catch (failure) {
    formError.value = domainError(failure)
    formErrors.value = localizeValidationErrors(failure.response?.data?.errors) || {}
  } finally {
    saving.value = false
  }
}
async function toggle(voucher) {
  if (busy.value) return
  error.value = ''
  success.value = ''
  busy.value = true
  try {
    if (voucher.status === 'ACTIVE') await api.deactivateVoucher(props.admin, voucher.id)
    else
      await api.updateVoucher(props.admin, voucher.id, {
        status: 'ACTIVE',
        expected_status: voucher.status,
      })
    success.value = voucher.status === 'ACTIVE' ? 'Đã tắt mã.' : 'Đã bật lại mã.'
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
  await load(meta.value?.current_page || 1)
}
function filter(value) {
  scope.value = value
  load()
}
onMounted(() => load())
</script>
<template>
  <section>
    <PageHeader
      title="Mã giảm giá & ưu đãi"
      :eyebrow="admin ? 'Quản trị · Sàn mua bán' : 'Không gian người bán'"
      :description="
        admin
          ? 'Mã toàn sàn và ưu đãi toàn sàn do sàn chịu chi phí. Mã và ưu đãi của gian hàng chỉ xem, không sửa tại đây.'
          : 'Mã và ưu đãi chỉ áp dụng cho sản phẩm của gian hàng bạn; phần giảm do gian hàng chịu.'
      "
      ><button v-if="tab === 'codes'" type="button" class="btn btn-primary" data-voucher-create @click="open()">
        + Tạo mã
      </button
      ><button v-else type="button" class="btn btn-primary" data-offer-create @click="offersPanel?.start()">
        + Tạo ưu đãi
      </button></PageHeader
    >
    <div class="voucher-stats" data-voucher-stats>
      <div v-for="[key, icon, label, value, hint] in stats" :key="key" class="voucher-stat" :data-stat="key">
        <span class="voucher-stat-icon" aria-hidden="true"><AppIcon :name="icon" :size="20" /></span>
        <span class="voucher-stat-text">
          <span class="voucher-stat-label">{{ label }}</span>
          <strong class="voucher-stat-value">{{ value === undefined || value === null ? '–' : number(value) }}</strong>
          <small>{{ hint }}</small>
        </span>
      </div>
    </div>
    <div class="voucher-switch" role="tablist" aria-label="Mã giảm giá và ưu đãi khách hàng">
      <button
        v-for="[value, icon, label, count] in [
          ['codes', 'ticket', 'Mã giảm giá', summary?.total],
          ['offers', 'gift', 'Ưu đãi khách hàng', offers.length],
        ]"
        :id="`voucher-tab-${value}`"
        :key="value"
        type="button"
        role="tab"
        class="voucher-switch-tab"
        :class="{ 'is-active': tab === value }"
        :aria-selected="tab === value"
        :aria-controls="`voucher-panel-${value}`"
        :data-voucher-tab="value"
        @click="pick(value)"
      >
        <AppIcon :name="icon" :size="18" /> {{ label }}
        <span v-if="count !== undefined && count !== null" class="voucher-switch-count">{{ count }}</span>
      </button>
    </div>
    <div
      v-show="tab === 'codes'"
      id="voucher-panel-codes"
      role="tabpanel"
      aria-labelledby="voucher-tab-codes"
      class="voucher-panel"
    >
      <div v-if="admin" class="order-tabs" role="group" aria-label="Lọc theo phạm vi mã">
        <button
          v-for="[value, label] in [
            ['', 'Tất cả'],
            ['PLATFORM', 'Mã toàn sàn'],
            ['SHOP', 'Mã gian hàng'],
          ]"
          :key="value"
          type="button"
          class="order-tab"
          :class="{ 'is-active': scope === value }"
          :aria-pressed="scope === value"
          @click="filter(value)"
        >
          {{ label }}
        </button>
      </div>
      <DomainFeedback :busy="busy" :error="error" :success="success" />
      <EmptyState
        v-if="!busy && !error && !rows.length"
        title="Chưa có mã giảm giá."
        description="Tạo mã đầu tiên để người mua nhập khi đặt hàng."
      />
      <div v-if="rows.length" :class="admin ? 'admin-table-wrap' : 'seller-table-wrap'">
        <table class="table voucher-table" :class="admin ? 'admin-table' : 'seller-table'">
          <thead>
            <tr>
              <th scope="col">Mã</th>
              <th scope="col">Ưu đãi</th>
              <th scope="col">Đã dùng</th>
              <th scope="col">Thời gian</th>
              <th scope="col">Trạng thái</th>
              <th scope="col">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="voucher in rows" :key="voucher.id" :data-voucher="voucher.id">
              <td data-label="Mã">
                <strong class="voucher-code">{{ voucher.code }}</strong>
                <div class="small text-muted">
                  {{ voucher.scope === 'PLATFORM' ? 'Toàn sàn' : voucher.shop?.name || 'Gian hàng' }}
                </div>
              </td>
              <td data-label="Ưu đãi">
                <span class="voucher-worth">{{ worth(voucher) }}</span>
                <div class="small text-muted">
                  Đơn từ <span class="voucher-nowrap">{{ formatPrice(voucher.min_order) }}</span
                  ><template v-if="voucher.per_user_limit"> · mỗi người {{ voucher.per_user_limit }} lượt</template>
                </div>
              </td>
              <td data-label="Đã dùng">
                <span class="voucher-nowrap" data-voucher-usage
                  >{{ voucher.used_count }} / {{ voucher.usage_limit ?? 'không giới hạn' }}</span
                >
                <span v-if="voucher.usage_limit" class="voucher-usage-bar" aria-hidden="true"
                  ><span :style="{ width: `${Math.min(100, (voucher.used_count / voucher.usage_limit) * 100)}%` }"></span
                ></span>
              </td>
              <td data-label="Thời gian" class="small voucher-time">
                <span>Từ {{ date(voucher.starts_at) }}</span>
                <span>Đến {{ date(voucher.ends_at) }}</span>
              </td>
              <td data-label="Trạng thái">
                <span class="buyer-status" :class="`buyer-status-${stateTones[voucher.state]}`">{{
                  stateLabels[voucher.state] || voucher.state
                }}</span>
              </td>
              <td data-label="Thao tác">
                <div v-if="voucher.can_manage" class="voucher-actions">
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-primary"
                    data-voucher-edit
                    @click="open(voucher)"
                  >
                    Sửa
                  </button>
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    data-voucher-toggle
                    :disabled="busy"
                    @click="toggle(voucher)"
                  >
                    {{ voucher.status === 'ACTIVE' ? 'Tắt mã' : 'Bật lại' }}
                  </button>
                </div>
                <span v-else class="small text-muted">Chỉ xem</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <CollectionPager :meta="meta" :busy="busy" @page="load" />
    </div>
    <div
      v-show="tab === 'offers'"
      id="voucher-panel-offers"
      role="tabpanel"
      aria-labelledby="voucher-tab-offers"
      class="voucher-panel"
    >
      <VoucherMissionsPanel ref="offersPanel" :admin="admin" @loaded="offers = $event" />
    </div>
    <AccessibleDialog
      v-if="editing"
      id="voucher-dialog"
      class="voucher-dialog"
      :title="editing.id ? `Sửa mã ${editing.code}` : 'Tạo mã giảm giá'"
      :description="
        locked
          ? 'Mã đã có người dùng: chỉ đổi được ngày kết thúc và giới hạn lượt dùng.'
          : admin
            ? 'Mã toàn sàn, áp dụng cho cả đơn sau khi trừ mã của gian hàng.'
            : 'Mã áp dụng cho phần đơn thuộc gian hàng của bạn.'
      "
      :busy="saving"
      @dismiss="editing = null"
    >
      <form id="voucher-form" class="voucher-form" novalidate @submit.prevent="save">
        <div v-if="formError" role="alert" class="alert alert-danger">{{ formError }}</div>
        <div class="voucher-field">
          <label for="voucher-code" class="form-label">Mã (4–20 ký tự A–Z, 0–9)</label>
          <input
            id="voucher-code"
            v-model="form.code"
            class="form-control voucher-code"
            maxlength="20"
            autocomplete="off"
            :disabled="locked"
            :aria-invalid="formErrors.code ? 'true' : undefined"
          />
          <div v-if="formErrors.code" class="invalid-feedback d-block">
            {{ formErrors.code.join(' ') }}
          </div>
        </div>
        <div class="voucher-field">
          <label for="voucher-type" class="form-label">Loại giảm</label>
          <select id="voucher-type" v-model="form.type" class="form-select" :disabled="locked">
            <option value="FIXED">Số tiền cố định</option>
            <option value="PERCENT">Phần trăm</option>
          </select>
        </div>
        <div class="voucher-field">
          <label for="voucher-value" class="form-label">{{
            form.type === 'PERCENT' ? 'Phần trăm giảm (1–100)' : 'Số tiền giảm (₫)'
          }}</label>
          <MoneyInput
            id="voucher-value"
            v-model="form.value"
            :step="form.type === 'PERCENT' ? 1 : 1000"
            class="form-control"
            :disabled="locked"
            :aria-invalid="formErrors.value ? 'true' : undefined"
          />
          <div v-if="formErrors.value" class="invalid-feedback d-block">
            {{ formErrors.value.join(' ') }}
          </div>
        </div>
        <div v-if="form.type === 'PERCENT'" class="voucher-field">
          <label for="voucher-max" class="form-label">Giảm tối đa (₫, bỏ trống nếu không giới hạn)</label>
          <MoneyInput
            id="voucher-max"
            v-model="form.max_discount"
            class="form-control"
            :disabled="locked"
          />
          <div v-if="formErrors.max_discount" class="invalid-feedback d-block">
            {{ formErrors.max_discount.join(' ') }}
          </div>
        </div>
        <div class="voucher-field">
          <label for="voucher-min" class="form-label">Đơn tối thiểu (₫)</label>
          <MoneyInput
            id="voucher-min"
            v-model="form.min_order"
            class="form-control"
            :disabled="locked"
          />
          <div v-if="formErrors.min_order" class="invalid-feedback d-block">
            {{ formErrors.min_order.join(' ') }}
          </div>
        </div>
        <div class="voucher-field">
          <label for="voucher-limit" class="form-label">Tổng lượt dùng (bỏ trống = không giới hạn)</label>
          <input
            id="voucher-limit"
            v-model="form.usage_limit"
            class="form-control"
            type="number"
            min="1"
            step="1"
          />
          <div v-if="formErrors.usage_limit" class="invalid-feedback d-block">
            {{ formErrors.usage_limit.join(' ') }}
          </div>
        </div>
        <div class="voucher-field">
          <label for="voucher-per-user" class="form-label">Lượt dùng mỗi người (bỏ trống = không giới hạn)</label>
          <input
            id="voucher-per-user"
            v-model="form.per_user_limit"
            class="form-control"
            type="number"
            min="1"
            step="1"
            :disabled="locked"
          />
        </div>
        <div class="voucher-field">
          <label for="voucher-start" class="form-label">Bắt đầu</label>
          <input
            id="voucher-start"
            v-model="form.starts_at"
            class="form-control"
            type="datetime-local"
            :disabled="locked"
          />
          <div v-if="formErrors.starts_at" class="invalid-feedback d-block">
            {{ formErrors.starts_at.join(' ') }}
          </div>
        </div>
        <div class="voucher-field">
          <label for="voucher-end" class="form-label">Kết thúc</label>
          <input id="voucher-end" v-model="form.ends_at" class="form-control" type="datetime-local" />
          <div v-if="formErrors.ends_at" class="invalid-feedback d-block">
            {{ formErrors.ends_at.join(' ') }}
          </div>
        </div>
      </form>
      <template #footer>
        <div class="d-flex justify-content-end gap-2">
          <button type="button" class="btn btn-outline-secondary" :disabled="saving" @click="editing = null">
            Hủy
          </button>
          <button type="submit" form="voucher-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Đang lưu…' : 'Lưu mã' }}
          </button>
        </div>
      </template>
    </AccessibleDialog>
  </section>
</template>
<style scoped>
.voucher-stats {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--space-3);
  margin-bottom: var(--space-4);
}
.voucher-stat {
  display: flex;
  align-items: flex-start;
  gap: var(--space-3);
  min-width: 0;
  padding: var(--space-4);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-card);
}
.voucher-stat-icon {
  display: inline-grid;
  flex: none;
  width: 2.5rem;
  height: 2.5rem;
  place-items: center;
  color: var(--primary);
  background: var(--primary-soft);
  border-radius: var(--radius-sm);
}
.voucher-stat-text {
  display: grid;
  min-width: 0;
}
.voucher-stat-label {
  font-size: var(--font-size-small);
  font-weight: 600;
  color: var(--muted);
}
.voucher-stat-value {
  font-family: var(--font-money);
  font-size: 1.6rem;
  line-height: 1.2;
}
.voucher-stat-text small {
  color: var(--muted);
}
.voucher-switch {
  display: flex;
  gap: var(--space-1);
  overflow-x: auto;
  scrollbar-width: none;
  margin-bottom: var(--space-4);
  border-bottom: 1px solid var(--border);
}
.voucher-switch-tab {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  margin-bottom: -1px;
  padding: var(--space-2) var(--space-3);
  font-weight: 600;
  color: var(--muted);
  white-space: nowrap;
  background: none;
  border: 0;
  border-bottom: 2px solid transparent;
}
.voucher-switch-tab:hover {
  color: var(--text);
}
.voucher-switch-tab.is-active {
  color: var(--primary);
  border-bottom-color: var(--primary);
}
.voucher-switch-tab:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.voucher-switch-count {
  min-width: 1.5rem;
  padding: 0 var(--space-2);
  font-size: var(--font-size-small);
  line-height: 1.5rem;
  text-align: center;
  color: var(--muted);
  background: var(--surface-2);
  border-radius: var(--radius-pill);
}
.voucher-switch-tab.is-active .voucher-switch-count {
  color: var(--primary);
  background: var(--primary-soft);
}
@media (max-width: 991px) {
  .voucher-stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 420px) {
  .voucher-stat {
    padding: var(--space-3);
  }
  .voucher-stat-icon {
    display: none;
  }
  .voucher-switch-tab {
    flex: 1;
    justify-content: center;
    padding-inline: var(--space-1);
  }
  .voucher-switch-tab :deep(svg) {
    display: none;
  }
}
/* Fits the content width without scrolling sideways: the shared seller/admin table sets wide first and last columns. */
.voucher-table td:first-child,
.voucher-table td:last-child {
  min-width: 0;
}
.voucher-table td {
  overflow-wrap: normal;
}
.voucher-worth {
  font-weight: 600;
}
.voucher-usage-bar {
  display: block;
  width: 5rem;
  height: 0.3rem;
  margin-top: var(--space-1);
  overflow: hidden;
  background: var(--surface-2);
  border-radius: var(--radius-pill);
}
.voucher-usage-bar span {
  display: block;
  height: 100%;
  background: var(--primary);
  border-radius: inherit;
}
.voucher-time span {
  display: block;
  white-space: nowrap;
}
.voucher-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.voucher-actions .btn {
  white-space: nowrap;
}
/* Amounts stay on one line: "20.000 ₫" must not break before the currency sign. */
.voucher-nowrap {
  white-space: nowrap;
}
.voucher-code {
  font-family: var(--font-money);
  letter-spacing: 0.04em;
  text-transform: uppercase;
}
.voucher-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-4);
}
.voucher-form > .alert,
.voucher-form > .voucher-field:first-of-type {
  grid-column: 1 / -1;
}
@media (max-width: 575px) {
  .voucher-form {
    grid-template-columns: 1fr;
  }
}
</style>
<style>
.ui-dialog-backdrop.voucher-dialog .ui-dialog {
  width: min(44rem, 100%);
}
</style>

<!-- Ưu đãi khách hàng: mua đủ giá trị, nhận voucher cho lần mua sau (API: voucher-missions). -->
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from './ui/AppIcon.vue'
import StatusBadge from './ui/StatusBadge.vue'
import AccessibleDialog from './ui/AccessibleDialog.vue'
import { createMission, listMissions, setMissionStatus } from '../api/voucher.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice, voucherSummary } from '../composables/productPresentation'

// Customer offers ("missions" in the API): "complete an order of at least X and get a voucher for a later order".
// The seller's offers reward orders at their shop; an administrator's reward any order. Rewards are given after the
// return window. The screen above shows the totals, so the rows are handed up once loaded.
const props = defineProps({ admin: Boolean })
const emit = defineEmits(['loaded'])
const rows = ref([])
const open = ref(false)
const today = () => new Date().toISOString().slice(0, 10)
const inDays = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10)
const blank = () => ({
  title: '',
  min_order_amount: '300000',
  reward_type: 'FIXED',
  reward_value: '20000',
  reward_max_discount: '',
  reward_min_order: '0',
  valid_days: 30,
  max_awards: '',
  starts_at: today(),
  ends_at: inDays(30),
})
const form = reactive(blank())
const { busy, error, errors, success, run } = useFeedback()
const money = (value) => (String(value).includes('.') ? String(value) : `${value}.00`)
// A seller account without a shop gets 404: the voucher page already explains that, so the panel hides.
const noShop = ref(false)
function show(list) {
  rows.value = list
  emit('loaded', list)
}
async function load() {
  await run(async () => {
    try {
      show(await listMissions(props.admin))
    } catch (failure) {
      if (props.admin || failure.response?.status !== 404) throw failure
      noShop.value = true
    }
  })
}
function start() {
  Object.assign(form, blank())
  open.value = true
}
async function create() {
  const ok = await run(async () => {
    await createMission(props.admin, {
      title: form.title,
      min_order_amount: money(form.min_order_amount),
      reward_type: form.reward_type,
      reward_value: money(form.reward_value),
      ...(form.reward_type === 'PERCENT' && form.reward_max_discount
        ? { reward_max_discount: money(form.reward_max_discount) }
        : {}),
      reward_min_order: money(form.reward_min_order || '0'),
      valid_days: Number(form.valid_days),
      ...(form.max_awards ? { max_awards: Number(form.max_awards) } : {}),
      starts_at: `${form.starts_at} 00:00:00`,
      ends_at: `${form.ends_at} 23:59:59`,
    })
    show(await listMissions(props.admin))
  }, 'Đã tạo ưu đãi.')
  if (ok) open.value = false
}
async function toggle(row) {
  const status = row.status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE'
  await run(async () => {
    const updated = await setMissionStatus(props.admin, row.id, {
      expected_status: row.status,
      status,
    })
    Object.assign(row, updated)
    emit('loaded', rows.value)
  })
}
const reward = (row) =>
  voucherSummary({
    type: row.reward_type,
    value: row.reward_value,
    max_discount: row.reward_max_discount,
    min_order: row.reward_min_order,
  })
const day = (value) => new Date(value).toLocaleDateString('vi-VN')
// Share of the voucher cap already given, for the bar on capped offers.
const filled = (row) => Math.min(100, Math.round((row.awarded_count / row.max_awards) * 100))
const steps = computed(() => [
  [
    'receipt',
    'Khách hoàn tất đơn',
    props.admin
      ? 'ở bất kỳ gian hàng nào, đạt mức tối thiểu'
      : 'ở gian hàng của bạn, đạt mức tối thiểu',
  ],
  ['clock', 'Hết hạn trả hàng', 'đơn không bị trả lại mới được tính'],
  [
    'ticket',
    'Nhận voucher riêng',
    props.admin
      ? 'voucher toàn sàn, chỉ người nhận dùng được'
      : 'voucher của gian hàng, chỉ người nhận dùng được',
  ],
])
onMounted(load)
defineExpose({ start })
</script>
<template>
  <section v-if="!noShop" class="offers" data-missions>
    <ol class="offers-steps" aria-label="Cách ưu đãi khách hàng hoạt động">
      <li v-for="([icon, title, text], index) in steps" :key="icon">
        <span class="offers-step-icon" aria-hidden="true"><AppIcon :name="icon" :size="18" /></span>
        <span
          ><strong>{{ index + 1 }}. {{ title }}</strong
          ><small>{{ text }}</small></span
        >
      </li>
    </ol>
    <p v-if="error && !open" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="success" class="alert alert-success" role="status">{{ success }}</p>
    <div v-if="!rows.length && !busy" class="offers-empty">
      <span class="offers-empty-icon" aria-hidden="true"><AppIcon name="gift" :size="22" /></span>
      <strong>Chưa có ưu đãi nào</strong>
      <p>Tặng voucher cho khách mua đủ giá trị để họ quay lại mua lần sau.</p>
      <button type="button" class="btn btn-primary" data-offer-first @click="start">
        Tạo ưu đãi đầu tiên
      </button>
    </div>
    <ul v-else class="offers-grid">
      <li
        v-for="row in rows"
        :key="row.id"
        class="offer-card"
        :class="{ 'is-off': row.status !== 'ACTIVE' }"
        :data-mission="row.id"
      >
        <div class="offer-card-head">
          <strong class="offer-card-title">{{ row.title }}</strong>
          <StatusBadge :status="row.status" />
        </div>
        <div class="offer-deal">
          <span class="offer-deal-when">
            <small>Khách mua từ</small>
            <strong>{{ formatPrice(row.min_order_amount) }}</strong>
          </span>
          <AppIcon name="arrow-right" :size="16" class="offer-deal-arrow" aria-hidden="true" />
          <span class="offer-deal-gift">
            <small>Tặng voucher</small>
            <strong>{{ reward(row) }}</strong>
          </span>
        </div>
        <p class="offer-meta">
          <AppIcon name="clock" :size="14" aria-hidden="true" /> Dùng trong
          {{ row.valid_days }} ngày · đơn hoàn tất {{ day(row.starts_at) }} – {{ day(row.ends_at) }}
        </p>
        <div class="offer-given" data-mission-given>
          <span
            >Đã tặng <strong>{{ row.awarded_count }}</strong
            >{{ row.max_awards ? ` / ${row.max_awards} voucher` : ' voucher' }}</span
          >
          <div
            v-if="row.max_awards"
            class="offer-bar"
            role="progressbar"
            :aria-valuenow="row.awarded_count"
            aria-valuemin="0"
            :aria-valuemax="row.max_awards"
            aria-label="Số voucher đã tặng"
          >
            <span :style="{ width: `${filled(row)}%` }"></span>
          </div>
        </div>
        <div class="offer-card-foot">
          <span v-if="admin" class="offer-owner">
            <AppIcon :name="row.shop ? 'store' : 'tag'" :size="14" aria-hidden="true" />
            {{ row.shop ? row.shop.name : 'Toàn sàn' }}
          </span>
          <button
            v-if="!admin || row.scope === 'PLATFORM'"
            type="button"
            class="btn btn-sm ms-auto"
            :class="row.status === 'ACTIVE' ? 'btn-outline-secondary' : 'btn-outline-primary'"
            :disabled="busy"
            data-toggle-mission
            @click="toggle(row)"
          >
            {{ row.status === 'ACTIVE' ? 'Tạm dừng' : 'Bật lại' }}
          </button>
          <span v-else class="small text-muted ms-auto">Chỉ xem</span>
        </div>
      </li>
    </ul>
    <AccessibleDialog
      v-if="open"
      id="offer-dialog"
      class="offer-dialog"
      title="Tạo ưu đãi khách hàng"
      :description="
        admin
          ? 'Khách hoàn tất đơn đạt mức tối thiểu ở bất kỳ gian hàng nào sẽ nhận voucher toàn sàn cho lần mua sau.'
          : 'Khách hoàn tất đơn ở gian hàng của bạn đạt mức tối thiểu sẽ nhận voucher của gian hàng cho lần mua sau.'
      "
      :busy="busy"
      @dismiss="open = false"
    >
      <form id="offer-form" class="offer-form" @submit.prevent="create">
        <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
        <div class="offer-field is-wide">
          <label class="form-label" for="mission-title">Tên ưu đãi</label>
          <input
            id="mission-title"
            v-model="form.title"
            class="form-control"
            required
            minlength="3"
            maxlength="120"
            placeholder="Ví dụ: Mua từ 300k, lần sau giảm 20k"
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-min">Đơn tối thiểu để nhận (₫)</label>
          <input
            id="mission-min"
            v-model="form.min_order_amount"
            class="form-control"
            inputmode="numeric"
            required
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-type">Loại voucher tặng</label>
          <select id="mission-type" v-model="form.reward_type" class="form-select">
            <option value="FIXED">Giảm số tiền</option>
            <option value="PERCENT">Giảm theo %</option>
          </select>
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-value">{{
            form.reward_type === 'PERCENT' ? 'Phần trăm giảm' : 'Số tiền giảm (₫)'
          }}</label>
          <input
            id="mission-value"
            v-model="form.reward_value"
            class="form-control"
            inputmode="numeric"
            required
          />
        </div>
        <div v-if="form.reward_type === 'PERCENT'" class="offer-field">
          <label class="form-label" for="mission-max">Giảm tối đa (₫, không bắt buộc)</label>
          <input
            id="mission-max"
            v-model="form.reward_max_discount"
            class="form-control"
            inputmode="numeric"
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-reward-min">Voucher dùng cho đơn từ (₫)</label>
          <input
            id="mission-reward-min"
            v-model="form.reward_min_order"
            class="form-control"
            inputmode="numeric"
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-days">Hạn dùng voucher (ngày)</label>
          <input
            id="mission-days"
            v-model="form.valid_days"
            type="number"
            min="1"
            max="365"
            class="form-control"
            required
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-cap">Số voucher tối đa (không bắt buộc)</label>
          <input
            id="mission-cap"
            v-model="form.max_awards"
            type="number"
            min="1"
            class="form-control"
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-start">Áp dụng cho đơn hoàn tất từ</label>
          <input
            id="mission-start"
            v-model="form.starts_at"
            type="date"
            class="form-control"
            required
          />
        </div>
        <div class="offer-field">
          <label class="form-label" for="mission-end">Đến</label>
          <input
            id="mission-end"
            v-model="form.ends_at"
            type="date"
            class="form-control"
            required
          />
        </div>
        <p
          v-for="(messages, field) in errors"
          :key="field"
          class="offer-field is-wide text-danger small mb-0"
        >
          {{ messages.join(' ') }}
        </p>
      </form>
      <template #footer>
        <div class="d-flex justify-content-end gap-2">
          <button
            type="button"
            class="btn btn-outline-secondary"
            :disabled="busy"
            @click="open = false"
          >
            Hủy
          </button>
          <button type="submit" form="offer-form" class="btn btn-primary" :disabled="busy">
            {{ busy ? 'Đang tạo…' : 'Tạo ưu đãi' }}
          </button>
        </div>
      </template>
    </AccessibleDialog>
  </section>
</template>
<style scoped>
.offers {
  display: grid;
  gap: var(--space-4);
}
.offers-steps {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-3);
  margin: 0;
  padding: var(--space-3) var(--space-4);
  list-style: none;
  background: var(--primary-soft);
  border-radius: var(--radius-md);
}
.offers-steps li {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
  min-width: 0;
}
.offers-steps strong,
.offers-steps small {
  display: block;
}
.offers-steps small {
  color: var(--muted);
}
.offers-step-icon {
  display: inline-grid;
  flex: none;
  width: 2.25rem;
  height: 2.25rem;
  place-items: center;
  color: var(--primary);
  background: var(--surface);
  border-radius: var(--radius-pill);
}
.offers-empty {
  display: grid;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-8) var(--space-4);
  text-align: center;
  border: 1px dashed var(--border);
  border-radius: var(--radius-md);
}
.offers-empty p {
  max-width: 28rem;
  margin: 0;
  color: var(--muted);
}
.offers-empty-icon {
  display: inline-grid;
  width: 3rem;
  height: 3rem;
  place-items: center;
  color: var(--primary);
  background: var(--primary-soft);
  border-radius: var(--radius-pill);
}
.offers-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(17.5rem, 1fr));
  gap: var(--space-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.offer-card {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-4);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-card);
}
.offer-card.is-off {
  background: var(--surface-2);
}
.offer-card.is-off .offer-deal {
  opacity: 0.65;
}
.offer-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-2);
}
.offer-card-title {
  min-width: 0;
  overflow-wrap: anywhere;
}
.offer-deal {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  gap: var(--space-2);
  padding: var(--space-3);
  background: var(--surface-2);
  border-radius: var(--radius-sm);
}
.offer-deal small {
  display: block;
  color: var(--muted);
}
.offer-deal strong {
  display: block;
  font-family: var(--font-money);
}
.offer-deal-gift strong {
  font-family: inherit;
  color: var(--primary);
}
.offer-deal-arrow {
  color: var(--muted);
}
.offer-meta {
  display: flex;
  align-items: center;
  gap: var(--space-1);
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.offer-given {
  display: grid;
  gap: var(--space-1);
  font-size: var(--font-size-small);
}
.offer-bar {
  height: 0.375rem;
  overflow: hidden;
  background: var(--surface-2);
  border-radius: var(--radius-pill);
}
.offer-bar span {
  display: block;
  height: 100%;
  background: var(--primary);
  border-radius: inherit;
}
.offer-card-foot {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin-top: auto;
  padding-top: var(--space-3);
  border-top: 1px solid var(--border);
}
.offer-owner {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  min-width: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.offer-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3) var(--space-4);
}
.offer-form > .alert,
.offer-field.is-wide {
  grid-column: 1 / -1;
}
@media (max-width: 767px) {
  .offers-steps {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 575px) {
  .offer-form {
    grid-template-columns: 1fr;
  }
}
</style>
<style>
.ui-dialog-backdrop.offer-dialog .ui-dialog {
  width: min(44rem, 100%);
}
</style>

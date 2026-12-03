<!-- Quản lý nhiệm vụ nhận voucher. -->
<script setup>
import { onMounted, reactive, ref } from 'vue'
import AppIcon from './ui/AppIcon.vue'
import StatusBadge from './ui/StatusBadge.vue'
import { createMission, listMissions, setMissionStatus } from '../api/voucher.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice, voucherSummary } from '../composables/productPresentation'

// Missions: "complete an order of at least X and get a voucher for a later order". The seller's missions
// reward orders at their shop; an administrator's reward any order. Rewards are given after the return window.
const props = defineProps({ admin: Boolean })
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
async function load() {
  await run(async () => {
    try {
      rows.value = await listMissions(props.admin)
    } catch (failure) {
      if (props.admin || failure.response?.status !== 404) throw failure
      noShop.value = true
    }
  })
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
    rows.value = await listMissions(props.admin)
  }, 'Đã tạo nhiệm vụ.')
  if (ok) {
    Object.assign(form, blank())
    open.value = false
  }
}
async function toggle(row) {
  const status = row.status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE'
  await run(async () => {
    const updated = await setMissionStatus(props.admin, row.id, {
      expected_status: row.status,
      status,
    })
    Object.assign(row, updated)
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
onMounted(load)
</script>
<template>
  <section v-if="!noShop" class="workspace-panel mt-4 missions" data-missions>
    <div class="workspace-panel-heading">
      <h2 class="h5 m-0"><AppIcon name="star" :size="18" /> Nhiệm vụ tặng voucher</h2>
      <button type="button" class="btn btn-sm btn-primary ms-auto" @click="open = !open">
        {{ open ? 'Đóng' : '+ Tạo nhiệm vụ' }}
      </button>
    </div>
    <p class="text-secondary small">
      {{
        admin
          ? 'Người mua hoàn tất đơn đạt giá trị tối thiểu (ở bất kỳ gian hàng nào) sẽ nhận voucher toàn sàn cho lần mua sau.'
          : 'Người mua hoàn tất đơn ở gian hàng của bạn đạt giá trị tối thiểu sẽ nhận voucher của gian hàng cho lần mua sau.'
      }}
      Voucher được tặng sau khi hết hạn trả hàng của đơn, chỉ người nhận mới dùng được.
    </p>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="success" class="alert alert-success" role="status">{{ success }}</p>
    <form v-if="open" class="missions-form" @submit.prevent="create">
      <label class="form-label" for="mission-title">Tên nhiệm vụ</label>
      <input
        id="mission-title"
        v-model="form.title"
        class="form-control"
        required
        minlength="3"
        maxlength="120"
        placeholder="Ví dụ: Mua từ 300k, lần sau giảm 20k"
      />
      <div class="row g-2 mt-1">
        <div class="col-sm-6">
          <label class="form-label" for="mission-min">Đơn tối thiểu để nhận (₫)</label>
          <input
            id="mission-min"
            v-model="form.min_order_amount"
            class="form-control"
            inputmode="numeric"
            required
          />
        </div>
        <div class="col-sm-6">
          <label class="form-label" for="mission-type">Loại voucher thưởng</label>
          <select id="mission-type" v-model="form.reward_type" class="form-select">
            <option value="FIXED">Giảm số tiền</option>
            <option value="PERCENT">Giảm theo %</option>
          </select>
        </div>
        <div class="col-sm-6">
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
        <div v-if="form.reward_type === 'PERCENT'" class="col-sm-6">
          <label class="form-label" for="mission-max">Giảm tối đa (₫, không bắt buộc)</label>
          <input
            id="mission-max"
            v-model="form.reward_max_discount"
            class="form-control"
            inputmode="numeric"
          />
        </div>
        <div class="col-sm-6">
          <label class="form-label" for="mission-reward-min">Voucher dùng cho đơn từ (₫)</label>
          <input
            id="mission-reward-min"
            v-model="form.reward_min_order"
            class="form-control"
            inputmode="numeric"
          />
        </div>
        <div class="col-sm-6">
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
        <div class="col-sm-6">
          <label class="form-label" for="mission-cap">Số voucher tối đa (không bắt buộc)</label>
          <input
            id="mission-cap"
            v-model="form.max_awards"
            type="number"
            min="1"
            class="form-control"
          />
        </div>
        <div class="col-sm-6">
          <label class="form-label" for="mission-start">Áp dụng cho đơn hoàn tất từ</label>
          <input
            id="mission-start"
            v-model="form.starts_at"
            type="date"
            class="form-control"
            required
          />
        </div>
        <div class="col-sm-6">
          <label class="form-label" for="mission-end">Đến</label>
          <input
            id="mission-end"
            v-model="form.ends_at"
            type="date"
            class="form-control"
            required
          />
        </div>
      </div>
      <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-1 mt-2">
        {{ messages.join(' ') }}
      </p>
      <button class="btn btn-primary mt-3" :disabled="busy">Tạo nhiệm vụ</button>
    </form>
    <p v-if="!rows.length && !busy" class="mb-0">Chưa có nhiệm vụ nào.</p>
    <ul v-else class="missions-list">
      <li v-for="row in rows" :key="row.id" :data-mission="row.id">
        <div>
          <strong>{{ row.title }}</strong>
          <StatusBadge :status="row.status" class="ms-2" />
          <span class="d-block small">
            Đơn từ {{ formatPrice(row.min_order_amount) }} → {{ reward(row) }}, dùng trong
            {{ row.valid_days }} ngày
          </span>
          <span class="d-block small text-secondary">
            {{ day(row.starts_at) }} – {{ day(row.ends_at) }} · Đã tặng {{ row.awarded_count
            }}{{ row.max_awards ? ` / ${row.max_awards}` : ''
            }}<template v-if="admin && row.shop"> · {{ row.shop.name }}</template>
          </span>
        </div>
        <button
          v-if="!admin || row.scope === 'PLATFORM'"
          type="button"
          class="btn btn-sm"
          :class="row.status === 'ACTIVE' ? 'btn-outline-secondary' : 'btn-outline-primary'"
          :disabled="busy"
          data-toggle-mission
          @click="toggle(row)"
        >
          {{ row.status === 'ACTIVE' ? 'Tạm dừng' : 'Bật lại' }}
        </button>
      </li>
    </ul>
  </section>
</template>
<style scoped>
.missions-form {
  margin-bottom: var(--space-3);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
.missions-list {
  display: grid;
  gap: var(--space-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.missions-list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
</style>

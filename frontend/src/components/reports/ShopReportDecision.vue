<!-- Bối cảnh và quyết định một tố cáo gian hàng (quản trị viên). -->
<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { decideReport, reportContext } from '../../api/report.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'
import { orderStatusLabels, returnStatusLabels, returnReasonLabels } from '../../utils/labels'
import { reportReasons, reportStatuses } from '../../utils/reportPresentation'

// What the administrator needs before deciding: the reporter's order (the listing as it was sold), the
// return, the order log, the messages between the two sides and the shop's earlier reports and sanctions.
// The decision is one of: dismiss, warn, demote N days, remove the trusted badge N days, hide N days, lock.
const props = defineProps({ report: { type: Object, required: true } })
const emit = defineEmits(['decided'])

const DECISIONS = {
  DISMISS: 'Bác tố cáo',
  WARNING: 'Cảnh cáo',
  DEMOTE: 'Giảm đề xuất',
  REMOVE_BADGE: 'Gỡ huy hiệu uy tín',
  HIDE: 'Tạm ẩn gian hàng',
  LOCK: 'Khóa gian hàng',
}
const TIMED = ['DEMOTE', 'REMOVE_BADGE', 'HIDE']
const context = ref(null)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const form = reactive({ decision: '', reason: '', days: 7 })
const open = computed(() => ['PENDING', 'IN_REVIEW'].includes(props.report.status))
const timed = computed(() => TIMED.includes(form.decision))
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
const side = { reporter: 'Người tố cáo', shop: 'Gian hàng', other: 'Khác' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    context.value = await reportContext(props.report.id)
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    loading.value = false
  }
}
async function submit() {
  if (busy.value || !form.decision) return
  busy.value = true
  error.value = ''
  try {
    const data = {
      expected_status: props.report.status,
      decision: form.decision,
      reason: form.reason.trim(),
    }
    if (timed.value) data.days = Number(form.days)
    const result = await decideReport(props.report.id, data)
    Object.assign(form, { decision: '', reason: '', days: 7 })
    emit('decided', result)
    await load()
  } catch (failure) {
    error.value =
      failure.response?.status === 409
        ? 'Tố cáo đã được xử lý hoặc gian hàng đã thay đổi. Vui lòng tải lại.'
        : domainError(failure)
  } finally {
    busy.value = false
  }
}
watch(() => props.report.id, load, { immediate: true })
</script>
<template>
  <section class="shop-report" aria-label="Bối cảnh tố cáo gian hàng" data-shop-report>
    <p v-if="loading" class="text-muted small">Đang tải bối cảnh…</p>
    <div v-if="report.evidence?.length" class="shop-report-evidence" aria-label="Ảnh bằng chứng">
      <a
        v-for="(url, index) in report.evidence"
        :key="url"
        :href="url"
        target="_blank"
        rel="noopener"
        ><img :src="url" :alt="`Ảnh bằng chứng ${index + 1}`" loading="lazy"
      /></a>
    </div>
    <template v-if="context?.shop">
      <p class="mb-2">
        Gian hàng <strong>{{ context.shop.name }}</strong>
        <span v-if="context.shop.is_trusted" class="badge text-bg-success ms-1">Uy tín</span>
        <span v-if="context.shop.hidden" class="badge text-bg-secondary ms-1">Đang ẩn</span>
        <span v-if="context.shop.demoted" class="badge text-bg-warning ms-1"
          >Đang giảm đề xuất</span
        >
      </p>
      <details v-if="context.order" open class="shop-report-block">
        <summary>
          Đơn {{ context.order.code }} ·
          {{ orderStatusLabels[context.order.status] || context.order.status }}
        </summary>
        <ul class="list-unstyled mb-1 small">
          <li v-for="item in context.order.items" :key="item.product_id">
            {{ item.name }} × {{ item.quantity }} · {{ formatPrice(item.price) }}
          </li>
        </ul>
        <p class="small mb-0">
          Tổng {{ formatPrice(context.order.total) }} · đặt {{ date(context.order.created_at) }}
        </p>
      </details>
      <details v-if="context.return" open class="shop-report-block">
        <summary>
          Yêu cầu trả hàng ·
          {{ returnStatusLabels[context.return.status] || context.return.status }}
        </summary>
        <p class="small mb-1">
          {{ returnReasonLabels[context.return.reason] || context.return.reason }}:
          {{ context.return.description }}
        </p>
        <p v-if="context.return.seller_note" class="small mb-0">
          Người bán: {{ context.return.seller_note }}
        </p>
      </details>
      <details v-if="context.log?.length" class="shop-report-block">
        <summary>Nhật ký đơn ({{ context.log.length }})</summary>
        <ol class="small mb-0">
          <li v-for="(row, index) in context.log" :key="index">
            {{ date(row.at) }} · {{ row.action }} {{ row.from ? row.from + ' → ' : '' }}{{ row.to }}
            <span v-if="row.reason" class="text-muted">· {{ row.reason }}</span>
          </li>
        </ol>
      </details>
      <details v-if="context.messages?.length" class="shop-report-block">
        <summary>Tin nhắn hai bên ({{ context.messages.length }})</summary>
        <ul class="list-unstyled small mb-0">
          <li v-for="(message, index) in context.messages" :key="index">
            <strong>{{ side[message.from] }}:</strong> {{ message.body }}
            <span class="text-muted">· {{ date(message.at) }}</span>
          </li>
        </ul>
      </details>
      <details class="shop-report-block">
        <summary>
          Lịch sử: {{ context.reports.length }} tố cáo khác · {{ context.sanctions.length }} chế tài
        </summary>
        <ul class="list-unstyled small mb-0">
          <li v-for="row in context.reports" :key="`r${row.id}`">
            Tố cáo #{{ row.id }} · {{ reportReasons[row.reason] || row.reason }} ·
            {{ reportStatuses[row.status] || row.status }} ·
            {{ date(row.created_at) }}
          </li>
          <li v-for="row in context.sanctions" :key="`s${row.id}`">
            {{ DECISIONS[row.type] }} · {{ date(row.starts_at) }}
            <template v-if="row.ends_at"> → {{ date(row.ends_at) }}</template>
            · {{ row.in_force ? 'đang hiệu lực' : 'đã kết thúc' }}
          </li>
        </ul>
      </details>
    </template>
    <p v-if="!open && report.admin_note" class="mt-2">
      <strong>Lý do quyết định:</strong> {{ report.admin_note }}
    </p>
    <p v-if="error" class="text-danger small" role="alert">{{ error }}</p>
    <form v-if="open" class="border-top pt-3 mt-3" @submit.prevent="submit">
      <fieldset class="mb-2">
        <legend class="form-label">Quyết định</legend>
        <label v-for="(label, value) in DECISIONS" :key="value" class="d-block">
          <input v-model="form.decision" type="radio" name="decision" :value="value" required />
          {{ label }}
        </label>
      </fieldset>
      <template v-if="timed">
        <label for="shop-report-days" class="form-label">Số ngày</label>
        <input
          id="shop-report-days"
          v-model="form.days"
          type="number"
          min="1"
          max="365"
          class="form-control mb-2"
          required
        />
      </template>
      <label for="shop-report-reason" class="form-label">Lý do (gửi cho hai bên)</label>
      <textarea
        id="shop-report-reason"
        v-model="form.reason"
        class="form-control mb-2"
        rows="3"
        minlength="5"
        maxlength="1000"
        required
      />
      <p
        v-if="form.decision && form.decision !== 'DISMISS' && form.decision !== 'WARNING'"
        class="small text-muted"
      >
        Gian hàng được kháng nghị chế tài này một lần.
      </p>
      <button class="btn btn-primary" :disabled="busy || !form.decision">
        {{ busy ? 'Đang lưu…' : 'Xác nhận quyết định' }}
      </button>
    </form>
  </section>
</template>
<style scoped>
.shop-report-block {
  border: 1px solid var(--bs-border-color);
  border-radius: var(--bs-border-radius);
  padding: var(--space-2) var(--space-3);
  margin-bottom: var(--space-2);
}
.shop-report-block summary {
  font-weight: 600;
}
.shop-report-evidence {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
.shop-report-evidence img {
  width: 88px;
  height: 88px;
  object-fit: cover;
  border-radius: var(--bs-border-radius);
}
</style>

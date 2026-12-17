<!-- Khung gửi kháng nghị khi gian hàng bị khóa. -->
<script setup>
import { onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import StatusBadge from '../ui/StatusBadge.vue'
import { useFeedback } from '../../composables/useFeedback'
import { getShopAppeal, submitShopAppeal } from '../../api/shopAppeal.api'
import { reportReasons, reportTypes } from '../../utils/reportPresentation'

// For the owner of a suspended shop: why it was closed, which reports were upheld, and a way to ask an
// administrator to reopen it once the problem is fixed.
const emit = defineEmits(['reopened'])
const info = ref(null)
const message = ref('')
const { busy, error, errors, success, run } = useFeedback()
const appealStatus = {
  PENDING: 'Đang chờ xem xét',
  APPROVED: 'Đã mở lại',
  REJECTED: 'Chưa chấp nhận',
}
const tone = { PENDING: 'PENDING', APPROVED: 'ACTIVE', REJECTED: 'REJECTED' }
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
async function load() {
  await run(async () => {
    info.value = await getShopAppeal()
    if (info.value.shop_status === 'ACTIVE') emit('reopened')
  })
}
async function send() {
  const ok = await run(async () => {
    await submitShopAppeal(message.value)
    info.value = await getShopAppeal()
  }, 'Đã gửi yêu cầu mở lại. Quản trị viên sẽ xem xét và báo kết quả cho bạn.')
  if (ok) message.value = ''
}
onMounted(load)
</script>
<template>
  <section class="workspace-panel shop-appeal" data-shop-appeal>
    <div class="workspace-panel-heading">
      <h2 class="h5 m-0"><AppIcon name="unlock" :size="18" /> Mở lại gian hàng</h2>
    </div>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="success" class="alert alert-success" role="status">{{ success }}</p>
    <template v-if="info">
      <p class="mb-2">
        Gian hàng đang bị khóa nên mọi tin đăng bị ẩn khỏi sàn. Hãy khắc phục các vi phạm dưới đây
        (gỡ hoặc sửa tin, bổ sung giấy tờ…) rồi gửi yêu cầu mở lại.
      </p>
      <p v-if="info.moderation_reason" class="mb-2">
        <strong>Lý do khóa:</strong> {{ info.moderation_reason }}
      </p>
      <div v-if="info.violations.length" class="mb-3">
        <strong>Báo cáo vi phạm đã được xác nhận</strong>
        <ul class="shop-appeal-list">
          <li v-for="item in info.violations" :key="item.id">
            {{ reportReasons[item.reason] || item.reason }} ·
            {{ reportTypes[item.target_type] || '' }} “{{ item.target_name }}”
            <small class="text-secondary">{{ date(item.handled_at) }}</small>
          </li>
        </ul>
      </div>

      <form v-if="info.can_appeal" @submit.prevent="send">
        <label class="form-label" for="shop-appeal-message">Bạn đã khắc phục những gì?</label>
        <textarea
          id="shop-appeal-message"
          v-model="message"
          class="form-control"
          rows="4"
          minlength="20"
          maxlength="2000"
          required
          placeholder="Ví dụ: đã gỡ 3 tin bị báo cáo hàng giả, bổ sung hóa đơn mua hàng cho các sản phẩm còn lại…"
        />
        <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-1">
          {{ messages.join(' ') }}
        </p>
        <button class="btn btn-primary btn-icon mt-2" :disabled="busy">
          <AppIcon name="send" :size="16" />Gửi yêu cầu mở lại
        </button>
      </form>
      <p
        v-else-if="info.sanctions?.some((s) => s.type === 'LOCK' && s.in_force)"
        class="alert alert-secondary mb-2"
      >
        Gian hàng bị khóa theo một chế tài: hãy kháng nghị ở mục “Chế tài của gian hàng”.
      </p>
      <p v-else-if="info.appeals[0]?.status === 'PENDING'" class="alert alert-info mb-2">
        Yêu cầu của bạn đang chờ quản trị viên xem xét.
      </p>
      <p v-else-if="info.next_appeal_at" class="alert alert-secondary mb-2">
        Bạn có thể gửi lại yêu cầu từ {{ date(info.next_appeal_at) }}.
      </p>

      <div v-if="info.appeals.length" class="mt-3">
        <strong>Các yêu cầu đã gửi</strong>
        <article v-for="appeal in info.appeals" :key="appeal.id" class="shop-appeal-item">
          <div class="d-flex gap-2 align-items-center">
            <StatusBadge :status="tone[appeal.status]" :label="appealStatus[appeal.status]" />
            <small class="text-secondary">{{ date(appeal.created_at) }}</small>
          </div>
          <p class="mb-1">{{ appeal.message }}</p>
          <p v-if="appeal.admin_note" class="mb-0 small">
            <AppIcon name="shield" :size="14" /> Quản trị viên: {{ appeal.admin_note }}
          </p>
        </article>
      </div>
    </template>
  </section>
</template>
<style scoped>
.shop-appeal-list {
  margin: var(--space-1) 0 0;
  padding-left: 1.2rem;
}
.shop-appeal-item {
  margin-top: var(--space-2);
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  white-space: pre-line;
}
</style>

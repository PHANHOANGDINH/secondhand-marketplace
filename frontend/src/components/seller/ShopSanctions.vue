<!-- Chế tài của gian hàng và kháng nghị từng chế tài. -->
<script setup>
import { onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { useFeedback } from '../../composables/useFeedback'
import { getShopAppeal, submitShopAppeal } from '../../api/shopAppeal.api'

// Sanctions an administrator set after a report: each one, while in force, may be appealed once (a warning
// is a record only). An upheld appeal lifts it; timed ones end by themselves.
const emit = defineEmits(['changed'])
const sanctions = ref([])
const open = ref('')
const messages = reactive({})
const { busy, error, errors, success, run } = useFeedback()
const TYPES = {
  WARNING: 'Cảnh cáo',
  DEMOTE: 'Giảm đề xuất',
  REMOVE_BADGE: 'Gỡ huy hiệu uy tín',
  HIDE: 'Tạm ẩn gian hàng',
  LOCK: 'Khóa gian hàng',
}
const EFFECTS = {
  WARNING: 'Ghi nhận vi phạm, không ảnh hưởng việc bán.',
  DEMOTE: 'Tin đăng xếp sau trong gợi ý và trợ lý không giới thiệu gian hàng.',
  REMOVE_BADGE: 'Gian hàng không mang huy hiệu uy tín.',
  HIDE: 'Gian hàng và tin đăng tạm ẩn khỏi sàn, không nhận đơn mới.',
  LOCK: 'Gian hàng bị khóa, mọi tin đăng bị ẩn.',
}
const APPEALS = {
  PENDING: 'Kháng nghị đang chờ xem xét',
  APPROVED: 'Kháng nghị được chấp nhận',
  REJECTED: 'Kháng nghị không được chấp nhận',
}
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''

async function load() {
  await run(async () => {
    sanctions.value = (await getShopAppeal()).sanctions || []
  })
}
async function send(sanction) {
  const ok = await run(async () => {
    await submitShopAppeal(messages[sanction.id] || '', sanction.id)
    await load()
  }, 'Đã gửi kháng nghị. Quản trị viên sẽ xem xét và báo kết quả cho bạn.')
  if (ok) {
    open.value = ''
    messages[sanction.id] = ''
    emit('changed')
  }
}
onMounted(load)
</script>
<template>
  <section v-if="sanctions.length" class="workspace-panel shop-sanctions" data-shop-sanctions>
    <div class="workspace-panel-heading">
      <h2 class="h5 m-0"><AppIcon name="shield" :size="18" /> Chế tài của gian hàng</h2>
    </div>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="success" class="alert alert-success" role="status">{{ success }}</p>
    <article
      v-for="sanction in sanctions"
      :key="sanction.id"
      class="shop-sanction"
      :data-sanction="sanction.id"
    >
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <strong>{{ TYPES[sanction.type] || sanction.type }}</strong>
        <span class="badge" :class="sanction.in_force ? 'text-bg-warning' : 'text-bg-secondary'">{{
          sanction.in_force
            ? 'Đang áp dụng'
            : sanction.type === 'WARNING'
              ? 'Đã ghi nhận'
              : 'Đã kết thúc'
        }}</span>
        <small class="text-secondary"
          >Từ {{ date(sanction.starts_at)
          }}<template v-if="sanction.ends_at"> đến {{ date(sanction.ends_at) }}</template></small
        >
      </div>
      <p class="mb-1 small">{{ EFFECTS[sanction.type] }}</p>
      <p class="mb-1"><strong>Lý do:</strong> {{ sanction.reason }}</p>
      <p v-if="sanction.lift_reason" class="mb-1 small text-secondary">
        Đã gỡ: {{ sanction.lift_reason }}
      </p>
      <p v-if="sanction.appeal" class="mb-1 small">
        {{ APPEALS[sanction.appeal.status]
        }}<template v-if="sanction.appeal.admin_note"> · {{ sanction.appeal.admin_note }}</template>
      </p>
      <button
        v-if="sanction.can_appeal && open !== sanction.id"
        type="button"
        class="btn btn-sm btn-outline-primary"
        @click="open = sanction.id"
      >
        Kháng nghị
      </button>
      <form v-if="open === sanction.id" class="mt-2" @submit.prevent="send(sanction)">
        <label class="form-label" :for="`sanction-appeal-${sanction.id}`"
          >Vì sao chế tài này chưa đúng, hoặc bạn đã khắc phục gì? (chỉ gửi được một lần)</label
        >
        <textarea
          :id="`sanction-appeal-${sanction.id}`"
          v-model="messages[sanction.id]"
          class="form-control"
          rows="3"
          minlength="20"
          maxlength="2000"
          required
        />
        <p v-for="(list, field) in errors" :key="field" class="text-danger small mb-1">
          {{ list.join(' ') }}
        </p>
        <div class="d-flex gap-2 mt-2">
          <button class="btn btn-sm btn-primary" :disabled="busy">Gửi kháng nghị</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" @click="open = ''">
            Hủy
          </button>
        </div>
      </form>
    </article>
  </section>
</template>
<style scoped>
.shop-sanction {
  margin-top: var(--space-2);
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
</style>

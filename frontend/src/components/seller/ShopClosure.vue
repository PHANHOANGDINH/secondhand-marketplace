<!-- Người bán: đóng hoặc mở lại gian hàng (trong trang Thu nhập). -->
<script setup>
import { computed, ref } from 'vue'
import { closeShop, reopenShop } from '../../api/finance.api'
import { domainError } from '../../api/domain.api'

// Closing needs no open order, return or auction; it hides the shop and its listings. Reopening is free.
const props = defineProps({ data: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const busy = ref(false),
  error = ref(''),
  notice = ref(''),
  reason = ref(''),
  confirming = ref(false)
const shop = computed(() => props.data.shop)
const left = computed(() => props.data.unfinished || { orders: 0, returns: 0, auctions: 0 })
const busyWork = computed(() => left.value.orders + left.value.returns + left.value.auctions > 0)
const day = (value) => (value ? new Date(value).toLocaleDateString('vi-VN') : '')

async function act(task, done) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    notice.value = done
    emit('changed')
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
const close = () =>
  act(async () => {
    await closeShop(reason.value.trim())
    confirming.value = false
    reason.value = ''
  }, 'Đã đóng gian hàng.')
const reopen = () => act(reopenShop, 'Gian hàng đã mở lại.')
</script>
<template>
  <section class="workspace-panel mt-4" data-shop-closure>
    <h2 class="h5">Đóng hoặc mở lại gian hàng</h2>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
    <template v-if="shop.status === 'CLOSED'">
      <p class="small" data-shop-closed>
        Gian hàng đã đóng ngày {{ day(shop.closed_at) }}. Mở lại lúc nào cũng được, không mất phí.
      </p>
      <button
        type="button"
        class="btn btn-primary"
        :disabled="busy"
        data-shop-reopen
        @click="reopen"
      >
        Mở lại gian hàng
      </button>
    </template>
    <template v-else-if="shop.status === 'ACTIVE'">
      <p v-if="busyWork" class="small text-secondary" data-shop-open-work>
        Chưa đóng được: còn {{ left.orders }} đơn, {{ left.returns }} yêu cầu trả hàng và
        {{ left.auctions }} phiên đấu giá chưa xong.
      </p>
      <p v-else class="small text-secondary">
        Đóng gian hàng sẽ ẩn gian hàng và mọi tin đang bán. Tiền bán hàng sàn còn giữ vẫn được
        chuyển cho bạn.
      </p>
      <button
        v-if="!confirming"
        type="button"
        class="btn btn-outline-danger"
        :disabled="busy || busyWork"
        data-shop-close
        @click="confirming = true"
      >
        Đóng gian hàng
      </button>
      <form v-else data-shop-close-form @submit.prevent="close">
        <label for="close-reason" class="form-label small">Lý do đóng gian hàng</label>
        <textarea
          id="close-reason"
          v-model="reason"
          class="form-control mb-2"
          rows="2"
          minlength="5"
          maxlength="500"
          required
        ></textarea>
        <div class="d-flex gap-2">
          <button
            type="button"
            class="btn btn-outline-secondary"
            :disabled="busy"
            @click="confirming = false"
          >
            Hủy bỏ
          </button>
          <button type="submit" class="btn btn-danger" :disabled="busy || reason.trim().length < 5">
            Xác nhận đóng gian hàng
          </button>
        </div>
      </form>
    </template>
  </section>
</template>

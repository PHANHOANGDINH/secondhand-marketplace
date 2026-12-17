<!-- Nút theo dõi và chia sẻ phiên. -->
<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '../ui/AppIcon.vue'
import { useAuthStore } from '../../stores/auth'
import {
  getAuctionReminder,
  getAuctionWatch,
  remindAuction,
  unremindAuction,
  unwatchAuction,
  watchAuction,
} from '../../api/auction.api'
import { domainError } from '../../api/domain.api'

// "Theo dõi phiên" (reminders before the start and before the end), "Nhắc tôi khi mở" for an auction not open
// yet (15 minutes before and when it opens) and sharing the auction link.
const props = defineProps({
  auctionId: { type: String, required: true },
  title: { type: String, default: '' },
  own: Boolean,
  scheduled: Boolean,
})
const auth = useAuthStore()
const route = useRoute()
const state = ref({ watching: false, watchers_count: 0 })
const reminded = ref(false)
const busy = ref(false)
const note = ref('')
async function load() {
  try {
    state.value = await getAuctionWatch(props.auctionId)
  } catch {
    // The count is a nice-to-have; the auction page works without it.
  }
  if (!props.scheduled || !auth.user) return
  try {
    reminded.value = (await getAuctionReminder(props.auctionId)).reminded
  } catch {
    reminded.value = false
  }
}
async function toggleReminder() {
  busy.value = true
  note.value = ''
  try {
    reminded.value = (
      await (reminded.value ? unremindAuction : remindAuction)(props.auctionId)
    ).reminded
    note.value = reminded.value
      ? 'Bạn sẽ được nhắc 15 phút trước giờ mở và lúc phiên mở.'
      : 'Đã hủy nhắc phiên này.'
  } catch (failure) {
    note.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
async function toggle() {
  busy.value = true
  note.value = ''
  try {
    state.value = await (state.value.watching ? unwatchAuction : watchAuction)(props.auctionId)
    if (state.value.watching)
      note.value = 'Bạn sẽ được nhắc trước khi phiên bắt đầu và trước khi kết thúc.'
  } catch (failure) {
    note.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
async function share() {
  const url = window.location.origin + (route?.fullPath || `/auctions/${props.auctionId}`)
  try {
    if (navigator.share) await navigator.share({ title: props.title || 'Phiên đấu giá', url })
    else {
      await navigator.clipboard.writeText(url)
      note.value = 'Đã chép đường dẫn phiên đấu giá.'
    }
  } catch {
    // Closing the share sheet is not an error.
  }
}
watch(() => [props.auctionId, auth.user?.id, props.scheduled], load, { immediate: true })
</script>
<template>
  <div class="auction-watch" data-auction-watch>
    <RouterLink
      v-if="!auth.user"
      class="btn btn-outline-primary btn-sm btn-icon"
      :to="{ path: '/login', query: { redirect: route?.fullPath || '/' } }"
      ><AppIcon name="bell" :size="16" />Theo dõi phiên</RouterLink
    >
    <button
      v-else-if="!own"
      type="button"
      class="btn btn-sm btn-icon"
      :class="state.watching ? 'btn-primary' : 'btn-outline-primary'"
      :aria-pressed="state.watching"
      :disabled="busy"
      data-watch
      @click="toggle"
    >
      <AppIcon name="bell" :size="16" />{{ state.watching ? 'Đang theo dõi' : 'Theo dõi phiên' }}
    </button>
    <button
      v-if="auth.user && !own && scheduled"
      type="button"
      class="btn btn-sm btn-icon"
      :class="reminded ? 'btn-primary' : 'btn-outline-primary'"
      :aria-pressed="reminded"
      :disabled="busy"
      data-remind
      @click="toggleReminder"
    >
      <AppIcon name="clock" :size="16" />{{ reminded ? 'Đã đặt nhắc' : 'Nhắc tôi khi mở' }}
    </button>
    <button
      type="button"
      class="btn btn-sm btn-outline-secondary btn-icon"
      data-share
      @click="share"
    >
      <AppIcon name="send" :size="16" />Chia sẻ
    </button>
    <span class="small text-secondary" data-watchers
      >{{ state.watchers_count }} người theo dõi</span
    >
    <p v-if="note" class="small mb-0 w-100" role="status">{{ note }}</p>
  </div>
</template>
<style scoped>
.auction-watch {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
</style>

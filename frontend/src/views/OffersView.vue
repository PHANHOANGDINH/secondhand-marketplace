<!-- Danh sách thương lượng giá. -->
<script setup>
import WorkspaceCounts from '../components/lte/WorkspaceCounts.vue'
import { onMounted, ref, watch } from 'vue'
import { listOffers } from '../api/offer.api'
import { useFeedback } from '../composables/useFeedback'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import IconButton from '../components/ui/IconButton.vue'
import OfferCard from '../components/offers/OfferCard.vue'

// Price negotiations: the buyer's own (/my-offers) or the seller's shop (/seller/offers).
const props = defineProps({ seller: Boolean })
const rows = ref(null)
const onlyOpen = ref(true)
const { busy, error, run } = useFeedback()
async function load() {
  await run(async () => {
    rows.value = await listOffers(props.seller, onlyOpen.value ? { open: 1 } : {})
  })
}
function updated(next) {
  const index = rows.value.findIndex((row) => row.id === next.id)
  if (index >= 0) rows.value.splice(index, 1, next)
}
watch(onlyOpen, load)
onMounted(load)
</script>
<template>
  <section>
    <PageHeader
      :title="seller ? 'Thỏa thuận giá' : 'Trả giá của tôi'"
      :eyebrow="seller ? 'Không gian người bán' : 'Tài khoản'"
      :description="
        seller
          ? 'Người mua đề nghị giá cho sản phẩm của bạn. Khi bạn trả lời (đồng ý hoặc đề nghị giá khác), sản phẩm được giữ riêng cho người mua đó 24 giờ để không bị người khác mua mất.'
          : 'Các đề nghị giá bạn đã gửi. Khi giá đã chốt, bấm “Mua với giá đã chốt” để đặt hàng như bình thường; mã giảm giá vẫn dùng được.'
      "
    />
    <WorkspaceCounts
      source="seller"
      :items="[['offers_requiring_action', 'Trả giá chờ trả lời', 'tag', 'primary', null]]"
    />
    <div class="offers-toolbar">
      <div class="btn-group" role="group" aria-label="Lọc thỏa thuận">
        <button
          type="button"
          class="btn btn-sm"
          :class="onlyOpen ? 'btn-primary' : 'btn-outline-primary'"
          :aria-pressed="onlyOpen"
          @click="onlyOpen = true"
        >
          Đang thỏa thuận
        </button>
        <button
          type="button"
          class="btn btn-sm"
          :class="!onlyOpen ? 'btn-primary' : 'btn-outline-primary'"
          :aria-pressed="!onlyOpen"
          @click="onlyOpen = false"
        >
          Tất cả
        </button>
      </div>
      <IconButton
        class="btn btn-outline-secondary btn-sm"
        icon="refresh"
        label="Tải lại"
        :disabled="busy"
        @click="load()"
      />
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <EmptyState
      v-if="rows && !rows.length"
      icon="tag"
      :title="onlyOpen ? 'Chưa có thỏa thuận nào đang diễn ra' : 'Chưa có thỏa thuận giá'"
      :description="
        seller
          ? 'Đề nghị giá của người mua sẽ hiện ở đây.'
          : 'Bấm “Trả giá” ở trang sản phẩm để đề nghị mức giá bạn muốn.'
      "
    />
    <div v-else-if="rows" class="offers-list">
      <OfferCard
        v-for="offer in rows"
        :key="offer.id"
        :offer="offer"
        :role="seller ? 'seller' : 'buyer'"
        @updated="updated"
      />
    </div>
  </section>
</template>
<style scoped>
.offers-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--space-3);
  margin-bottom: var(--space-3);
}
.offers-toolbar .btn {
  min-height: 40px;
}
.offers-list {
  display: grid;
  gap: var(--space-3);
}
</style>

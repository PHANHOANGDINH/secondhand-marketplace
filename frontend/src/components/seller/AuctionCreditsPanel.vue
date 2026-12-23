<!-- Người bán: lượt mở phiên đấu giá (1 lượt miễn phí mỗi tháng, mua thêm từng lượt qua ZaloPay). -->
<script setup>
import { computed } from 'vue'
import { benefitLines, moment, payLabel } from '../../composables/servicePresentation'
import AppIcon from '../ui/AppIcon.vue'

const props = defineProps({
  credits: { type: Object, default: null },
  packages: { type: Array, required: true },
  busy: Boolean,
  disabled: Boolean,
  // The package named in the address (?package=AUCTION_1): shown framed, as the one to buy.
  wanted: { type: String, default: '' },
})
defineEmits(['buy'])
const freeLeft = computed(() => props.credits?.free_left ?? 0)
const paidLeft = computed(() => props.credits?.paid_left ?? 0)
</script>

<template>
  <section class="workspace-panel" aria-labelledby="auction-credits-title" data-auction-credits-panel>
    <div class="workspace-panel-heading">
      <h2 id="auction-credits-title">Lượt mở phiên đấu giá</h2>
    </div>
    <p v-if="credits" data-auction-credits>
      Mỗi tháng gian hàng được mở 1 phiên miễn phí, Mall Bạc thêm 1, Mall Vàng thêm 3 (không cộng dồn).
      <strong>{{ freeLeft ? `Tháng này còn ${freeLeft} lượt miễn phí` : 'Tháng này đã dùng lượt miễn phí' }}</strong
      ><template v-if="paidLeft">
        · còn {{ paidLeft }} lượt đã mua (lượt gần hết hạn nhất dùng đến
        {{ moment(credits.paid_expires_at) }})</template
      >.
    </p>
    <div class="pro-packages">
      <article
        v-for="item in packages"
        :key="item.id"
        class="pro-package"
        :class="{ 'is-wanted': item.code === wanted }"
        :data-package="item.code"
      >
        <h3>{{ item.name }}</h3>
        <ul>
          <li v-for="line in benefitLines(item.benefits)" :key="line">
            <AppIcon name="check" :size="16" />{{ line }}
          </li>
        </ul>
        <button
          type="button"
          class="btn btn-outline-primary"
          :disabled="disabled || busy"
          data-pay-auction-credit
          @click="$emit('buy', { item, listing: null })"
        >
          {{ payLabel(item) }} qua ZaloPay
        </button>
      </article>
    </div>
    <p v-if="!packages.length" class="mb-0">Hiện chưa bán thêm lượt mở phiên.</p>
  </section>
</template>

<style scoped>
.is-wanted {
  outline: 2px solid var(--bs-primary);
  outline-offset: 2px;
}
</style>

<!-- Người bán: gói Gian hàng Mall theo hạng Đồng, Bạc, Vàng (mua, gia hạn, nâng hạng, ảnh bìa, giới thiệu). Báo cáo theo tin ở ProReportPanel. -->
<script setup>
import { computed, ref, watch } from 'vue'
import { removeCover, saveIntroduction, uploadCover } from '../../api/service.api'
import { shrinkPicture } from '../../api/profile.api'
import { useFeedback } from '../../composables/useFeedback'
import { benefitLines, packageLength, payLabel } from '../../composables/servicePresentation'
import AppIcon from '../ui/AppIcon.vue'
import DomainFeedback from '../DomainFeedback.vue'
import ProShopBadge from '../ui/ProShopBadge.vue'

const props = defineProps({
  shop: { type: Object, required: true },
  packages: { type: Array, required: true },
  busy: Boolean,
  disabled: Boolean,
})
defineEmits(['buy'])
const cover = ref(props.shop.cover_url),
  introduction = ref(props.shop.introduction || ''),
  input = ref(null)
const { busy: saving, error, errors, success, run } = useFeedback()
const ranks = { BRONZE: 1, SILVER: 2, GOLD: 3 }
const rank = (tier) => ranks[tier] || ranks.BRONZE
// The packages by tier, Đồng first; each tier keeps the order the admin set.
const tiers = computed(() =>
  Object.keys(ranks)
    .map((tier) => ({
      tier,
      items: props.packages.filter((item) => rank(item.mall_tier) === rank(tier)),
    }))
    .filter((group) => group.items.length),
)
/** "Gia hạn 30 ngày:" for the running tier, "Nâng hạng:" above it, nothing otherwise. */
function action(item) {
  if (!props.shop.is_pro) return ''
  const mine = rank(props.shop.mall_tier),
    theirs = rank(item.mall_tier)
  if (theirs === mine) return `Gia hạn ${packageLength(item)}:`
  return theirs > mine ? 'Nâng hạng:' : ''
}
watch(
  () => props.shop,
  (shop) => {
    cover.value = shop.cover_url
    introduction.value = shop.introduction || ''
  },
)
const save = () =>
  run(async () => {
    introduction.value =
      (await saveIntroduction(introduction.value.trim() || null)).introduction || ''
  }, 'Đã lưu phần giới thiệu.')
async function picked(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  await run(async () => {
    cover.value = (await uploadCover(await shrinkPicture(file, 1500, 500))).cover_url
  }, 'Đã đổi ảnh bìa.')
}
const clearCover = () =>
  run(async () => {
    cover.value = (await removeCover()).cover_url
  }, 'Đã xóa ảnh bìa.')
</script>
<template>
  <section class="workspace-panel" aria-labelledby="pro-title" data-pro-panel>
    <div class="workspace-panel-heading">
      <h2 id="pro-title">Gian hàng Mall</h2>
      <ProShopBadge v-if="shop.is_pro" :tier="shop.mall_tier" />
    </div>
    <p class="text-secondary" data-mall-rules>
      Hạng càng cao, tin của gian hàng càng được xếp trên và càng nhiều lượt miễn phí. Mua hạng cao
      hơn thì hạng đó chạy ngay, gói hạng thấp đang chạy tạm dừng và chạy tiếp phần ngày còn lại sau
      đó.
    </p>
    <div v-for="group in tiers" :key="group.tier" class="mall-tier" :data-mall-group="group.tier">
      <h3 class="mall-tier-title">
        <ProShopBadge :tier="group.tier" />
      </h3>
      <div class="pro-packages">
        <article
          v-for="item in group.items"
          :key="item.id"
          class="pro-package"
          :data-package="item.code"
        >
          <h3>{{ item.name }}</h3>
          <ul>
            <li v-if="item.free_bumps_per_month" data-package-free-bumps>
              <AppIcon name="check" :size="16" />Kèm {{ item.free_bumps_per_month }} lượt đẩy tin
              miễn phí mỗi tháng
            </li>
            <li v-for="line in benefitLines(item.benefits)" :key="line">
              <AppIcon name="check" :size="16" />{{ line }}
            </li>
          </ul>
          <button
            type="button"
            class="btn btn-outline-primary"
            :disabled="disabled || busy"
            data-pay-pro
            @click="$emit('buy', { item, listing: null })"
          >
            {{ action(item) }} {{ payLabel(item) }} qua ZaloPay
          </button>
        </article>
      </div>
    </div>
    <p v-if="!packages.length && !shop.is_pro" class="mb-0">
      Hiện chưa có gói Gian hàng Mall đang bán.
    </p>
    <template v-if="shop.is_pro">
      <DomainFeedback :busy="saving" :error="errors.avatar?.[0] || error" :success="success" />
      <div class="pro-page">
        <div>
          <h3>Ảnh bìa</h3>
          <img v-if="cover" :src="cover" alt="Ảnh bìa hiện tại của gian hàng" class="pro-cover" />
          <p v-else class="text-secondary">Chưa có ảnh bìa. Ảnh được cắt ngang theo tỉ lệ 3:1.</p>
          <input
            ref="input"
            class="visually-hidden"
            type="file"
            accept="image/*"
            tabindex="-1"
            aria-hidden="true"
            data-cover-input
            @change="picked"
          />
          <div class="d-flex flex-wrap gap-2">
            <button
              type="button"
              class="btn btn-outline-primary"
              :disabled="saving"
              @click="input.click()"
            >
              {{ cover ? 'Đổi ảnh bìa' : 'Chọn ảnh bìa' }}
            </button>
            <button
              v-if="cover"
              type="button"
              class="btn btn-outline-secondary"
              :disabled="saving"
              data-cover-remove
              @click="clearCover"
            >
              Xóa ảnh bìa
            </button>
          </div>
        </div>
        <form @submit.prevent="save">
          <label for="pro-introduction" class="pro-label">Giới thiệu gian hàng</label>
          <textarea
            id="pro-introduction"
            v-model="introduction"
            class="form-control"
            rows="5"
            maxlength="5000"
            placeholder="Bạn bán gì, giao hàng thế nào, vì sao nên chọn gian hàng của bạn."
          ></textarea>
          <button class="btn btn-primary mt-3" :disabled="saving" data-save-introduction>
            Lưu giới thiệu
          </button>
        </form>
      </div>
    </template>
  </section>
</template>
<style scoped>
.mall-tier + .mall-tier {
  margin-top: var(--space-4);
}
.mall-tier-title {
  margin-bottom: var(--space-3);
}
.pro-packages {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr));
  gap: var(--space-3);
}
.pro-package {
  display: grid;
  /* Title and benefits at the top, the pay button at the bottom: the buttons of cards side by side line up. */
  grid-template-rows: auto 1fr auto;
  gap: var(--space-3);
  justify-items: start;
  padding: var(--space-4);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
h3,
.pro-label {
  margin: 0 0 var(--space-2);
  font-size: 1rem;
  font-weight: 650;
}
.pro-package h3 {
  margin: 0;
}
.pro-package ul {
  display: grid;
  align-content: start;
  gap: var(--space-1);
  margin: 0;
  padding: 0;
  list-style: none;
}
.pro-package li {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}
.pro-package li :deep(svg) {
  flex: none;
  margin-top: 0.2rem;
}
.pro-page {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
  gap: var(--space-6);
  margin-top: var(--space-6);
}
.pro-cover {
  display: block;
  width: 100%;
  aspect-ratio: 3 / 1;
  margin-bottom: var(--space-3);
  border-radius: var(--radius-md);
  object-fit: cover;
}
</style>

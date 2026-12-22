<!-- Trang chủ. -->
<script setup>
import { onMounted, ref } from 'vue'
import api from '../api/axios'
import HomeHero from '../components/home/HomeHero.vue'
import HomeTabs from '../components/home/HomeTabs.vue'
import HomeAdminBanners from '../components/home/HomeAdminBanners.vue'
import ForYouSuggestions from '../components/ForYouSuggestions.vue'
import AppIcon from '../components/ui/AppIcon.vue'
import { useFirstTime } from '../composables/useFirstTime'
import { areaPickerOpen } from '../composables/useArea'
import { brandLine } from '../config/brand'

// How buying and selling works here, in three steps (closing band, right side).
const steps = [
  {
    icon: 'search',
    title: 'Tìm hoặc đăng',
    text: 'Tìm theo danh mục và khu vực, hoặc đăng tin miễn phí, hiện ngay.',
  },
  {
    icon: 'gavel',
    title: 'Trả giá, đấu giá',
    text: 'Thỏa thuận giá với người bán, hoặc ra giá trực tiếp ở sàn đấu giá.',
  },
  {
    icon: 'shield',
    title: 'Thanh toán qua giỏ',
    text: 'ZaloPay hoặc COD, theo dõi đơn tới khi nhận hàng.',
  },
]
const status = ref('checking')
async function checkHealth() {
  status.value = 'checking'
  try {
    const { data } = await api.get('/api/v1/health')
    status.value = data.status === 'ok' ? 'ok' : 'error'
  } catch {
    status.value = 'error'
  }
}
onMounted(checkHealth)
// A signed-in user is asked for their area once, on the home page, after the welcome tour is out of the way.
const welcome = useFirstTime('welcome'),
  areaGuide = useFirstTime('area')
onMounted(() => {
  if (areaGuide.pending.value && !welcome.pending.value) {
    areaGuide.markSeen()
    areaPickerOpen.value = true
  }
})
</script>

<template>
  <h1 class="visually-hidden">{{ brandLine }}</h1>
  <HomeHero />
  <HomeAdminBanners />
  <HomeTabs />
  <ForYouSuggestions />
  <section class="marketplace-entry" aria-labelledby="marketplace-entry-title">
    <div class="marketplace-entry-copy">
      <h2 id="marketplace-entry-title">Tìm món đồ dành cho bạn.</h2>
      <p>Mua và bán đồ đã qua sử dụng từ các gian hàng được kiểm duyệt.</p>
      <div class="marketplace-entry-actions">
        <RouterLink to="/products" class="btn btn-primary">Xem sản phẩm</RouterLink>
        <RouterLink to="/shops" class="btn btn-outline-primary">Khám phá gian hàng</RouterLink>
      </div>
      <div class="marketplace-entry-status">
        <p role="status" aria-live="polite">
          {{
            status === 'checking'
              ? 'Đang kiểm tra kết nối…'
              : status === 'ok'
                ? 'Kết nối cửa hàng: hoạt động'
                : 'Chưa kết nối được cửa hàng.'
          }}
        </p>
        <button v-if="status === 'error'" class="btn btn-outline-primary" @click="checkHealth">
          Thử lại
        </button>
      </div>
    </div>
    <ol class="marketplace-steps" aria-label="Mua bán trên sàn trong ba bước">
      <li v-for="(step, index) in steps" :key="step.title" class="marketplace-step">
        <span class="marketplace-step-icon" aria-hidden="true"
          ><AppIcon :name="step.icon" :size="22"
        /></span>
        <span class="marketplace-step-number" aria-hidden="true">{{ index + 1 }}</span>
        <strong>{{ step.title }}</strong>
        <span>{{ step.text }}</span>
      </li>
    </ol>
  </section>
</template>

<style scoped>
/* Closing band: where to go next on the left, how the marketplace works on the right. */
.marketplace-entry {
  display: grid;
  gap: var(--space-4);
  padding: var(--space-5);
  margin-bottom: var(--space-4);
  border: 1px solid var(--border);
  border-radius: var(--radius-xl);
  background: var(--surface);
}
.marketplace-entry h2 {
  margin: 0 0 var(--space-2);
  font-family: var(--font-display);
  font-size: 1.3rem;
  font-weight: 600;
  line-height: 1.25;
}
.marketplace-entry-copy > p {
  margin: 0 0 var(--space-4);
  max-width: 52ch;
  color: var(--muted);
  line-height: 1.6;
}
.marketplace-entry-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.marketplace-entry .btn {
  min-height: var(--control-height);
  display: inline-flex;
  align-items: center;
  padding-inline: var(--space-5);
  border-radius: var(--radius-pill);
  font-weight: 600;
}
.marketplace-entry-status {
  margin-top: var(--space-4);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2) var(--space-3);
  font-size: var(--font-size-small);
  color: var(--muted);
}
.marketplace-entry-status p {
  margin: 0;
}
/* Three steps on quiet tiles: icon, number, title, one line. */
.marketplace-steps {
  display: grid;
  gap: var(--space-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.marketplace-step {
  position: relative;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  column-gap: var(--space-3);
  align-items: start;
  padding: var(--space-4);
  border-radius: var(--radius-lg);
  background: var(--surface-2);
}
.marketplace-step-icon {
  grid-row: span 2;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: var(--radius-md);
  background: var(--primary);
  color: var(--on-primary);
}
.marketplace-step-number {
  position: absolute;
  top: var(--space-3);
  right: var(--space-4);
  font-family: var(--font-display);
  font-size: 1.6rem;
  font-weight: 500;
  line-height: 1;
  color: var(--primary);
  opacity: 0.35;
}
.marketplace-step strong {
  padding-right: var(--space-6);
  font-weight: 600;
}
.marketplace-step span:last-child {
  color: var(--muted);
  font-size: var(--font-size-body);
  line-height: 1.5;
}
@media (max-width: 575px) {
  .marketplace-entry-actions .btn {
    flex: 1 1 100%;
    justify-content: center;
  }
}
@media (min-width: 768px) {
  .marketplace-entry {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
    align-items: center;
    gap: var(--space-8);
    padding: var(--space-8);
  }
  .marketplace-entry h2 {
    font-size: 1.5rem;
  }
}
</style>

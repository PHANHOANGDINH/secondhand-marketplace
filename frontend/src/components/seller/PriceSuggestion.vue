<!-- Gợi ý giá khi đăng tin. -->
<script setup>
import { ref, watch } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { suggestPrice } from '../../api/priceSuggestion.api'
import { formatPrice, conditionLabel } from '../../composables/productPresentation'
import { useFeedback } from '../../composables/useFeedback'

// "Gợi ý giá": what similar items sold for on Passdi (then what they are listed at), for the seller to judge.
const props = defineProps({
  categoryId: { type: [String, Number], default: '' },
  condition: { type: String, default: '' },
  name: { type: String, default: '' },
  productId: { type: [String, Number], default: '' },
})
const emit = defineEmits(['use'])
const result = ref(null)
const { busy, error, run } = useFeedback()
const basis = {
  similar_name: 'món có tên tương tự',
  category: 'cùng danh mục',
  related_categories: 'các danh mục gần',
}
async function ask() {
  await run(async () => {
    result.value = await suggestPrice({
      category_id: props.categoryId,
      ...(props.condition ? { condition: props.condition } : {}),
      ...(props.name ? { name: props.name } : {}),
      ...(props.productId ? { exclude_id: props.productId } : {}),
    })
  })
}
// A new category or condition makes the old answer stale.
watch(
  () => [props.categoryId, props.condition],
  () => (result.value = null),
)
</script>
<template>
  <div class="price-suggestion" data-price-suggestion>
    <button
      type="button"
      class="btn btn-sm btn-outline-primary btn-icon"
      :disabled="busy || !categoryId"
      :title="categoryId ? '' : 'Chọn danh mục trước'"
      @click="ask"
    >
      <AppIcon name="chart" :size="15" />{{ busy ? 'Đang tính…' : 'Gợi ý giá từ sàn' }}
    </button>
    <p v-if="error" class="text-danger small mb-0">{{ error }}</p>
    <div v-if="result && result.enough" class="price-suggestion-box" role="status">
      <p class="mb-1">
        Giá hợp lý: <strong>{{ formatPrice(result.low) }} – {{ formatPrice(result.high) }}</strong>
        <span class="text-secondary"> (giữa: {{ formatPrice(result.median) }})</span>
      </p>
      <p class="small text-secondary mb-2">
        Dựa trên {{ result.sample_size }}
        {{ result.from_sold ? 'món đã bán thật' : 'món đã bán và đang rao' }}
        ({{ basis[result.basis] || 'cùng danh mục'
        }}{{ result.condition_matched ? ', cùng tình trạng' : '' }}).
      </p>
      <ul v-if="result.examples.length" class="price-suggestion-examples">
        <li v-for="(row, index) in result.examples" :key="index">
          {{ row.name }} · {{ formatPrice(row.price) }}
          <small class="text-secondary"
            >({{ row.kind === 'SOLD' ? 'đã bán' : 'đang rao' }},
            {{ conditionLabel(row.condition) }})</small
          >
        </li>
      </ul>
      <button
        type="button"
        class="btn btn-sm btn-primary"
        data-use-price
        @click="emit('use', result.median)"
      >
        Dùng giá {{ formatPrice(result.median) }}
      </button>
    </div>
    <p v-else-if="result" class="price-suggestion-box small mb-0" role="status">
      Chưa đủ dữ liệu để gợi ý (cần ít nhất {{ result.minimum }} món tương tự, hiện có
      {{ result.sample_size }}). Hãy tham khảo tin tương tự trên sàn.
    </p>
  </div>
</template>
<style scoped>
.price-suggestion {
  display: grid;
  gap: var(--space-2);
  justify-items: start;
  margin-bottom: var(--space-2);
}
.price-suggestion-box {
  width: 100%;
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--surface-2);
}
.price-suggestion-examples {
  margin: 0 0 var(--space-2);
  padding-left: 1.1rem;
  font-size: 0.85rem;
}
</style>

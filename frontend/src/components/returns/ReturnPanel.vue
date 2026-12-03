<!-- Khung trả hàng trong trang đơn. -->
<script setup>
import { computed, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import ReturnCard from './ReturnCard.vue'
import ReturnRequestForm from './ReturnRequestForm.vue'

// Returns of one shop order part on the order page: the requests so far, and for the buyer a way to ask
// for each delivered line still inside the return window.
const props = defineProps({ part: { type: Object, required: true }, seller: Boolean })
const emit = defineEmits(['changed'])
const asking = ref(null)
const returnable = computed(() =>
  props.seller ? [] : props.part.items.filter((item) => item.return_quote?.eligible),
)
const visible = computed(() => (props.part.returns || []).length > 0 || returnable.value.length > 0)
function created() {
  asking.value = null
  emit('changed')
}
</script>
<template>
  <section v-if="visible" class="return-panel" :data-returns="part.id">
    <h3 class="h6 return-panel-title"><AppIcon name="refresh" :size="16" />Trả hàng</h3>
    <ReturnCard
      v-for="ret in part.returns"
      :key="ret.id"
      :ret="ret"
      :role="seller ? 'seller' : 'buyer'"
      @updated="emit('changed')"
    />
    <template v-if="!seller">
      <template v-for="item in returnable" :key="item.id">
        <ReturnRequestForm
          v-if="asking === item.id"
          :item="item"
          :payment-method="part.payment_method"
          @created="created"
          @close="asking = null"
        />
        <button
          v-else
          type="button"
          class="btn btn-outline-secondary btn-sm btn-icon return-panel-ask"
          :data-ask-return="item.id"
          @click="asking = item.id"
        >
          <AppIcon name="refresh" :size="15" />Yêu cầu trả hàng: {{ item.product_name }}
        </button>
      </template>
      <p v-if="returnable.length" class="form-text mb-0">
        Hàng không đúng mô tả, lỗi, giao sai hoặc thiếu phụ kiện: miễn phí trả hàng. Đổi ý: có phí
        trả hàng.
      </p>
    </template>
  </section>
</template>
<style scoped>
.return-panel {
  display: grid;
  gap: var(--space-2);
  margin-top: var(--space-3);
  padding-top: var(--space-3);
  border-top: 1px solid var(--border);
}
.return-panel-title {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  margin: 0;
}
.return-panel-ask {
  justify-self: start;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

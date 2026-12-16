// Gọi API gợi ý sản phẩm.
import { read } from './domain.api'
export const listRecommendations = async (limit = 12, filters = {}) =>
  (await read('recommendations', { limit, ...filters })).data
export const listSimilarProducts = async (slug, limit = 8) =>
  (await read(`products/${encodeURIComponent(slug)}/similar`, { limit })).data
// "Gợi ý cho bạn": products and shops from the user's last ten actions ({ products, shops, personalized }).
export const listForYou = async (limit = 8) => (await read('suggestions/for-you', { limit })).data

// Gọi API gợi ý giá.
import { read } from './domain.api'

/** A price range from similar items sold and listed on the marketplace (never guessed). */
export const suggestPrice = async (params) => (await read('seller/price-suggestion', params)).data

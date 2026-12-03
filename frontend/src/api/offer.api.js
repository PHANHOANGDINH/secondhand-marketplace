// Gọi API thương lượng giá.
import { read, mutate } from './domain.api'

// Price negotiation. Prices, holds and deadlines are decided by the server; the screens only show them.
/** The visitor's own negotiation on a product and how many units are held for other buyers. */
export const productOffer = async (productId) => (await read(`products/${productId}/offer`)).data
export const makeOffer = async (productId, data) =>
  (await mutate('post', `products/${productId}/offers`, data)).data
/** `seller`: the shop's negotiations instead of the buyer's own. `params.open`: only live ones. */
export const listOffers = async (seller, params) =>
  (await read(seller ? 'seller/offers' : 'offers', params)).data
export const offerAction = async (seller, id, data) =>
  (await mutate('post', `${seller ? 'seller/' : ''}offers/${id}/actions`, data)).data

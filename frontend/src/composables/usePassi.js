// Cuộc trò chuyện với Passi, dùng chung cho khung chat nổi và trang Hỏi Passi.
import { computed, getCurrentInstance, inject, onUnmounted, provide, ref } from 'vue'
import { askAdvisor } from '../api/advisor.api'
import { getProduct } from '../api/product.api'
import { domainError } from '../api/domain.api'
import { conditionLabel, formatPrice } from './productPresentation'
import { getStatusLabel } from '../utils/labels'

// One conversation per visit, shared by the floating chat and the Passi page: a question asked on one shows on
// the other. It lives in memory only (answers are plain text; a photo is not kept on the server).
const KEY = Symbol('passi-conversation')
// Set for the visit when the floating robot is sent away (its × or the drop target); the Passi page can undo it.
export const PASSI_HIDDEN = 'passi-hidden'
export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp']
export const PHOTO_MAX_MB = 5
// Turns more than ten minutes apart start a new run with its own time chip, as in a messenger.
const RUN_BREAK = 10 * 60_000
export const suggestions = [
  'Mình muốn mua máy ảnh film, có gì không?',
  'Nồi cơm điện cũ bán khoảng bao nhiêu?',
  'Có phiên đấu giá nào sắp diễn ra không?',
]

// The listing as a card in the chat; `context` is what Passi remembers of it for follow-up questions.
export function listingCard(product) {
  const discount = Number(product.discount_percent)
  const photo =
    product.primary_image?.url ||
    product.images?.find((image) => image.is_primary)?.url ||
    product.images?.[0]?.url ||
    ''
  return {
    slug: product.slug,
    name: product.name,
    photo,
    price: formatPrice(product.auction?.current_price || product.price),
    compare: product.compare_at_price && discount > 0 ? formatPrice(product.compare_at_price) : '',
    discount: discount > 0 ? Math.round(discount) : 0,
    condition: product.condition ? conditionLabel(product.condition) : '',
    auction: product.auction ? getStatusLabel(product.auction.status, 'auction') : '',
    shop: product.shop?.name || '',
    place: product.shop?.province_name || '',
    rating: Number(product.average_rating) > 0 ? Number(product.average_rating).toFixed(1) : '',
    reviews: Number(product.review_count) || 0,
    stock: Number.isFinite(Number(product.stock_quantity)) ? Number(product.stock_quantity) : null,
    about: String(product.description || '')
      .replace(/\s+/g, ' ')
      .trim()
      .slice(0, 160),
  }
}

function failure(err) {
  // Waited the whole time without an answer: not a connection problem.
  if (err.code === 'ECONNABORTED' || err.code === 'ETIMEDOUT')
    return 'Passi trả lời lâu quá nên mình dừng chờ. Bạn gửi lại câu hỏi nhé.'
  const status = err.response?.status
  if (status === 503)
    return err.response?.data?.message || 'Chatbot tư vấn tạm thời không trả lời được.'
  if (status === 429) return 'Bạn đã hỏi nhiều câu liên tiếp. Vui lòng chờ một lúc rồi hỏi tiếp.'
  if (status === 422)
    return err.response?.data?.errors?.image
      ? `Ảnh phải là JPG, PNG hoặc WebP, tối đa ${PHOTO_MAX_MB} MB.`
      : 'Câu hỏi cần từ 2 đến 500 ký tự.'
  // The server answered with an error: not a connection problem.
  if (status >= 500) return 'Passi đang gặp sự cố, bạn thử lại sau ít phút nhé.'
  return domainError(err)
}

const clock = (at) =>
  new Date(at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
function stampOf(at) {
  const day = new Date(at)
  const today = day.toDateString() === new Date().toDateString()
  return `${clock(at)} ${today ? 'Hôm nay' : day.toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit' })}`
}

export function createPassi() {
  const draft = ref('')
  const turns = ref([])
  const busy = ref(false)
  const error = ref('')
  // The photo waiting to be sent: { file, url } (url shows it here; the file goes to the server once).
  const photo = ref(null)
  // Answers that arrive while no chat shows the conversation are counted on the robot.
  const unread = ref(0)
  const viewers = ref(0)

  function view() {
    viewers.value++
    unread.value = 0
    let done = false
    return () => {
      if (done) return
      done = true
      viewers.value--
    }
  }
  function addTurn(turn) {
    turns.value.push({ at: Date.now(), ...turn })
    if (turn.role === 'model' && !viewers.value) unread.value++
  }

  function dropPhoto() {
    if (photo.value) URL.revokeObjectURL(photo.value.url)
    photo.value = null
  }
  function attach(file) {
    if (!file) return
    if (!PHOTO_TYPES.includes(file.type)) {
      error.value = 'Ảnh phải là JPG, PNG hoặc WebP.'
      return
    }
    if (file.size > PHOTO_MAX_MB * 1024 * 1024) {
      error.value = `Ảnh tối đa ${PHOTO_MAX_MB} MB.`
      return
    }
    dropPhoto()
    error.value = ''
    photo.value = { file, url: URL.createObjectURL(file) }
  }

  const canSend = computed(() => !busy.value && (draft.value.trim().length >= 2 || !!photo.value))

  async function send(text = draft.value) {
    const message = text.trim()
    const sent = photo.value
    if ((message.length < 2 && !sent) || busy.value) return
    // Earlier turns give the context of follow-up questions ("còn loại rẻ hơn không?"); a photo is
    // remembered by what Passi saw in it.
    const history = turns.value
      .slice(-6)
      .map(({ role, text: said, context }) => ({ role, text: context || said }))
    addTurn({ role: 'user', text: message, image: sent?.url })
    draft.value = ''
    photo.value = null
    error.value = ''
    busy.value = true
    try {
      const reply = await askAdvisor(message, history, sent?.file)
      if (sent) {
        const seen = reply.image_description
          ? `(Ảnh: ${reply.image_description})`
          : '(Ảnh một món đồ)'
        turns.value[turns.value.length - 1].context = message ? `${message}\n${seen}` : seen
      }
      addTurn({
        role: 'model',
        text: reply.answer,
        sources: reply.sources,
        documents: reply.documents,
        // Answered from general knowledge, not the marketplace's data: the note says so under the answer.
        note: reply.note || '',
      })
    } catch (err) {
      error.value = failure(err)
      // The question can be sent again as it was, photo included.
      turns.value.pop()
      draft.value = message
      if (sent) {
        dropPhoto()
        photo.value = sent
      }
    } finally {
      busy.value = false
    }
  }

  // A listing dropped onto Passi: its details show at once, read from the public product page.
  async function showProduct(slug) {
    if (busy.value) return
    error.value = ''
    busy.value = true
    try {
      const card = listingCard(await getProduct(slug))
      const facts = [
        `giá ${card.price}`,
        card.condition && `tình trạng ${card.condition}`,
        card.shop && `gian hàng ${card.shop}`,
        card.place,
      ].filter(Boolean)
      addTurn({
        role: 'user',
        text: '',
        image: card.photo,
        imageAlt: `Ảnh tin ${card.name}`,
        context: `Mình thả tin "${card.name}" vào để xem thông tin.`,
      })
      addTurn({
        role: 'model',
        text: 'Thông tin tin đăng bạn vừa thả vào:',
        listing: card,
        context: `Tin "${card.name}": ${facts.join(', ')}.`,
      })
    } catch (err) {
      error.value = err.response?.status === 404 ? 'Tin này không còn trên sàn.' : domainError(err)
    } finally {
      busy.value = false
    }
  }
  // The follow-up asks with the listing spelled out, so the answer does not depend on the history alone.
  const askAbout = (card) =>
    send(
      `Tin "${card.name}"${card.condition ? `, tình trạng ${card.condition}` : ''} đang bán ${card.price}. Giá này có hợp lý không?`,
    )

  // Runs of turns from one side are grouped, Passi's face and the time show on the last turn of a run, a time
  // chip opens the chat and any gap over ten minutes, and the latest question says whether Passi answered it.
  const thread = computed(() => {
    const list = turns.value
    let lastQuestion = -1
    list.forEach((turn, index) => turn.role === 'user' && (lastQuestion = index))
    return list.map((turn, index) => {
      const before = list[index - 1]
      const after = list[index + 1]
      const opens = !before || turn.at - before.at > RUN_BREAK
      const last = !after || after.role !== turn.role || after.at - turn.at > RUN_BREAK
      let status = ''
      if (index === lastQuestion) status = index === list.length - 1 ? 'Đã gửi' : 'Đã xem'
      return {
        turn,
        index,
        first: opens || before.role !== turn.role,
        last,
        stamp: opens ? stampOf(turn.at) : '',
        time: last ? clock(turn.at) : '',
        iso: new Date(turn.at).toISOString(),
        status,
      }
    })
  })

  // A new conversation (or another account, or the chat going away): the photos shown here are let go.
  // "Cuộc trò chuyện mới" waits for the answer on its way; signing out does not.
  function dispose() {
    dropPhoto()
    turns.value.forEach(
      (turn) => turn.image?.startsWith('blob:') && URL.revokeObjectURL(turn.image),
    )
    turns.value = []
    draft.value = ''
    error.value = ''
    unread.value = 0
  }
  const reset = () => !busy.value && dispose()

  return {
    draft,
    turns,
    busy,
    error,
    photo,
    unread,
    canSend,
    thread,
    view,
    attach,
    dropPhoto,
    send,
    showProduct,
    askAbout,
    reset,
    dispose,
  }
}

export function providePassi() {
  const passi = createPassi()
  provide(KEY, passi)
  return passi
}

// Inside the site's layout every chat shares one conversation. A chat used on its own (a test, a page without
// the layout) keeps one for itself and its children.
export function usePassi() {
  const shared = inject(KEY, null)
  if (shared) return shared
  const own = createPassi()
  if (getCurrentInstance()) {
    provide(KEY, own)
    onUnmounted(own.dispose)
  }
  return own
}

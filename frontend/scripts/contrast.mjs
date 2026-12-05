// Contrast check for the theme tokens (WCAG 2.x). Usage: node scripts/contrast.mjs
// Fails (exit 1) when a pair is below its minimum: 4.5 for body text, 3 for large text and icons.
import process from 'node:process'

const channel = (value) => {
  const c = value / 255
  return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
}
const luminance = (hex) => {
  const [r, g, b] = hex
    .replace('#', '')
    .match(/../g)
    .map((part) => parseInt(part, 16))
  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b)
}
export const contrast = (a, b) => {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return (hi + 0.05) / (lo + 0.05)
}

export const themes = {
  light: {
    bg: '#FAF4EA',
    surface: '#FFFCF7',
    surface2: '#F3E8D8',
    text: '#2E1218',
    muted: '#6B4C50',
    brand: '#8C2232',
    brandText: '#8C2232',
    primary: '#7A1F2B',
    onPrimary: '#FFF8F0',
    primarySoft: '#F5E1DD',
    primaryInk: '#6A1B26',
    price: '#2E1218',
    danger: '#DC2626',
    dangerInk: '#B91C1C',
    onDanger: '#FFFFFF',
    success: '#15803D',
    successInk: '#166534',
    onSuccess: '#FFFFFF',
    successSoft: '#E6F4EA',
    warningSoft: '#FEF3C7',
    warningInk: '#7A4306',
    band: '#FAF4EA',
    bandInk: '#2E1218',
    bandInkMuted: '#6B4C50',
    accent: '#F5E1DD',
    accentInk: '#6A1B26',
    inverse: '#2E1218',
    onInverse: '#FFF8F0',
    rating: '#B45309',
    field: '#5A1520',
    onField: '#FBEFE3',
    onFieldMuted: '#E6C6BD',
    fieldEdge: '#FFF8F0',
  },
  dark: {
    bg: '#170B0E',
    surface: '#221318',
    surface2: '#2D1A20',
    text: '#F6E9DE',
    muted: '#C9AEA7',
    brand: '#8C2232',
    brandText: '#E78F9B',
    primary: '#E8939E',
    onPrimary: '#1A0B0E',
    primarySoft: '#3B1B22',
    primaryInk: '#F5BCC3',
    price: '#F6E9DE',
    danger: '#F87171',
    dangerInk: '#FCA5A5',
    onDanger: '#1A0B0E',
    success: '#4ADE80',
    successInk: '#86EFAC',
    onSuccess: '#1A0B0E',
    successSoft: '#16301F',
    warningSoft: '#3A2A0E',
    warningInk: '#F5B544',
    band: '#170B0E',
    bandInk: '#F6E9DE',
    bandInkMuted: '#C9AEA7',
    accent: '#3B1B22',
    accentInk: '#F5BCC3',
    inverse: '#E8939E',
    onInverse: '#1A0B0E',
    rating: '#F5B544',
    field: '#4A1520',
    onField: '#F6E9DE',
    onFieldMuted: '#DCBAB2',
    fieldEdge: '#B9838C',
  },
}

// [foreground, background, minimum, what]
const pairs = (t) => [
  [t.text, t.bg, 4.5, 'text on page'],
  [t.text, t.surface, 4.5, 'text on card'],
  [t.text, t.surface2, 4.5, 'text on muted panel'],
  [t.muted, t.bg, 4.5, 'muted on page'],
  [t.muted, t.surface, 4.5, 'muted on card'],
  [t.muted, t.surface2, 4.5, 'muted on muted panel'],
  [t.primary, t.surface, 4.5, 'link on card'],
  [t.primary, t.bg, 4.5, 'link on page'],
  [t.onPrimary, t.primary, 4.5, 'button text on primary'],
  [t.primaryInk, t.primarySoft, 4.5, 'text on primary-soft'],
  [t.price, t.surface, 4.5, 'price on card'],
  [t.dangerInk, t.surface, 4.5, 'error text on card'],
  [t.successInk, t.surface, 4.5, 'success text on card'],
  [t.bandInk, t.band, 4.5, 'header text on band'],
  [t.bandInkMuted, t.band, 4.5, 'secondary header link on band'],
  [t.successInk, t.successSoft, 4.5, 'condition chip "Như mới"'],
  [t.warningInk, t.warningSoft, 4.5, 'condition chip "Đã sử dụng nhiều"'],
  [t.primaryInk, t.surface, 4.5, 'primary ink on card (chips on a card)'],
  [t.onDanger, t.danger, 4.5, 'text on danger badge'],
  [t.onSuccess, t.success, 4.5, 'text on success badge'],
  [t.accentInk, t.accent, 4.5, 'accent badge'],
  [t.onInverse, t.inverse, 4.5, 'inverse pill'],
  [t.onField, t.field, 4.5, 'text on the burgundy field'],
  [t.onFieldMuted, t.field, 4.5, 'secondary text on the burgundy field'],
  [t.fieldEdge, t.field, 3, 'edge of the search box on the burgundy field'],
  [t.brandText, t.surface, 3, 'logo "di" (large) on card'],
  [t.brandText, t.bg, 3, 'logo "di" (large) on page'],
  ['#FFFFFF', t.brand, 3, 'white icon on the brand colour'],
  [t.rating, t.surface, 3, 'rating star (icon)'],
]

// The auction area (.theme-auction): always dark, wine with champagne gold (--neon) and rose red (--live).
export const auction = {
  bg: '#1A070C',
  surface: '#2A0F16',
  surface2: '#3A1820',
  text: '#FFF6EC',
  muted: '#CFAAA3',
  neon: '#F2C66D',
  neonHover: '#FFDC94',
  onNeon: '#1A070C',
  live: '#FF6B7D',
  primary: '#EF8F9B',
  onPrimary: '#1A070C',
  primarySoft: '#4A1A24',
  primaryInk: '#F7AAB3',
  accentInk: '#F7C1C8',
  dangerInk: '#FCA5A5',
  successInk: '#86EFAC',
}
const auctionPairs = (t) => [
  [t.text, t.bg, 4.5, 'text on the auction page'],
  [t.text, t.surface, 4.5, 'text on an auction card'],
  [t.text, t.surface2, 4.5, 'text on an auction panel'],
  [t.muted, t.bg, 4.5, 'muted on the auction page'],
  [t.muted, t.surface, 4.5, 'muted on an auction card'],
  [t.muted, t.surface2, 4.5, 'muted on an auction panel'],
  [t.neon, t.bg, 4.5, 'gold price / timer on the auction page'],
  [t.neon, t.surface, 4.5, 'gold price on an auction card'],
  [t.neon, t.surface2, 4.5, 'gold icon on an auction panel'],
  [t.onNeon, t.neon, 4.5, 'bid button text on gold'],
  [t.onNeon, t.neonHover, 4.5, 'bid button text on hovered gold'],
  [t.live, t.bg, 4.5, 'urgent timer on the auction page'],
  [t.live, t.surface, 4.5, 'live / outbid text on an auction card'],
  [t.onNeon, t.live, 4.5, 'text on the live badge'],
  [t.primary, t.surface, 4.5, 'rosé link on an auction card'],
  [t.onPrimary, t.primary, 4.5, 'button text on rosé'],
  [t.primaryInk, t.primarySoft, 4.5, 'text on rosé-soft'],
  [t.accentInk, t.primarySoft, 4.5, 'auction badge'],
  [t.dangerInk, t.surface, 4.5, 'error text on an auction card'],
  [t.successInk, t.surface, 4.5, 'success text on an auction card'],
]

let failed = 0
const groups = [...Object.entries(themes).map(([name, tokens]) => [name, pairs(tokens)]), ['aucti', auctionPairs(auction)]]
for (const [name, list] of groups) {
  for (const [fg, bg, min, what] of list) {
    const ratio = contrast(fg, bg)
    const ok = ratio >= min
    if (!ok) failed++
    console.log(
      `${ok ? 'ok  ' : 'FAIL'} ${name.padEnd(5)} ${ratio.toFixed(2).padStart(5)} ≥ ${min}  ${what} (${fg} on ${bg})`,
    )
  }
}
process.exit(failed ? 1 : 0)

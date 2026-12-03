// Tải thư viện đăng nhập của Google.
// "Continue with Google": our own button opens Google's account chooser (Google Identity Services,
// OAuth token client). The access token it returns is checked by the API.
const SCRIPT_URL = 'https://accounts.google.com/gsi/client'

/**
 * Mã client id của Google.
 *
 * The OAuth Web client id (public). Empty means Google sign-in is not set up.
 */
export const googleClientId = () => (import.meta.env.VITE_GOOGLE_CLIENT_ID || '').trim()

let loading = null

/**
 * Tải script của Google một lần.
 *
 * Loads the script once and resolves with `google.accounts.oauth2`.
 */
export function loadGoogleIdentity() {
  if (window.google?.accounts?.oauth2) return Promise.resolve(window.google.accounts.oauth2)
  if (loading) return loading
  loading = new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = SCRIPT_URL
    script.async = true
    script.defer = true
    script.onload = () =>
      window.google?.accounts?.oauth2
        ? resolve(window.google.accounts.oauth2)
        : reject(new Error('Google Identity Services unavailable'))
    script.onerror = () => reject(new Error('Google Identity Services failed to load'))
    document.head.appendChild(script)
  }).catch((error) => {
    // A later visit to the page may try again (e.g. once the network is back).
    loading = null
    throw error
  })
  return loading
}

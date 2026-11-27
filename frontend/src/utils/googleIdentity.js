// "Continue with Google" uses Google Identity Services: Google's script draws the button and, after the
// visitor picks an account, hands back an ID token that the API verifies.
const SCRIPT_URL = 'https://accounts.google.com/gsi/client'

/** The OAuth Web client id (public). Empty means Google sign-in is not set up. */
export const googleClientId = () => (import.meta.env.VITE_GOOGLE_CLIENT_ID || '').trim()

let loading = null

/** Loads the script once and resolves with `google.accounts.id`. */
export function loadGoogleIdentity() {
  if (window.google?.accounts?.id) return Promise.resolve(window.google.accounts.id)
  if (loading) return loading
  loading = new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = SCRIPT_URL
    script.async = true
    script.defer = true
    script.onload = () =>
      window.google?.accounts?.id
        ? resolve(window.google.accounts.id)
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

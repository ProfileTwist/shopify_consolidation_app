import axios from "axios"

const TOKEN_KEY = "sfc_token"
// Impersonation ("view as partner") lives in sessionStorage so it is scoped to
// the single browser tab that opened it and never clobbers the admin's own
// session (which stays in localStorage, shared across their tabs).
const IMPERSONATION_KEY = "sfc_impersonation"

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? "/api",
  headers: { Accept: "application/json" },
})

export function isImpersonating(): boolean {
  return !!sessionStorage.getItem(IMPERSONATION_KEY)
}

/** The token used for requests in THIS tab — impersonation wins when present. */
export function getToken(): string | null {
  return sessionStorage.getItem(IMPERSONATION_KEY) ?? localStorage.getItem(TOKEN_KEY)
}

export function setToken(token: string | null) {
  if (token) localStorage.setItem(TOKEN_KEY, token)
  else localStorage.removeItem(TOKEN_KEY)
}

export function setImpersonationToken(token: string | null) {
  if (token) sessionStorage.setItem(IMPERSONATION_KEY, token)
  else sessionStorage.removeItem(IMPERSONATION_KEY)
}

/** Clear whichever token is active in this tab (impersonation first). */
export function clearActiveToken() {
  if (isImpersonating()) sessionStorage.removeItem(IMPERSONATION_KEY)
  else localStorage.removeItem(TOKEN_KEY)
}

// Attach the active bearer token to every request.
api.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

// On 401, drop the active token and bounce to login.
api.interceptors.response.use(
  (res) => res,
  (error) => {
    if (error.response?.status === 401) {
      clearActiveToken()
      if (window.location.pathname !== "/login") {
        window.location.href = "/login"
      }
    }
    return Promise.reject(error)
  }
)

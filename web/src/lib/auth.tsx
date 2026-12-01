import { createContext, useContext, useEffect, useState, type ReactNode } from "react"
import { api, clearActiveToken, getToken, isImpersonating, setImpersonationToken, setToken } from "./api"
import type { User } from "./types"

interface AuthState {
  user: User | null
  loading: boolean
  impersonating: boolean
  login: (email: string, password: string) => Promise<void>
  requestCode: (email: string) => Promise<void>
  loginWithCode: (email: string, code: string) => Promise<void>
  logout: () => Promise<void>
  exitImpersonation: () => void
  can: (permission: string) => boolean
}

const AuthContext = createContext<AuthState | undefined>(undefined)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)
  const [impersonating, setImpersonating] = useState(isImpersonating())

  // A "View as partner" window opens with ?impersonate=<token>; capture it into
  // this tab's session (isolated from the admin tab) and strip it from the URL.
  useEffect(() => {
    const params = new URLSearchParams(window.location.search)
    const token = params.get("impersonate")
    if (token) {
      setImpersonationToken(token)
      setImpersonating(true)
      params.delete("impersonate")
      const qs = params.toString()
      window.history.replaceState({}, "", window.location.pathname + (qs ? `?${qs}` : ""))
    }
  }, [])

  // Restore the session on first load if a token exists.
  useEffect(() => {
    if (!getToken()) {
      setLoading(false)
      return
    }
    api
      .get<User>("/me")
      .then((res) => setUser(res.data))
      .catch(() => clearActiveToken())
      .finally(() => setLoading(false))
  }, [])

  async function requestCode(email: string) {
    await api.post("/login/code", { email })
  }

  async function loginWithCode(email: string, code: string) {
    const res = await api.post<{ token: string; user: User }>("/login/code/verify", { email, code })
    setToken(res.data.token)
    setUser(res.data.user)
  }

  async function login(email: string, password: string) {
    const res = await api.post<{ token: string; user: User }>("/login", { email, password })
    setToken(res.data.token)
    setUser(res.data.user)
  }

  function exitImpersonation() {
    setImpersonationToken(null)
    setImpersonating(false)
    setUser(null)
    // This tab was opened just for the "view as" session — close it if we can,
    // otherwise fall back to the login screen.
    window.close()
    window.location.href = "/login"
  }

  async function logout() {
    // In an impersonation tab, "log out" just ends the view-as session and must
    // not touch the admin's own token (shared in localStorage).
    if (isImpersonating()) {
      exitImpersonation()
      return
    }
    try {
      await api.post("/logout")
    } finally {
      setToken(null)
      setUser(null)
    }
  }

  const can = (permission: string) => !!user?.permissions.includes(permission)

  return (
    <AuthContext.Provider value={{ user, loading, impersonating, login, requestCode, loginWithCode, logout, exitImpersonation, can }}>
      {children}
    </AuthContext.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error("useAuth must be used within AuthProvider")
  return ctx
}

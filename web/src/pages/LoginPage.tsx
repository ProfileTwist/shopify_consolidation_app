import { useNavigate } from "react-router-dom"
import { useState, type FormEvent } from "react"
import { useAuth } from "@/lib/auth"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"

type Mode = "email" | "code" | "password"

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export default function LoginPage() {
  const { login, requestCode, loginWithCode } = useAuth()
  const navigate = useNavigate()

  const [mode, setMode] = useState<Mode>("email")
  const [email, setEmail] = useState("")
  const [code, setCode] = useState("")
  const [password, setPassword] = useState("")
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)

  async function run(fn: () => Promise<void>, failMessage: string) {
    setError(null)
    setBusy(true)
    try {
      await fn()
    } catch {
      setError(failMessage)
    } finally {
      setBusy(false)
    }
  }

  function checkEmail(): boolean {
    if (!EMAIL_RE.test(email.trim())) {
      setError("Enter a valid email")
      return false
    }
    return true
  }

  async function sendCode(e?: FormEvent) {
    e?.preventDefault()
    if (!checkEmail()) return
    await run(async () => {
      await requestCode(email.trim())
      setCode("")
      setMode("code")
      setNotice(`If ${email.trim()} has an account, we've emailed it a 6-digit code.`)
    }, "Couldn't send a code. Try again in a minute.")
  }

  async function submitCode(e: FormEvent) {
    e.preventDefault()
    await run(async () => {
      await loginWithCode(email.trim(), code.trim())
      navigate("/")
    }, "That code is invalid or has expired.")
  }

  async function submitPassword(e: FormEvent) {
    e.preventDefault()
    if (!checkEmail()) return
    await run(async () => {
      await login(email.trim(), password)
      navigate("/")
    }, "Invalid credentials. Try again.")
  }

  function switchTo(next: Mode) {
    setError(null)
    setNotice(null)
    setMode(next)
  }

  const emailField = (
    <div className="space-y-2">
      <Label htmlFor="email">Email</Label>
      <Input
        id="email"
        type="email"
        autoComplete="email"
        value={email}
        onChange={(e) => setEmail(e.target.value)}
        disabled={mode === "code"}
      />
    </div>
  )

  return (
    <div className="flex min-h-screen items-center justify-center bg-muted/40 p-4">
      <Card className="w-full max-w-sm">
        <CardHeader>
          <CardTitle>Liquor eCommerce</CardTitle>
          <CardDescription>Sign in to view consolidated orders &amp; payouts</CardDescription>
        </CardHeader>
        <CardContent>
          {mode === "email" && (
            <form onSubmit={sendCode} className="space-y-4">
              {emailField}
              {error && <p className="text-sm text-destructive">{error}</p>}
              <Button type="submit" className="w-full" disabled={busy}>
                {busy ? "Sending..." : "Email me a sign-in code"}
              </Button>
              <button type="button" className="w-full text-sm text-muted-foreground underline-offset-4 hover:underline" onClick={() => switchTo("password")}>
                Use a password instead
              </button>
            </form>
          )}

          {mode === "code" && (
            <form onSubmit={submitCode} className="space-y-4">
              {emailField}
              {notice && <p className="text-sm text-muted-foreground">{notice}</p>}
              <div className="space-y-2">
                <Label htmlFor="code">Sign-in code</Label>
                <Input
                  id="code"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  maxLength={6}
                  placeholder="123456"
                  value={code}
                  onChange={(e) => setCode(e.target.value.replace(/\D/g, ""))}
                  autoFocus
                />
              </div>
              {error && <p className="text-sm text-destructive">{error}</p>}
              <Button type="submit" className="w-full" disabled={busy || code.length !== 6}>
                {busy ? "Signing in..." : "Sign in"}
              </Button>
              <div className="flex justify-between text-sm text-muted-foreground">
                <button type="button" className="underline-offset-4 hover:underline" onClick={() => switchTo("email")}>
                  Use a different email
                </button>
                <button type="button" className="underline-offset-4 hover:underline" disabled={busy} onClick={() => sendCode()}>
                  Send a new code
                </button>
              </div>
            </form>
          )}

          {mode === "password" && (
            <form onSubmit={submitPassword} className="space-y-4">
              {emailField}
              <div className="space-y-2">
                <Label htmlFor="password">Password</Label>
                <Input id="password" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} />
              </div>
              {error && <p className="text-sm text-destructive">{error}</p>}
              <Button type="submit" className="w-full" disabled={busy}>
                {busy ? "Signing in..." : "Sign in"}
              </Button>
              <button type="button" className="w-full text-sm text-muted-foreground underline-offset-4 hover:underline" onClick={() => switchTo("email")}>
                Email me a code instead
              </button>
            </form>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

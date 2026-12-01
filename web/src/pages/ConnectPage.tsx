import { useEffect, useState } from "react"
import { useParams, useSearchParams } from "react-router-dom"
import { useQuery, useMutation } from "@tanstack/react-query"
import { Store, CheckCircle2 } from "lucide-react"
import { api } from "@/lib/api"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"

function errMsg(e: unknown, fallback: string) {
  const r = e as { response?: { data?: { message?: string } } }
  return r?.response?.data?.message ?? fallback
}

/**
 * Public self-serve onboarding page. A store owner opens /connect/:token (shared
 * by their partner) and installs the app on their own Shopify store.
 */
export default function ConnectPage() {
  const { token } = useParams()
  const [searchParams, setSearchParams] = useSearchParams()
  const [shop, setShop] = useState("")
  const [done, setDone] = useState(searchParams.get("connected") === "1")

  const { data, isLoading, isError } = useQuery({
    queryKey: ["public-partner", token],
    queryFn: async () => (await api.get<{ partner: { name: string } }>(`/public/partners/${token}`)).data.partner,
    enabled: !!token,
    retry: false,
  })

  useEffect(() => {
    if (searchParams.get("connected") === "1") {
      setDone(true)
      setSearchParams({}, { replace: true })
    }
  }, [searchParams, setSearchParams])

  const connect = useMutation({
    mutationFn: () => api.post<{ mode: string; url?: string }>(`/public/partners/${token}/connect`, { shop_domain: shop }),
    onSuccess: (res) => {
      if (res.data.mode === "oauth" && res.data.url) { window.location.href = res.data.url; return }
      setDone(true)
    },
  })

  return (
    <div className="flex min-h-svh items-center justify-center bg-muted/30 p-4">
      <Card className="w-full max-w-md">
        <CardHeader className="items-center text-center">
          <div className="mb-2 flex size-12 items-center justify-center rounded-xl bg-primary text-primary-foreground">
            <Store className="size-6" />
          </div>
          <CardTitle>
            {isLoading ? "Loading…" : isError ? "Invalid link" : `Connect your store to ${data?.name}`}
          </CardTitle>
        </CardHeader>
        <CardContent>
          {isError && (
            <p className="text-center text-sm text-muted-foreground">
              This connect link is invalid or has expired. Please ask for a new one.
            </p>
          )}

          {!isError && done && (
            <div className="flex flex-col items-center gap-2 text-center">
              <CheckCircle2 className="size-10 text-green-600" />
              <p className="text-sm font-medium">Your store is connected!</p>
              <p className="text-sm text-muted-foreground">You can close this window — {data?.name} will start seeing your data shortly.</p>
            </div>
          )}

          {!isError && !done && !isLoading && (
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); if (shop.trim()) connect.mutate() }}>
              <ol className="list-decimal space-y-1.5 pl-5 text-sm text-muted-foreground">
                <li>
                  Enter your store's Shopify address below — it ends in{" "}
                  <code className="text-xs">.myshopify.com</code> (Shopify admin → Settings → Domains).
                </li>
                <li>Click <span className="font-medium text-foreground">Connect with Shopify</span>, sign in to Shopify if asked.</li>
                <li>Review the access request and click <span className="font-medium text-foreground">Install</span>. You'll come back here when it's done.</li>
              </ol>
              <div className="space-y-2">
                <Label htmlFor="shop">Shopify store domain</Label>
                <Input id="shop" value={shop} onChange={(e) => setShop(e.target.value)} placeholder="your-store.myshopify.com" />
              </div>
              {connect.isError && <p className="text-sm text-destructive">{errMsg(connect.error, "Could not start the connection")}</p>}
              <Button type="submit" className="w-full" disabled={connect.isPending}>
                {connect.isPending ? "Connecting…" : "Connect with Shopify"}
              </Button>
              <p className="text-xs text-muted-foreground">
                If Shopify says “This app can't be installed yet”, your store hasn't been enabled. Contact{" "}
                {data?.name ?? "the person who sent this link"} with your store address and try again once they confirm.
              </p>
            </form>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

import { Link, useSearchParams } from "react-router-dom"
import { CheckCircle2, AlertCircle } from "lucide-react"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"

/**
 * Public landing page after installing (or reopening) the app from Shopify.
 * Reached via /api/shopify/install and the OAuth callback.
 */
export default function InstalledPage() {
  const [params] = useSearchParams()
  const failed = !!params.get("error") || params.get("connected") === "0"
  const shop = params.get("shop")
  const appName = params.get("app_name") || "Liquor Ecommerce Connector"

  return (
    <div className="flex min-h-svh items-center justify-center bg-muted/30 p-4">
      <Card className="w-full max-w-md">
        <CardHeader className="items-center text-center">
          {failed
            ? <AlertCircle className="mb-2 size-10 text-destructive" />
            : <CheckCircle2 className="mb-2 size-10 text-green-600" />}
          <CardTitle>{failed ? "We couldn't finish connecting" : `${appName} is connected`}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-3 text-center text-sm text-muted-foreground">
          {failed ? (
            <p>Please open the app again from your Shopify admin to retry. If it keeps failing, contact support@liquorecommerce.com.</p>
          ) : (
            <>
              <p>
                {shop ? <span className="font-medium text-foreground">{shop}</span> : "Your store"} is syncing. Orders,
                products and payouts will appear in your dashboard shortly. There's nothing to set up in Shopify.
              </p>
              <p>
                <Link to="/login" className="font-medium text-foreground underline">Sign in to your dashboard</Link>
              </p>
            </>
          )}
          <p className="text-xs"><Link to="/privacy" className="underline">Privacy policy</Link> · <Link to="/terms" className="underline">Terms</Link></p>
        </CardContent>
      </Card>
    </div>
  )
}

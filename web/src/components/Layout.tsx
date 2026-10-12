import { Outlet, useLocation } from "react-router-dom"
import { AppSidebar } from "@/components/AppSidebar"
import { SidebarInset, SidebarProvider, SidebarTrigger } from "@/components/ui/sidebar"
import { Separator } from "@/components/ui/separator"
import { useAuth } from "@/lib/auth"

const titles: Record<string, string> = {
  "/": "Orders",
  "/payouts": "Payouts",
  "/products": "Products",
  "/partners": "Partners",
  "/users": "Admins",
}

export default function Layout() {
  const location = useLocation()
  const { user, impersonating, exitImpersonation } = useAuth()
  const isPartner = user?.type === "partner"
  const title =
    titles[location.pathname] ??
    (location.pathname.startsWith("/orders/")
      ? "Order details"
      : location.pathname.startsWith("/products/")
        ? "Product details"
        : location.pathname.startsWith("/partners/")
          ? "Partner details"
          : "Dashboard")

  return (
    <SidebarProvider>
      <AppSidebar />
      <SidebarInset>
        {impersonating && (
          <div className="flex items-center justify-between gap-3 bg-amber-500 px-4 py-2 text-sm font-medium text-amber-950">
            <span>
              Viewing as partner{user?.partner ? ` — ${user.partner.name}` : ""}
              {user ? ` (${user.name})` : ""}
            </span>
            <button
              onClick={exitImpersonation}
              className="rounded-md bg-amber-950/10 px-3 py-1 text-xs font-semibold hover:bg-amber-950/20"
            >
              Exit partner view
            </button>
          </div>
        )}
        <header
          className={`flex h-16 shrink-0 items-center gap-2 border-b px-4 ${
            isPartner ? "bg-amber-50 dark:bg-amber-950/30" : ""
          }`}
        >
          <SidebarTrigger className="-ml-1" />
          <Separator orientation="vertical" className="mr-2 h-4" />
          <div className="flex flex-col">
            <span className="text-xs text-muted-foreground">Shopify Consolidator</span>
            <span className="text-sm font-medium">{title}</span>
          </div>

          <div className="ml-auto flex items-center gap-2">
            {isPartner && user?.partner && (
              <span className="text-sm font-medium text-muted-foreground">{user.partner.name}</span>
            )}
            <span
              className={`rounded-full px-3 py-1 text-xs font-semibold ${
                isPartner
                  ? "bg-amber-500 text-amber-950"
                  : "bg-sky-600 text-white"
              }`}
            >
              {isPartner ? "Partner view" : "Admin view"}
            </span>
          </div>
        </header>
        <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
          <Outlet />
        </div>
      </SidebarInset>
    </SidebarProvider>
  )
}

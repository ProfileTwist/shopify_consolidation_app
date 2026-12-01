import { useEffect, useState } from "react"
import { useParams, useNavigate, useSearchParams } from "react-router-dom"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { ArrowLeft, Pencil } from "lucide-react"
import { toast } from "sonner"
import { api } from "@/lib/api"
import type { Partner, UnassignedStore } from "@/lib/types"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"

const PARTNER_ROLES = ["admin", "manager", "viewer"]

function dt(v: string | null) { return v ? new Date(v).toLocaleString() : "Never" }
function errMsg(e: unknown, fallback: string) {
  const r = e as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }
  return r?.response?.data?.errors?.email?.[0] ?? r?.response?.data?.message ?? fallback
}
async function viewAsPartner(partnerUserId: number) {
  try {
    const res = await api.post<{ token: string }>(`/partner-users/${partnerUserId}/impersonate`)
    window.open(`${window.location.origin}/?impersonate=${encodeURIComponent(res.data.token)}`, "_blank", "noopener")
  } catch (e) { toast.error(errMsg(e, "Could not open partner view")) }
}

interface DetailResponse { data: Partner; unassigned_stores: UnassignedStore[] }

export default function PartnerDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const key = ["partner", id]
  const invalidate = () => qc.invalidateQueries({ queryKey: key })

  const { data, isLoading, isError } = useQuery({
    queryKey: key,
    queryFn: async () => (await api.get<DetailResponse>(`/partners/${id}`)).data,
    enabled: !!id,
  })

  const [intervalSec, setIntervalSec] = useState<number | null>(null)
  const [editOpen, setEditOpen] = useState(false)
  const [editName, setEditName] = useState("")
  const [editActive, setEditActive] = useState(true)
  const [editApp, setEditApp] = useState("")
  const [storeId, setStoreId] = useState("")
  const [showAdd, setShowAdd] = useState(false)
  const [nu, setNu] = useState({ name: "", email: "", password: "", role: "admin" })
  const [shopDomain, setShopDomain] = useState("")

  // Handle the return from the Shopify OAuth redirect (?connected=1|0).
  const [searchParams, setSearchParams] = useSearchParams()
  useEffect(() => {
    const connected = searchParams.get("connected")
    if (!connected) return
    if (connected === "1") { toast.success(`Connected ${searchParams.get("shop") ?? "store"}`); invalidate() }
    else toast.error(`Connect failed: ${searchParams.get("error") ?? "unknown error"}`)
    setSearchParams({}, { replace: true })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams])

  const connectStore = useMutation({
    mutationFn: () => api.post<{ mode: string; url?: string; message?: string }>("/shopify/connect", { shop_domain: shopDomain, partner_id: Number(id) }),
    onSuccess: (res) => {
      if (res.data.mode === "oauth" && res.data.url) { window.location.href = res.data.url; return }
      toast.success(res.data.message ?? "Store connected")
      setShopDomain("")
      invalidate()
    },
    onError: (e) => toast.error(errMsg(e, "Could not connect store")),
  })

  const savePartner = useMutation({
    mutationFn: () => api.put(`/partners/${id}`, { name: editName.trim(), is_active: editActive, shopify_app: editApp || null }),
    onSuccess: () => { toast.success("Partner updated"); setEditOpen(false); invalidate() },
    onError: (e) => toast.error(errMsg(e, "Could not update partner")),
  })
  // Shopify apps this backend serves (main public app + retailer-branded ones).
  const { data: apps } = useQuery({
    queryKey: ["shopify-apps"],
    queryFn: async () => (await api.get<{ data: { key: string | null; name: string }[] }>("/shopify/apps")).data.data,
  })
  const saveInterval = useMutation({
    mutationFn: (secs: number) => api.put(`/partners/${id}`, { sync_interval_seconds: secs }),
    onSuccess: () => { toast.success("Polling interval updated"); invalidate() },
    onError: (e) => toast.error(errMsg(e, "Could not update interval")),
  })
  const attachStore = useMutation({
    mutationFn: () => api.post(`/partners/${id}/stores`, { store_id: Number(storeId) }),
    onSuccess: () => { toast.success("Store attached"); setStoreId(""); invalidate() },
    onError: (e) => toast.error(errMsg(e, "Could not attach store")),
  })
  const detachStore = useMutation({
    mutationFn: (sid: number) => api.delete(`/partners/${id}/stores/${sid}`),
    onSuccess: () => { toast.success("Store detached"); invalidate() },
    onError: () => toast.error("Could not detach store"),
  })
  const roleMutation = useMutation({
    mutationFn: ({ uid, role }: { uid: number; role: string }) => api.put(`/partner-users/${uid}`, { role }),
    onSuccess: () => { toast.success("Role updated"); invalidate() },
    onError: () => toast.error("Could not update role"),
  })
  const addUser = useMutation({
    mutationFn: () => api.post(`/partners/${id}/users`, nu),
    onSuccess: () => { toast.success("Partner login created"); setNu({ name: "", email: "", password: "", role: "admin" }); setShowAdd(false); invalidate() },
    onError: (e) => toast.error(errMsg(e, "Could not create login")),
  })
  const removeUser = useMutation({
    mutationFn: (uid: number) => api.delete(`/partner-users/${uid}`),
    onSuccess: () => { toast.success("Login removed"); invalidate() },
    onError: () => toast.error("Could not remove login"),
  })
  const removePartner = useMutation({
    mutationFn: () => api.delete(`/partners/${id}`),
    onSuccess: () => { toast.success("Partner removed"); navigate("/partners") },
    onError: () => toast.error("Could not remove partner"),
  })

  if (isLoading) return <div className="text-muted-foreground">Loading partner…</div>
  if (isError || !data) return <div className="text-destructive">Partner not found.</div>

  const p = data.data
  const unassigned = data.unassigned_stores
  const curInterval = intervalSec ?? p.sync_interval_seconds
  const appName = apps?.find((a) => (a.key ?? null) === (p.shopify_app ?? null))?.name ?? "Liquor eCommerce Connect"

  return (
    <div className="space-y-6">
      <div className="flex items-center gap-3">
        <Button variant="ghost" size="sm" onClick={() => navigate("/partners")}>
          <ArrowLeft className="mr-1 size-4" /> Partners
        </Button>
        <h1 className="text-2xl font-semibold">{p.name}</h1>
        {!p.is_active && <Badge variant="destructive">inactive</Badge>}
        <Button
          size="sm"
          variant="outline"
          className="ml-auto"
          onClick={() => { setEditName(p.name); setEditActive(p.is_active); setEditApp(p.shopify_app ?? ""); setEditOpen(true) }}
        >
          <Pencil className="mr-1 size-4" /> Edit
        </Button>
      </div>

      <Dialog open={editOpen} onOpenChange={setEditOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit partner</DialogTitle></DialogHeader>
          <div className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="partner-name">Name</Label>
              <Input id="partner-name" value={editName} onChange={(e) => setEditName(e.target.value)} />
            </div>
            {apps && apps.length > 1 && (
              <div className="space-y-2">
                <Label htmlFor="partner-app">Shopify app</Label>
                <select
                  id="partner-app"
                  value={editApp}
                  onChange={(e) => setEditApp(e.target.value)}
                  className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                >
                  {apps.map((a) => <option key={a.key ?? ""} value={a.key ?? ""}>{a.name}</option>)}
                </select>
                <p className="text-xs text-muted-foreground">New stores for this partner connect through this app.</p>
              </div>
            )}
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={editActive} onChange={(e) => setEditActive(e.target.checked)} className="size-4" />
              Active (syncing enabled)
            </label>
          </div>
          <DialogFooter className="sm:justify-between">
            <Button
              variant="ghost"
              className="text-destructive"
              onClick={() => { if (confirm(`Remove partner "${p.name}"? Its stores become unassigned and its logins are deleted.`)) removePartner.mutate() }}
            >
              Delete partner
            </Button>
            <div className="flex gap-2">
              <Button variant="ghost" onClick={() => setEditOpen(false)}>Cancel</Button>
              <Button disabled={!editName.trim() || savePartner.isPending} onClick={() => savePartner.mutate()}>Save</Button>
            </div>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <div className="grid gap-4 sm:grid-cols-4">
        {[["Stores", p.stores.length], ["Orders", p.orders_count], ["Payouts", p.payouts_count], ["Products", p.products_count]].map(([label, val]) => (
          <Card key={label as string}><CardContent className="py-4">
            <div className="text-2xl font-semibold">{val as number}</div>
            <div className="text-xs text-muted-foreground">{label as string}</div>
          </CardContent></Card>
        ))}
      </div>

      <Card>
        <CardHeader><CardTitle>Client connect link</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <ol className="list-decimal space-y-1.5 pl-5 text-sm text-muted-foreground">
            <li>
              <span className="font-medium text-foreground">Get the store's address</span> (
              <code className="text-xs">their-store.myshopify.com</code>) from the client.
            </li>
            <li>
              <span className="font-medium text-foreground">Enable it in Shopify:</span> Partners → Apps → {appName} →
              Distribution → Custom distribution → enter the store (or its Shopify Plus organization).
            </li>
            <li>
              <span className="font-medium text-foreground">Send the owner this link.</span> They enter their store address and click
              Install on Shopify; the store is attached to this partner automatically.
            </li>
          </ol>
          <p className="text-xs text-muted-foreground">
            Stores that weren't enabled in step 2 see “This app can't be installed yet” on Shopify.
          </p>
          <div className="flex items-center gap-2">
            <Input readOnly value={p.connect_url} className="font-mono text-xs" onFocus={(e) => e.currentTarget.select()} />
            <Button size="sm" variant="outline" onClick={() => { navigator.clipboard?.writeText(p.connect_url); toast.success("Link copied") }}>Copy</Button>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Polling</CardTitle></CardHeader>
        <CardContent>
          <div className="flex items-end gap-2">
            <div className="space-y-1">
              <Label className="text-xs">Sync frequency</Label>
              <select
                className="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                value={curInterval}
                onChange={(e) => setIntervalSec(Number(e.target.value))}
              >
                <option value={900}>Every 15 minutes</option>
                <option value={3600}>Hourly</option>
                <option value={21600}>Every 6 hours</option>
                <option value={43200}>Every 12 hours</option>
                <option value={86400}>Daily</option>
                {![900, 3600, 21600, 43200, 86400].includes(curInterval) && (
                  <option value={curInterval}>Custom ({curInterval}s)</option>
                )}
              </select>
            </div>
            <Button size="sm" variant="outline" disabled={saveInterval.isPending} onClick={() => saveInterval.mutate(curInterval)}>Save</Button>
            <span className="pb-2 text-xs text-muted-foreground">Applies to all this partner's stores.</span>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Shopify connections</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Store</TableHead>
                  <TableHead>Domain</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="text-right">Orders</TableHead>
                  <TableHead className="text-right">Products</TableHead>
                  <TableHead>Last sync</TableHead>
                  <TableHead className="text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {p.stores.length === 0 && (
                  <TableRow><TableCell colSpan={7} className="py-6 text-center text-muted-foreground">No Shopify connections yet.</TableCell></TableRow>
                )}
                {p.stores.map((s) => (
                  <TableRow key={s.id}>
                    <TableCell className="font-medium">{s.name}</TableCell>
                    <TableCell className="text-muted-foreground">{s.shop_domain ?? "—"}</TableCell>
                    <TableCell><Badge variant={s.status === "healthy" ? "default" : "secondary"}>{s.status ?? "—"}</Badge></TableCell>
                    <TableCell className="text-right">{s.orders_count}</TableCell>
                    <TableCell className="text-right">{s.products_count}</TableCell>
                    <TableCell className="text-muted-foreground">{dt(s.last_synced_at)}</TableCell>
                    <TableCell className="text-right">
                      <Button size="sm" variant="ghost" className="text-destructive"
                        onClick={() => { if (confirm(`Detach ${s.name}?`)) detachStore.mutate(s.id) }}>Detach</Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          {/* Connect a new Shopify store directly under this partner. */}
          <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); if (shopDomain.trim()) connectStore.mutate() }}>
            <div className="space-y-1">
              <Label className="text-xs">Connect a Shopify store</Label>
              <Input value={shopDomain} onChange={(e) => setShopDomain(e.target.value)} placeholder="their-store.myshopify.com" className="w-72" />
            </div>
            <Button type="submit" size="sm" disabled={connectStore.isPending}>Connect store</Button>
          </form>

          {unassigned.length > 0 && (
            <div className="flex items-center gap-2 border-t pt-3">
              <span className="text-xs text-muted-foreground">Or attach an existing store:</span>
              <select className="border-input h-8 rounded-md border bg-transparent px-2 text-sm" value={storeId} onChange={(e) => setStoreId(e.target.value)}>
                <option value="">Select…</option>
                {unassigned.map((s) => <option key={s.id} value={s.id}>{s.name}{s.shop_domain ? ` (${s.shop_domain})` : ""}</option>)}
              </select>
              <Button size="sm" variant="outline" disabled={!storeId || attachStore.isPending} onClick={() => attachStore.mutate()}>Attach</Button>
            </div>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Partner logins</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Name</TableHead>
                  <TableHead>Email</TableHead>
                  <TableHead>Role</TableHead>
                  <TableHead className="text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {p.users.length === 0 && (
                  <TableRow><TableCell colSpan={4} className="py-6 text-center text-muted-foreground">No partner logins yet.</TableCell></TableRow>
                )}
                {p.users.map((u) => (
                  <TableRow key={u.id}>
                    <TableCell className="font-medium">{u.name}</TableCell>
                    <TableCell className="text-muted-foreground">{u.email}</TableCell>
                    <TableCell>
                      <select className="border-input h-8 rounded-md border bg-transparent px-2 text-sm"
                        value={u.role} onChange={(e) => roleMutation.mutate({ uid: u.id, role: e.target.value })}>
                        {PARTNER_ROLES.map((r) => <option key={r} value={r}>{r}</option>)}
                      </select>
                    </TableCell>
                    <TableCell className="text-right">
                      <Button size="sm" variant="outline" className="mr-2" onClick={() => viewAsPartner(u.id)}>View as</Button>
                      <Button size="sm" variant="ghost" className="text-destructive"
                        onClick={() => { if (confirm(`Remove ${u.email}?`)) removeUser.mutate(u.id) }}>Remove</Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          {showAdd ? (
            <form className="grid gap-3 rounded-md border p-3 sm:grid-cols-5" onSubmit={(e) => { e.preventDefault(); addUser.mutate() }}>
              <div className="space-y-1"><Label className="text-xs">Name</Label><Input value={nu.name} onChange={(e) => setNu({ ...nu, name: e.target.value })} required /></div>
              <div className="space-y-1"><Label className="text-xs">Email (not @liquorpilot.com)</Label><Input type="email" value={nu.email} onChange={(e) => setNu({ ...nu, email: e.target.value })} required /></div>
              <div className="space-y-1"><Label className="text-xs">Temp password</Label><Input type="password" value={nu.password} onChange={(e) => setNu({ ...nu, password: e.target.value })} required /></div>
              <div className="space-y-1"><Label className="text-xs">Role</Label>
                <select className="border-input flex h-9 w-full rounded-md border bg-transparent px-2 text-sm" value={nu.role} onChange={(e) => setNu({ ...nu, role: e.target.value })}>
                  {PARTNER_ROLES.map((r) => <option key={r} value={r}>{r}</option>)}
                </select>
              </div>
              <div className="flex items-end gap-2">
                <Button type="submit" size="sm" disabled={addUser.isPending}>Create</Button>
                <Button type="button" size="sm" variant="ghost" onClick={() => setShowAdd(false)}>Cancel</Button>
              </div>
            </form>
          ) : (
            <Button size="sm" variant="outline" onClick={() => setShowAdd(true)}>+ Add partner login</Button>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

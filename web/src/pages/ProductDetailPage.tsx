import { useParams, useNavigate } from "react-router-dom"
import { useQuery } from "@tanstack/react-query"
import { ArrowLeft } from "lucide-react"
import { api } from "@/lib/api"
import type { Product } from "@/lib/types"
import { Button } from "@/components/ui/button"
import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"

interface ProductOrder {
  id: number
  order_number: string | null
  status: string | null
  financial_status: string | null
  total_amount: string
  shopify_created_at: string | null
  store: string | null
}

function money(v: string | null | undefined) {
  return new Intl.NumberFormat("en-US", { style: "currency", currency: "USD" }).format(Number(v ?? 0))
}
function dt(v: string | null) {
  return v ? new Date(v).toLocaleString() : "—"
}
function priceRange(p: Product) {
  return p.price_min === p.price_max ? money(p.price_min) : `${money(p.price_min)} – ${money(p.price_max)}`
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="text-sm font-medium">{children}</div>
    </div>
  )
}

export default function ProductDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()

  const { data, isLoading, isError } = useQuery({
    queryKey: ["product", id],
    queryFn: async () =>
      (await api.get<{ product: Product; orders: ProductOrder[] }>(`/products/${id}`)).data,
    enabled: !!id,
  })

  if (isLoading) return <div className="text-muted-foreground">Loading product…</div>
  if (isError || !data) return <div className="text-destructive">Product not found.</div>

  const { product, orders } = data

  return (
    <div className="space-y-6">
      <div className="flex items-center gap-3">
        <Button variant="ghost" size="sm" onClick={() => navigate("/products")}>
          <ArrowLeft className="mr-1 size-4" /> Products
        </Button>
        <h1 className="text-2xl font-semibold">{product.title}</h1>
        {product.status && (
          <Badge variant={product.status === "active" ? "default" : "secondary"}>{product.status}</Badge>
        )}
      </div>

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader><CardTitle>Product details</CardTitle></CardHeader>
          <CardContent className="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <Field label="Store">{product.store.name}</Field>
            <Field label="Vendor">{product.vendor ?? "—"}</Field>
            <Field label="Type">{product.product_type ?? "—"}</Field>
            <Field label="Variants">{product.variants_count}</Field>
            <Field label="Inventory">{product.total_inventory}</Field>
            <Field label="Price">{priceRange(product)}</Field>
            <Field label="Shopify ID">{product.shopify_id}</Field>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Orders</CardTitle></CardHeader>
          <CardContent>
            <div className="text-3xl font-semibold">{orders.length}</div>
            <p className="mt-1 text-sm text-muted-foreground">
              recent order{orders.length === 1 ? "" : "s"} containing this product
            </p>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader><CardTitle>Orders with this product</CardTitle></CardHeader>
        <CardContent>
          <div className="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Order</TableHead>
                  <TableHead>Store</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>Financial</TableHead>
                  <TableHead>Placed</TableHead>
                  <TableHead className="text-right">Total</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {orders.length === 0 && (
                  <TableRow>
                    <TableCell colSpan={6} className="py-8 text-center text-muted-foreground">
                      No orders reference this product yet.
                    </TableCell>
                  </TableRow>
                )}
                {orders.map((o) => (
                  <TableRow
                    key={o.id}
                    onClick={() => navigate(`/orders/${o.id}`)}
                    className="cursor-pointer"
                  >
                    <TableCell className="font-medium">{o.order_number ?? o.id}</TableCell>
                    <TableCell>{o.store ?? "—"}</TableCell>
                    <TableCell>
                      {o.status && (
                        <Badge variant={o.status === "cancelled" ? "destructive" : "secondary"}>{o.status}</Badge>
                      )}
                    </TableCell>
                    <TableCell className="text-muted-foreground">{o.financial_status ?? "—"}</TableCell>
                    <TableCell className="text-muted-foreground">{dt(o.shopify_created_at)}</TableCell>
                    <TableCell className="text-right">{money(o.total_amount)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </CardContent>
      </Card>
    </div>
  )
}

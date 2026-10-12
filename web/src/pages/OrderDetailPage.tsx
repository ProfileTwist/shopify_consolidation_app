import { useParams, useNavigate } from "react-router-dom"
import { useQuery } from "@tanstack/react-query"
import { ArrowLeft } from "lucide-react"
import { api } from "@/lib/api"
import type { SalesOrder } from "@/lib/types"
import { Button } from "@/components/ui/button"
import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableFooter,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"

function money(v: string | null | undefined, currency = "USD") {
  return new Intl.NumberFormat("en-US", { style: "currency", currency }).format(Number(v ?? 0))
}
function dt(v: string | null) {
  return v ? new Date(v).toLocaleString() : "—"
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="text-sm font-medium">{children}</div>
    </div>
  )
}

export default function OrderDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()

  const { data: order, isLoading, isError } = useQuery({
    queryKey: ["order", id],
    queryFn: async () => (await api.get<{ data: SalesOrder }>(`/orders/${id}`)).data.data,
    enabled: !!id,
  })

  if (isLoading) return <div className="text-muted-foreground">Loading order…</div>
  if (isError || !order) return <div className="text-destructive">Order not found.</div>

  const cur = order.currency || "USD"
  const items = order.line_items ?? []
  const itemsTotal = items.reduce((s, li) => s + Number(li.total_price), 0)

  return (
    <div className="space-y-6">
      <div className="flex items-center gap-3">
        <Button variant="ghost" size="sm" onClick={() => navigate("/")}>
          <ArrowLeft className="mr-1 size-4" /> Orders
        </Button>
        <h1 className="text-2xl font-semibold">Order {order.order_number ?? order.shopify_id}</h1>
        {order.status && <Badge variant={order.status === "cancelled" ? "destructive" : "secondary"}>{order.status}</Badge>}
      </div>

      <div className="grid gap-4 lg:grid-cols-3">
        {/* Summary */}
        <Card className="lg:col-span-2">
          <CardHeader><CardTitle>Order details</CardTitle></CardHeader>
          <CardContent className="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <Field label="Store">{order.connection.name}</Field>
            <Field label="Financial status">
              <Badge variant={["refunded", "partially_refunded", "voided"].includes(order.financial_status ?? "") ? "destructive" : "default"}>
                {order.financial_status ?? "—"}
              </Badge>
            </Field>
            <Field label="Fulfillment">{order.fulfillment_status ?? "—"}</Field>
            <Field label="Account">{order.account_name ?? "—"}</Field>
            <Field label="Customer email">{order.customer_email ?? "—"}</Field>
            <Field label="Currency">{cur}</Field>
            <Field label="Placed at">{dt(order.shopify_created_at)}</Field>
            <Field label="Last updated">{dt(order.shopify_updated_at)}</Field>
            <Field label="Shopify ID">{order.shopify_id}</Field>
            {order.cancelled_at && <Field label="Cancelled at">{dt(order.cancelled_at)}</Field>}
            {order.cancel_reason && <Field label="Cancel reason">{order.cancel_reason}</Field>}
          </CardContent>
        </Card>

        {/* Total */}
        <Card>
          <CardHeader><CardTitle>Total</CardTitle></CardHeader>
          <CardContent>
            <div className="text-3xl font-semibold">{money(order.total_amount, cur)}</div>
            <p className="mt-1 text-sm text-muted-foreground">{items.length} line item{items.length === 1 ? "" : "s"}</p>
          </CardContent>
        </Card>
      </div>

      {/* Line items */}
      <Card>
        <CardHeader><CardTitle>Line items</CardTitle></CardHeader>
        <CardContent>
          <div className="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Product</TableHead>
                  <TableHead className="text-right">Qty</TableHead>
                  <TableHead className="text-right">Unit price</TableHead>
                  <TableHead className="text-right">Line total</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.length === 0 && (
                  <TableRow>
                    <TableCell colSpan={4} className="py-8 text-center text-muted-foreground">
                      No line items on this order.
                    </TableCell>
                  </TableRow>
                )}
                {items.map((li) => (
                  <TableRow key={li.id}>
                    <TableCell className="font-medium">
                      {li.product ? (
                        <button
                          type="button"
                          onClick={() => navigate(`/products/${li.product!.id}`)}
                          className="text-left text-primary underline-offset-4 hover:underline"
                        >
                          {li.product.title ?? li.product_name ?? "—"}
                        </button>
                      ) : (
                        li.product_name ?? "—"
                      )}
                    </TableCell>
                    <TableCell className="text-right">{Number(li.quantity)}</TableCell>
                    <TableCell className="text-right">{money(li.unit_price, cur)}</TableCell>
                    <TableCell className="text-right">{money(li.total_price, cur)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
              {items.length > 0 && (
                <TableFooter>
                  <TableRow>
                    <TableCell colSpan={3} className="text-right font-medium">Items total</TableCell>
                    <TableCell className="text-right font-medium">{money(String(itemsTotal), cur)}</TableCell>
                  </TableRow>
                </TableFooter>
              )}
            </Table>
          </div>
        </CardContent>
      </Card>
    </div>
  )
}

import { useState } from "react"
import { useNavigate } from "react-router-dom"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { toast } from "sonner"
import { api } from "@/lib/api"
import type { Partner } from "@/lib/types"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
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

function errMsg(e: unknown, fallback: string) {
  const r = e as { response?: { data?: { message?: string } } }
  return r?.response?.data?.message ?? fallback
}

interface PartnersResponse { data: Partner[] }

export default function PartnersPage() {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [name, setName] = useState("")

  const { data, isLoading } = useQuery({
    queryKey: ["partners"],
    queryFn: async () => (await api.get<PartnersResponse>("/partners")).data.data,
  })
  const partners = data ?? []

  const create = useMutation({
    mutationFn: () => api.post<{ id: number }>("/partners", { name }),
    onSuccess: (res) => {
      toast.success("Partner created")
      setName("")
      qc.invalidateQueries({ queryKey: ["partners"] })
      navigate(`/partners/${res.data.id}`)
    },
    onError: (e) => toast.error(errMsg(e, "Could not create partner")),
  })

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">Partners</h1>
        <p className="text-sm text-muted-foreground">
          Organizations that own one or more Shopify stores. Click a partner to see its connections and logins.
        </p>
      </div>

      <Card>
        <CardHeader><CardTitle>Add a partner</CardTitle></CardHeader>
        <CardContent>
          <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); if (name.trim()) create.mutate() }}>
            <div className="space-y-1">
              <Label className="text-xs">Partner (organization) name</Label>
              <Input value={name} onChange={(e) => setName(e.target.value)} className="w-72" placeholder="e.g. Acme Liquor Group" />
            </div>
            <Button type="submit" size="sm" disabled={create.isPending}>Create partner</Button>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Partners</CardTitle></CardHeader>
        <CardContent>
          <div className="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Partner</TableHead>
                  <TableHead className="text-right">Stores</TableHead>
                  <TableHead className="text-right">Logins</TableHead>
                  <TableHead className="text-right">Orders</TableHead>
                  <TableHead className="text-right">Products</TableHead>
                  <TableHead>Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {isLoading && (
                  <TableRow><TableCell colSpan={6} className="py-8 text-center text-muted-foreground">Loading…</TableCell></TableRow>
                )}
                {!isLoading && partners.length === 0 && (
                  <TableRow><TableCell colSpan={6} className="py-8 text-center text-muted-foreground">No partners yet — add one above.</TableCell></TableRow>
                )}
                {partners.map((p) => (
                  <TableRow key={p.id} className="cursor-pointer" onClick={() => navigate(`/partners/${p.id}`)}>
                    <TableCell className="font-medium">{p.name}</TableCell>
                    <TableCell className="text-right">{p.stores.length}</TableCell>
                    <TableCell className="text-right">{p.users.length}</TableCell>
                    <TableCell className="text-right">{p.orders_count}</TableCell>
                    <TableCell className="text-right">{p.products_count}</TableCell>
                    <TableCell>{p.is_active ? <Badge>active</Badge> : <Badge variant="destructive">inactive</Badge>}</TableCell>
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

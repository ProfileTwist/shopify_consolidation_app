import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from "recharts"
import {
  ChartContainer,
  ChartLegend,
  ChartLegendContent,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from "@/components/ui/chart"

interface Point {
  month: string // "YYYY-MM"
  orders_total: number
  payouts_net: number
}

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"]
function monthLabel(ym: string) {
  const [y, m] = ym.split("-")
  return `${MONTHS[Number(m) - 1] ?? m} '${y.slice(2)}`
}
function money(v: number) {
  return new Intl.NumberFormat("en-US", { style: "currency", currency: "USD", notation: "compact", maximumFractionDigits: 1 }).format(v)
}

const chartConfig = {
  orders_total: { label: "Orders total", color: "var(--chart-1, #2563eb)" },
  payouts_net: { label: "Payouts net", color: "var(--chart-2, #16a34a)" },
} satisfies ChartConfig

export default function MonthlyChart({ data }: { data: Point[] }) {
  const rows = data.map((d) => ({ ...d, label: monthLabel(d.month) }))

  return (
    <ChartContainer config={chartConfig} className="aspect-auto h-[300px] w-full">
      <BarChart data={rows} margin={{ left: 4, right: 8, top: 8 }}>
        <CartesianGrid vertical={false} />
        <XAxis dataKey="label" tickLine={false} axisLine={false} tickMargin={8} />
        <YAxis tickLine={false} axisLine={false} width={56} tickFormatter={(v) => money(Number(v))} />
        <ChartTooltip
          content={<ChartTooltipContent formatter={(value, name) => (
            <div className="flex w-full items-center justify-between gap-3">
              <span className="text-muted-foreground">{chartConfig[name as keyof typeof chartConfig]?.label ?? name}</span>
              <span className="font-mono font-medium tabular-nums">{money(Number(value))}</span>
            </div>
          )} />}
        />
        <ChartLegend content={<ChartLegendContent />} />
        <Bar dataKey="orders_total" fill="var(--color-orders_total)" radius={[3, 3, 0, 0]} />
        <Bar dataKey="payouts_net" fill="var(--color-payouts_net)" radius={[3, 3, 0, 0]} />
      </BarChart>
    </ChartContainer>
  )
}

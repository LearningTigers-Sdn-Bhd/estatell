import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';

export function NightlyBookingsChart({
    nights,
}: {
    nights: { date: string; booked: number }[];
}) {
    return (
        <ChartContainer
            aria-label="Booked units by night of the month"
            className="aspect-auto h-48 w-full"
            config={{
                booked: { label: 'Booked units', color: 'var(--primary)' },
            }}
        >
            <BarChart
                accessibilityLayer
                data={nights}
                margin={{ left: 0, right: 8, top: 6, bottom: 0 }}
            >
                <CartesianGrid vertical={false} />
                <XAxis
                    dataKey="date"
                    tickFormatter={(date: string) =>
                        String(Number(date.slice(-2)))
                    }
                    minTickGap={12}
                    axisLine={false}
                    tickLine={false}
                />
                <YAxis
                    allowDecimals={false}
                    domain={[0, (max: number) => Math.max(1, max)]}
                    axisLine={false}
                    tickLine={false}
                    width={30}
                />
                <ChartTooltip content={<ChartTooltipContent />} />
                <Bar
                    dataKey="booked"
                    fill="var(--color-booked)"
                    maxBarSize={30}
                    radius={[2, 2, 0, 0]}
                />
            </BarChart>
        </ChartContainer>
    );
}

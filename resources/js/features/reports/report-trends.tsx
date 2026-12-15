import { PropertyMoney } from '@/components/app/property-money';
import type { Chart } from '@/features/reports/types';
export function ReportTrends({ chart }: { chart: Chart }) {
    const series =
        'series' in chart
            ? chart.series
            : [
                  {
                      key: 'codes',
                      label: 'Leading transaction codes',
                      points: chart.codes,
                  },
                  {
                      key: 'periods',
                      label: 'Revenue by period',
                      points: chart.periods,
                  },
              ];
    if (!series.some((s) => s.points.length)) return null;
    return (
        <details>
            <summary className="cursor-pointer font-medium">
                Trends and breakdowns
            </summary>
            <div className="mt-3 grid gap-3 md:grid-cols-2">
                {series.map((s) => (
                    <section
                        className="max-h-72 overflow-auto rounded-xl border bg-card p-3"
                        key={s.key}
                    >
                        <h2 className="font-medium">{s.label}</h2>
                        {s.points.map((p) => (
                            <div
                                key={p.label}
                                className="flex justify-between gap-3 border-b py-2 text-sm"
                            >
                                <span>{p.label}</span>
                                {p.value === null ? (
                                    '—'
                                ) : s.key === 'occupancy' ? (
                                    p.value + '%'
                                ) : (
                                    <PropertyMoney amount={String(p.value)} />
                                )}
                            </div>
                        ))}
                    </section>
                ))}
            </div>
        </details>
    );
}

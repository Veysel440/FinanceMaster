import React from "react";
import {
    CartesianGrid, Cell, Legend, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis,
} from "recharts";
import { formatMoney, formatMonth } from "../utils/format";
import { EmptyState } from "./StateViews";

const COLORS = ["#2563eb", "#f59e0b", "#10b981", "#ef4444", "#8b5cf6", "#ec4899", "#14b8a6", "#64748b"];

type Fmt = { currency: string; locale: string };

// İpucu kutusu açık/koyu temada sayfa renklerini izler.
const tooltipStyle: React.CSSProperties = {
    background: "var(--background)",
    color: "var(--foreground)",
    border: "1px solid rgb(148 163 184 / 0.4)",
    borderRadius: 6,
};

export function TrendChart({ rows, currency, locale }: { rows: { month: string; income: number; expense: number }[] } & Fmt) {
    if (rows.length === 0) return <EmptyState title="Henüz trend verisi yok" hint="İşlem ekledikçe aylık grafik oluşur." />;
    const money = (v: number) => formatMoney(v, currency, locale);

    return (
        <ResponsiveContainer width="100%" height={320}>
            <LineChart data={rows}>
                <CartesianGrid strokeDasharray="3 3" />
                <XAxis dataKey="month" tickFormatter={(m) => formatMonth(m, locale)} />
                <YAxis width={90} tickFormatter={money} />
                <Tooltip contentStyle={tooltipStyle} formatter={(v) => money(Number(v))} labelFormatter={(m) => formatMonth(String(m), locale)} />
                <Legend />
                <Line type="monotone" dataKey="income" stroke="#16a34a" name="Gelir" strokeWidth={2} />
                <Line type="monotone" dataKey="expense" stroke="#dc2626" name="Gider" strokeWidth={2} />
            </LineChart>
        </ResponsiveContainer>
    );
}

export function CategoryPie({ rows, currency, locale }: { rows: { category: string; total: number }[] } & Fmt) {
    if (rows.length === 0) return <EmptyState title="Bu dönemde gider yok" />;

    return (
        <>
            <ResponsiveContainer width="100%" height={300}>
                <PieChart>
                    <Pie data={rows} dataKey="total" nameKey="category" cx="50%" cy="50%" outerRadius={100}>
                        {rows.map((_, i) => <Cell key={i} fill={COLORS[i % COLORS.length]} />)}
                    </Pie>
                    <Tooltip contentStyle={tooltipStyle} itemStyle={{ color: "var(--foreground)" }} formatter={(v) => formatMoney(Number(v), currency, locale)} />
                    <Legend />
                </PieChart>
            </ResponsiveContainer>
            {/* Ekran okuyucular ve kesin değerler için tablo özeti */}
            <table className="mt-2 w-full text-sm">
                <caption className="sr-only">Kategoriye göre giderler</caption>
                <tbody>
                    {rows.map((r) => (
                        <tr key={r.category} className="border-b border-gray-200 dark:border-gray-700">
                            <th scope="row" className="py-1 text-left font-normal">{r.category}</th>
                            <td className="tabular-nums py-1 text-right">{formatMoney(r.total, currency, locale)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}

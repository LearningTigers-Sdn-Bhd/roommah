import type { Pagination } from '@/components/app/page-links';
type Option = { value: string; label: string };
export type Column = {
    key: string;
    label: string;
    align: 'left' | 'center' | 'right';
    visible: boolean;
    money: boolean;
};
type Point = { label: string; value: string | number | null };
export type Chart =
    | { series: { label: string; points: Point[]; key: string }[] }
    | { codes: Point[]; periods: Point[] };
export type Report = {
    report: string;
    title: string;
    category: string;
    layout: { orientation: string; columns: Column[] };
    columns: Column[];
    rows: { key: string | number; cells: Record<string, string> }[];
    pagination: Pagination;
    totals: Record<string, string> | null;
    filters: Record<string, string>;
    sort: string;
    maxRangeDays: number | null;
    oneDate: boolean;
    fixedOrder: boolean;
    canEditLayout: boolean;
    canExport: boolean;
    currency: string;
    note: string | null;
    orientationOptions: Option[];
    groupOptions: Option[];
    chart: Chart | null;
};
export type Tab = { label: string; href: string; active: boolean };

export type Option = { value: string; label: string };
export function options(items: Option[]) {
    return Object.fromEntries(
        items.map(({ value, label }) => [value, label]),
    ) as Record<string, string>;
}

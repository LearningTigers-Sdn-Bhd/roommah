/** A rough age such as "12 min", "2 h 10 min" or "3 days". */
export function duration(seconds: number): string {
    const minutes = Math.max(0, Math.round(seconds / 60));
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 48 * 60) {
        const rest = minutes % 60;
        return `${Math.floor(minutes / 60)} h${rest ? ` ${rest} min` : ''}`;
    }
    return `${Math.round(minutes / 1440)} days`;
}

export function secondsSince(value: string): number {
    return (Date.now() - new Date(value).getTime()) / 1000;
}

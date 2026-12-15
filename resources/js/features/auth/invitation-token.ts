export function extractInvitationToken(url: string): string {
    const pathname = url.split(/[?#]/, 1)[0] ?? '';
    const segments = pathname.split('/').filter(Boolean);
    const rawToken = segments.at(-1) ?? '';

    try {
        return decodeURIComponent(rawToken);
    } catch {
        return rawToken;
    }
}

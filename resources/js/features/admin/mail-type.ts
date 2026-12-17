export function typeLabel(type: string | null) {
    if (!type) return 'Unspecified';
    const words = type
        .replace(/(Notification|Notice)$/, '')
        .replace(/([a-z0-9])([A-Z])/g, '$1 $2');
    return words.charAt(0).toUpperCase() + words.slice(1).toLowerCase();
}

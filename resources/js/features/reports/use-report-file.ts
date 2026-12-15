import { useState } from 'react';
// Inertia's client only supports text responses. Keep binary exports out of page history.
export function useReportFile() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    function download(url: string, payload: object, name: string) {
        if (busy) return;
        const token = document.cookie
            .split('; ')
            .find((part) => part.startsWith('XSRF-TOKEN='));
        if (!token) {
            setError('Refresh the page to renew your session, then try again.');
            return;
        }
        setError('');
        setBusy(true);
        const request = new XMLHttpRequest();
        request.open('POST', url);
        request.setRequestHeader(
            'X-XSRF-TOKEN',
            decodeURIComponent(token.slice(11)),
        );
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('Content-Type', 'application/json');
        request.responseType = 'blob';
        request.onloadend = () => setBusy(false);
        request.onerror = () =>
            setError(
                'Connection lost. Check your connection before exporting again.',
            );
        request.onload = async () => {
            const file: Blob = request.response;
            if (file.type.includes('json')) {
                const body = JSON.parse(await file.text());
                setError(
                    body.error?.message ??
                        body.message ??
                        'Export failed. Check the filters and try again.',
                );
                return;
            }
            if (request.status !== 200 || file.type.includes('html')) {
                setError(
                    'Export failed (' +
                        request.status +
                        '). Refresh and check your access.',
                );
                return;
            }
            const a = document.createElement('a');
            a.href = URL.createObjectURL(file);
            a.download = name;
            a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 60000);
        };
        request.send(JSON.stringify(payload));
    }
    return { busy, error, download };
}

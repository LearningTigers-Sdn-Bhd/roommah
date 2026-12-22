// Matches App\Data\AiAssistant\StaffChatRowData.
export type ChatRow = {
    id: string;
    place: string;
    status: 'waiting' | 'resolved' | 'assistant' | 'closed';
    escalatedAt: string | null;
    lastAt: string | null;
    preview: string | null;
    turns: number;
    roomNumber: string | null;
    guestName: string | null;
    reservationId: number | null;
    stayId: number | null;
    resolvedAt: string | null;
    resolvedByName: string | null;
};

export function chatName(row: ChatRow): string {
    return (
        row.guestName ??
        (row.roomNumber
            ? 'Room ' + row.roomNumber
            : row.place === 'stay'
              ? 'Staying guest'
              : row.place === 'lobby'
                ? 'Lobby guest'
                : 'Guest')
    );
}

export const placeLabels: Record<string, string> = {
    lobby: 'Lobby page',
    stay: 'Stay page',
    api: 'Chat API',
};

export const statusLabels = {
    waiting: { label: 'Needs reply', tone: 'warning' },
    resolved: { label: 'Resolved', tone: 'success' },
    assistant: { label: 'Assistant', tone: 'neutral' },
    closed: { label: 'Closed', tone: 'neutral' },
} as const;

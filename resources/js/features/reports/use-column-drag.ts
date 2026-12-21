import {
    useEffect,
    useRef,
    useState,
    type PointerEvent,
    type KeyboardEvent,
} from 'react';

type Drag = {
    pointer: number;
    from: number;
    to: number;
    rows: HTMLElement[];
    bounds: DOMRect[];
    startY: number;
    startScroll: number;
    y: number;
    frame: number;
};

export function useColumnDrag(move: (from: number, to: number) => void) {
    const viewport = useRef<HTMLDivElement>(null);
    const drag = useRef<Drag | null>(null);
    const [active, setActive] = useState<number | null>(null);

    function clear() {
        const state = drag.current;
        if (!state) return;
        cancelAnimationFrame(state.frame);
        for (const row of state.rows) row.style.removeProperty('translate');
        drag.current = null;
    }

    useEffect(() => clear, []);

    function cancel() {
        clear();
        setActive(null);
    }

    function position(state: Drag) {
        const container = viewport.current;
        if (!container) return;
        const { bounds, from, rows } = state;
        const origin = bounds[from];
        // Use original row centers so wrapped labels and displaced rows do not shift the drop target.
        const delta =
            state.y - state.startY + container.scrollTop - state.startScroll;
        const offset = Math.max(
            bounds[0].top - origin.top,
            Math.min(delta, bounds[bounds.length - 1].bottom - origin.bottom),
        );
        // Swap when the leading edge crosses the neighboring row's midpoint.
        const edge = (offset > 0 ? origin.bottom : origin.top) + offset;
        state.to = bounds.filter(
            (rect, i) => i !== from && edge >= rect.top + rect.height / 2,
        ).length;
        rows.forEach((row, index) => {
            const shift =
                index === from
                    ? offset
                    : index > from && index <= state.to
                      ? -origin.height
                      : index < from && index >= state.to
                        ? origin.height
                        : 0;
            row.style.translate = '0 ' + shift + 'px';
        });
    }

    function scrollAtEdge() {
        const state = drag.current;
        const container = viewport.current;
        if (!state || !container) return;
        const { top, bottom } = container.getBoundingClientRect();
        const speed = state.y < top + 32 ? -8 : state.y > bottom - 32 ? 8 : 0;
        if (speed) {
            container.scrollTop += speed;
            position(state);
        }
        state.frame = requestAnimationFrame(scrollAtEdge);
    }

    function handle(index: number) {
        return {
            onPointerDown(event: PointerEvent<HTMLButtonElement>) {
                const list = event.currentTarget.closest('ul');
                if (
                    !list ||
                    !viewport.current ||
                    !event.isPrimary ||
                    event.button !== 0 ||
                    drag.current
                )
                    return;
                event.currentTarget.setPointerCapture(event.pointerId);
                const rows = Array.from(
                    list.querySelectorAll<HTMLElement>(':scope > li'),
                );
                drag.current = {
                    pointer: event.pointerId,
                    from: index,
                    to: index,
                    rows,
                    bounds: rows.map((row) => row.getBoundingClientRect()),
                    startY: event.clientY,
                    y: event.clientY,
                    startScroll: viewport.current.scrollTop,
                    frame: 0,
                };
            },
            onPointerMove(event: PointerEvent<HTMLButtonElement>) {
                const state = drag.current;
                if (!state || state.pointer !== event.pointerId) return;
                if (!state.frame) {
                    if (Math.abs(event.clientY - state.startY) < 4) return;
                    setActive(index);
                    state.frame = requestAnimationFrame(scrollAtEdge);
                }
                state.y = event.clientY;
                position(state);
            },
            onPointerUp(event: PointerEvent<HTMLButtonElement>) {
                const state = drag.current;
                if (!state || state.pointer !== event.pointerId) return;
                if (state.frame) {
                    state.y = event.clientY;
                    position(state);
                }
                cancel();
                if (state.to !== state.from) move(state.from, state.to);
            },
            onLostPointerCapture: cancel,
            onKeyDown(event: KeyboardEvent<HTMLButtonElement>) {
                if (
                    drag.current ||
                    !['ArrowUp', 'ArrowDown'].includes(event.key)
                )
                    return;
                event.preventDefault();
                const button = event.currentTarget;
                move(index, index + (event.key === 'ArrowUp' ? -1 : 1));
                requestAnimationFrame(() => {
                    button.focus({ preventScroll: true });
                    button.scrollIntoView({ block: 'nearest' });
                });
            },
        };
    }
    return { viewport, active, handle, cancel };
}

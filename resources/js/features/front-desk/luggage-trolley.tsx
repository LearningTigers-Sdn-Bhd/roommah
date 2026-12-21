export function LuggageTrolley() {
    return (
        <svg
            aria-hidden
            viewBox="0 0 570 180"
            className="pointer-events-none absolute right-0 bottom-0 hidden h-full w-[55%] text-primary @lg:block"
            preserveAspectRatio="xMaxYMax meet"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.2"
            strokeLinejoin="round"
            strokeLinecap="round"
        >
            {/* Lobby windows */}
            <g opacity=".32">
                {[133, 275, 417].map((x) => (
                    <path
                        key={x}
                        transform={`translate(${x} 0)`}
                        d="M0 157V80a60 60 0 0 1 120 0v77M0 80h120M60 20v137M18 38l42 42 42-42"
                    />
                ))}
                <path d="M74 157h496M32 173h538M107 166h53m310 0h83" />
            </g>
            <ellipse
                cx="332"
                cy="173"
                rx="119"
                ry="4"
                fill="currentColor"
                opacity=".1"
                stroke="none"
            />
            {/* Bell cart */}
            <g fill="var(--card)">
                <circle cx="329" cy="10" r="6" />
                <path d="M325 16h8v8h-8zM249 151V86q0-64 80-64t80 64v65h-6V86q0-58-74-58t-74 58v65z" />
                {[272, 386].map((x) => (
                    <g key={x}>
                        <circle cx={x} cy="164" r="9" />
                        <circle cx={x} cy="164" r="4" />
                    </g>
                ))}
                <rect x="236" y="148" width="186" height="9" rx="4" />
                <rect x="264" y="99" width="130" height="49" rx="8" />
                <rect x="278" y="62" width="88" height="37" rx="6" />
                <path d="M309 62v-6q0-4 4-4h18q4 0 4 4v6h-4v-6h-18v6z" />
            </g>
            <g fill="currentColor" fillOpacity=".11">
                <rect x="264" y="99" width="130" height="49" rx="8" />
                <path d="M283 99h8v49h-8zM367 99h8v49h-8zM294 62h5v37h-5zM345 62h5v37h-5z" />
                <path d="M264 113h130M278 73h88M317 119h24v5h-24z" />
            </g>
            <path
                fill="var(--card)"
                d="M281 110h12v7h-12zM365 110h12v7h-12zM335 57l15 21-11 7-10-16z"
            />
            {/* Potted leaves */}
            <g fill="var(--card)">
                <path d="M480 131q-39-22-39-52 32 9 39 52M483 130q-24-48 1-82 21 32-1 82M486 131q5-47 42-61-2 37-42 61Z" />
                <path d="M465 133h37l-5 33h-27zM462 127h43v7h-43z" />
            </g>
            <path
                d="M483 127V70m-4 57-27-34m36 34 28-41M475 141l2 18m6-18v18m9-18-2 18"
                opacity=".55"
            />
        </svg>
    );
}

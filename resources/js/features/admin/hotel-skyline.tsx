export function HotelSkyline() {
    return (
        <svg
            aria-hidden
            viewBox="0 0 570 180"
            className="pointer-events-none absolute right-0 bottom-0 hidden h-full w-[55%] text-primary @lg:block"
            preserveAspectRatio="xMaxYMax meet"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.3"
            strokeLinejoin="round"
            strokeLinecap="round"
        >
            <defs>
                <pattern
                    id="hotel-windows"
                    width="23"
                    height="24"
                    patternUnits="userSpaceOnUse"
                >
                    <path
                        d="M4 4h10v14H4z"
                        fill="currentColor"
                        fillOpacity=".09"
                    />
                    <path d="M9 4v14M2 18h14" />
                </pattern>
                <pattern
                    id="hotel-shade"
                    width="6"
                    height="6"
                    patternUnits="userSpaceOnUse"
                >
                    <path d="M2 0v6" opacity=".32" />
                </pattern>
                <g id="hotel-tree">
                    <path d="M0 0v-24" />
                    <path
                        d="M0-9C-18-9-4-61 0-65C4-61 18-9 0-9Z"
                        fill="currentColor"
                        fillOpacity=".14"
                    />
                </g>
            </defs>
            <circle
                cx="435"
                cy="68"
                r="49"
                fill="currentColor"
                fillOpacity=".07"
                stroke="none"
            />
            <g opacity=".3">
                <path d="M0 174Q84 161 168 110Q215 83 288 107M408 107Q468 114 525 72L570 44M420 127Q520 115 570 79" />
                <path d="M43 180Q160 154 203 123T262 114M475 141Q529 129 570 103M74 87h91m-83-5h19a11 11 0 0 1 19-7a16 16 0 0 1 30 7h31M473 40h27a9 9 0 0 1 16-5a13 13 0 0 1 24 5h34" />
                <path d="M173 50q7-2 11 4q2-7 10-7m8-13q6-2 10 3q2-6 8-6m219 32q5-2 9 3q2-6 7-6" />
            </g>
            <g opacity=".72">
                <path d="M75 179h495M131 173h356" />
                <g fill="var(--card)">
                    <path d="M183 173V99h90v74ZM360 173V99h102v74Z" />
                    <path d="M178 99v-6h279l10 6zM194 93V81h50v12m148 0V81h44v12" />
                    <path d="M254 173V59l55-25 58 25v114Z" />
                    <path d="M245 60l64-31 68 31v5H245Z" />
                </g>
                <path
                    d="M309 29V5q9-6 22 0v12q-12-6-22 0"
                    fill="currentColor"
                    fillOpacity=".23"
                />
                <path d="M268 57h84l-43-20Z" />
                <circle cx="309" cy="49" r="4" />
                <path
                    d="M188 100h62v42h-62zM369 100h90v42h-90zM258 72h106v48H258Z"
                    fill="url(#hotel-windows)"
                    stroke="none"
                />
                <path d="M183 146h71m113 0h95M254 122h113M254 70h113M263 128h95v5h-95zM260 167h102v6H260z" />
                <path
                    d="M184 150h69v22h-69zM368 150h93v22h-93z"
                    fill="url(#hotel-shade)"
                />
                {[270, 301, 332].map((x) => (
                    <path
                        key={x}
                        d={`M${x} 167v-18a10 10 0 0 1 20 0v18z`}
                        fill="currentColor"
                        fillOpacity=".15"
                    />
                ))}
                <path d="M311 140v27m-10-16h20M280 140v27m62-27v27" />
                <use
                    href="#hotel-tree"
                    transform="translate(158 173) scale(1.25)"
                />
                <use
                    href="#hotel-tree"
                    transform="translate(133 173) scale(.8)"
                />
                <use
                    href="#hotel-tree"
                    transform="translate(487 173) scale(1.48)"
                />
                <use href="#hotel-tree" transform="translate(512 173)" />
                <path
                    d="M83 179q0-15 16-14q9-18 25-6q12-5 19 8q18-6 26 5q14-21 34-9q14-4 18 10M413 173q1-15 14-13q11-13 23-3q15-4 21 11q11-9 27-2q15-9 26 0q8-14 22-10q12-16 27-8v31"
                    fill="var(--card)"
                />
            </g>
        </svg>
    );
}

{{-- Glass / Apple-Card: diagonal navy gradient + radial gold glow, gold wordmark, serif name, thin hairlines. --}}
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <defs>
        <linearGradient id="prem-bg" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="#101324"/>
            <stop offset="100%" stop-color="#05060A"/>
        </linearGradient>
        <radialGradient id="prem-glow" cx="0.92" cy="0.05" r="0.7">
            <stop offset="0%" stop-color="#D4AF37" stop-opacity="0.36"/>
            <stop offset="100%" stop-color="#D4AF37" stop-opacity="0"/>
        </radialGradient>
        <clipPath id="prem-clip">
            <rect x="6" y="10" width="148" height="80" rx="8"/>
        </clipPath>
    </defs>
    <g clip-path="url(#prem-clip)">
        <rect x="6" y="10" width="148" height="80" fill="url(#prem-bg)"/>
        <rect x="6" y="10" width="148" height="80" fill="url(#prem-glow)"/>
        {{-- Wordmark MEMBER tracked --}}
        <text x="14" y="22" font-size="5.6" font-weight="700" fill="#D4AF37" letter-spacing="1.8">M E M B E R</text>
        {{-- Status pill outline --}}
        <rect x="118" y="17" width="30" height="9" rx="4.5" fill="none" stroke="#D4AF37" stroke-opacity="0.5"/>
        <text x="123" y="23.5" font-size="5.4" font-weight="800" fill="#D4AF37" letter-spacing="1">ACTIVE</text>
        {{-- Serif name --}}
        <text x="14" y="40" font-family="serif" font-size="13" font-weight="300" fill="#EDE9D8">Ramesh</text>
        {{-- Big thin number --}}
        <text x="14" y="68" font-size="26" font-weight="200" fill="white" letter-spacing="-1">127</text>
        <text x="42" y="64" font-size="6" font-weight="800" fill="#D4AF37" letter-spacing="1.4">DAYS</text>
        {{-- Hairline rule --}}
        <rect x="14" y="74" width="132" height="0.7" fill="#D4AF37" fill-opacity="0.18"/>
        {{-- Meta row --}}
        <text x="14" y="83" font-size="4.6" fill="#94A3B8" letter-spacing="1">MEMBER ID</text>
        <text x="14" y="89" font-family="monospace" font-size="5.4" font-weight="700" fill="#EDE9D8">OMS-2025-011</text>
        <text x="88" y="83" font-size="4.6" fill="#94A3B8" letter-spacing="1">VALID THRU</text>
        <text x="88" y="89" font-size="5.4" font-weight="700" fill="#EDE9D8">Jan 11, 2027</text>
    </g>
</svg>

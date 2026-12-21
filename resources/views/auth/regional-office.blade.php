<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 460" class="regional-office" aria-hidden="true">
    <defs>
        <linearGradient id="sky" x2="0" y2="1">
            <stop stop-color="#71cbff" stop-opacity="0"/>
            <stop offset=".72" stop-color="#8cd7ff"/>
            <stop offset="1" stop-color="#ffe8b7"/>
        </linearGradient>
        <linearGradient id="brick" x2=".35" y2="1">
            <stop stop-color="#a74f40"/><stop offset=".42" stop-color="#ed9d68"/><stop offset="1" stop-color="#a64d40"/>
        </linearGradient>
        <linearGradient id="glass" x2=".65" y2="1">
            <stop stop-color="#091937"/><stop offset=".57" stop-color="#234472"/><stop offset="1" stop-color="#5684aa"/>
        </linearGradient>
        <linearGradient id="shade" x2=".82" y2=".42">
            <stop stop-color="#071936" stop-opacity=".89"/><stop offset="1" stop-color="#162a4e" stop-opacity="0"/>
        </linearGradient>
        <pattern id="masonry" width="42" height="19" patternTransform="matrix(1 .29 0 1 0 0)" patternUnits="userSpaceOnUse">
            <path d="M0 0H42M0 9.5H42M11 0v9.5M32 9.5V19" fill="none" stroke="#ffdbac" stroke-opacity=".42" stroke-width=".9"/>
            <path d="M12 1h20v8H12z" fill="#722824" opacity=".11"/>
        </pattern>
        <pattern id="ribs" width="11" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(9)">
            <path d="M0 0v10" stroke="#671c2b" stroke-width="4"/><path d="M3 0v10" stroke="#ff8d66" stroke-width="1.5"/>
        </pattern>
        <path id="walls" d="M114 108 373 199 405 460H63ZM539 254 602 275 644 460H570Z"/>
        <path id="roof" d="M-20 229 98 31 664 237 675 276 96 86 -20 282Z"/>
        <g id="leaf">
            <path fill="#185184" d="M0 0Q-37-55-90-30q34-3 51 13l-6-10 17 15-3-9L0 0Z"/>
        </g>
        <g id="palm">
            <path d="M-14 250Q13 119 0 0q21 106 4 250" fill="#103664"/>
            <use href="#leaf"/><use href="#leaf" transform="rotate(-33)"/><use href="#leaf" transform="rotate(-67)"/>
            <use href="#leaf" transform="rotate(38)"/><use href="#leaf" transform="scale(-1 1)"/>
            <use href="#leaf" transform="scale(-1 1) rotate(-42)"/><use href="#leaf" transform="scale(-1 1) rotate(26)"/>
        </g>
    </defs>
    <path fill="url(#sky)" d="M0 0h800v460H0z"/>
    <circle cx="597" cy="213" r="179" fill="#fff" opacity=".09"/>
    <circle cx="597" cy="213" r="142" fill="#fff" opacity=".16"/>
    <circle cx="597" cy="213" r="111" fill="#ffda77"/>
    <path fill="#fff" opacity=".58" d="M284 123h241l-56-10q-22-44-63-14-32-9-56 15zm351 68h165v-39q-44-4-68 22-31-6-48 9z"/>
    <path stroke="#164589" stroke-width="3" stroke-linecap="round" fill="none" d="M445 66q14-4 23 8 7-12 21-9m-71 21q9-2 15 6 5-7 14-6m238 16q10-2 16 7 6-9 17-7"/>
    <path fill="#5f96cd" d="m472 404 186-91 30 13 112-62v196H472Z"/>
    <use href="#palm" transform="translate(697 358) scale(.67)"/>
    <use href="#palm" transform="translate(776 292) scale(1.04)"/>
    <path fill="#fff1d6" d="M-20 266 98 77 600 248 644 460H-20Z"/>
    <path fill="#b3b5be" d="M-20 266 98 77 49 460H-20Z"/>
    <use href="#walls" fill="url(#brick)"/>
    <use href="#walls" fill="url(#masonry)"/>
    <path fill="url(#glass)" stroke="#472e38" stroke-width="6" d="m223 268 68 17 2 107-74-12zm-4 142 74 12 1 46h-77zm161-189 85 26 6 37-87-25zm112 49 52 15 6 35-53-14zm-96 81 82 19 14 90h-85zm113 43 38 7 8 48-39-6z"/>
    <path fill="none" stroke="#a4b4bf" stroke-width="4" d="m402 226 4 42m16-33 4 39m16-33 5 40m63-6 6 38m10-33 6 38M220 376l72 12m-73 25 74 11m123-68 10 104m21-98 12 98m-59-61 85 17"/>
    <path fill="#70483f" d="M88 92 633 268 613 316 108 144Z" opacity=".5"/>
    <path fill="#dac9b8" d="M85 73 674 272 604 289 118 124-10 299Z"/>
    <path fill="#52212a" d="M96 82 675 270 657 280 95 95-10 280Z"/>
    <use href="#roof" fill="#c93532"/><use href="#roof" fill="url(#ribs)"/>
    <path stroke="#ff9875" stroke-width="3" fill="none" d="M-10 210 98 31 664 237"/>
    <g transform="matrix(1 .29 -.03 1 257 215)">
        <circle cy="5" r="40" fill="#442b38" opacity=".65"/>
        <circle r="39" fill="#fff"/>
        <image href="{{ asset('ched-seal.png') }}" x="-38" y="-38" width="76" height="76"/>
    </g>
    <path fill="url(#shade)" d="M0 275 90 162 58 412 219 460H0Z"/>
    <path fill="#9db1c4" d="m390 422 158 24 39-13-144-23z"/>
    <path fill="#344967" d="m390 422 158 24 39-13v27H390z"/>
    <path fill="#0b315e" d="M800 375q-35-6-48 27-41-25-66 17-40-12-57 41h171Z"/>
</svg>

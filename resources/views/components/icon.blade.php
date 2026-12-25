@props(['name'])
<svg {{ $attributes->merge(['class' => 'size-5 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('home') <path d="M4 11.5 12 4l8 7.5"/><path d="M6 10v10h12V10"/> @break
        @case('calendar') <rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/> @break
        @case('list') <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/> @break
        @case('users') <circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3 6"/> @break
        @case('user') <circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/> @break
        @case('user-check') <circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0m1-9 2 2 4-4"/> @break
        @case('inbox') <path d="M4 13h4l2 3h4l2-3h4M6 5h12l2 8v6H4v-6z"/> @break
        @case('chip') <rect x="7" y="7" width="10" height="10" rx="1.5"/><path d="M10 3v4M14 3v4M10 17v4M14 17v4M3 10h4M3 14h4M17 10h4M17 14h4"/> @break
        @case('sliders') <path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/> @break
        @case('history') <circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/> @break
        @case('bell') <path d="M6 16v-5a6 6 0 0 1 12 0v5l1.5 2h-15zM10 21h4"/> @break
        @case('search') <circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('refresh') <path d="M19 7a8 8 0 1 0 1 7M19.5 3v4.5H15"/> @break
        @case('chevron-left') <path d="m15 5-7 7 7 7"/> @break
        @case('chevron-right') <path d="m9 5 7 7-7 7"/> @break
        @case('chevron-down') <path d="m5 9 7 7 7-7"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('x') <path d="M6 6l12 12M18 6 6 18"/> @break
        @case('alert') <path d="M12 4 2.5 20h19zM12 10v4M12 17.5h.01"/> @break
        @case('check') <circle cx="12" cy="12" r="8.5"/><path d="m8.5 12 2.5 2.5 4.5-5"/> @break
        @case('wrench') <path d="M14.5 6.5a4 4 0 0 0 5 5L11 20a2.1 2.1 0 0 1-3-3l8.5-8.5a4 4 0 0 0-2-2z"/> @break
        @case('wifi') <path d="M3 9a14 14 0 0 1 18 0M6 12.5a9 9 0 0 1 12 0M9 16a4.5 4.5 0 0 1 6 0M12 19.5h.01"/> @break
        @case('wifi-off') <path d="M3 9a14 14 0 0 1 18 0M6 12.5a9 9 0 0 1 12 0M9 16a4.5 4.5 0 0 1 6 0M12 19.5h.01M4 3l16 18"/> @break
        @case('door') <path d="M6 21V4h10v17M4 21h16M13 12h.01"/> @break
        @case('lock') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/> @break
        @case('unlock') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 7-2.6M12 14v3"/> @break
        @case('key') <circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l2 2M14 9l2 2"/> @break
        @case('info') <circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8h.01"/> @break
        @case('ban') <circle cx="12" cy="12" r="8.5"/><path d="m6 6 12 12"/> @break
        @case('logout') <path d="M9 4H5v16h4M16 8l4 4-4 4M20 12H9"/> @break
        @case('arrow-right') <path d="M4 12h16M14 6l6 6-6 6"/> @break
    @endswitch
</svg>

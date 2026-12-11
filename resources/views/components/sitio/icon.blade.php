{{-- Iconografía lineal consistente (trazo 1.5, 24x24). --}}
@props(['name'])
<svg {{ $attributes->merge(['class' => 'sx-i']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('arrow')<path d="M5 12h14M13 6l6 6-6 6"/>@break
        @case('arrow-down')<path d="M12 5v14M6 13l6 6 6-6"/>@break
        @case('pin')<path d="M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/>@break
        @case('phone')<path d="M5 4h3.5l1.7 4.3-2.2 1.4a11 11 0 0 0 5.3 5.3l1.4-2.2L19 14.5V18a2 2 0 0 1-2 2A13 13 0 0 1 4 7a2 2 0 0 1 1-3Z"/>@break
        @case('clock')<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>@break
        @case('whatsapp')<path d="M4 20l1.2-4.1A8 8 0 1 1 8.2 19L4 20Z"/><path d="M9 8.8c.3 2.6 2.6 5 5.3 5.6l1.2-1.3-2-1-.9.7a4 4 0 0 1-1.8-1.8l.7-.9-1-2L9 8.8Z"/>@break
        @case('instagram')<rect x="4" y="4" width="16" height="16" rx="4.5"/><circle cx="12" cy="12" r="3.6"/><circle cx="16.8" cy="7.2" r=".6" fill="currentColor"/>@break
        @case('tiktok')<path d="M14 4v10.2a3.7 3.7 0 1 1-3.7-3.7"/><path d="M14 4c.3 2.3 1.8 3.8 4 4"/>@break
        @case('facebook')<path d="M14.5 21v-8h2.7l.5-3.2h-3.2V8c0-.9.4-1.6 1.7-1.6H18V3.6A19 19 0 0 0 15.6 3.5c-2.4 0-3.9 1.4-3.9 4V9.8H9v3.2h2.7v8"/>@break
        @case('wrench')<path d="M14.5 6.2a4 4 0 0 0 4.9 4.9l-9.6 9.6a2.3 2.3 0 0 1-3.3-3.3l9.6-9.6a4 4 0 0 0-1.6-1.6Z" transform="translate(-.5 0)"/><path d="M15 5.5l2.6-.6.6 2.6"/>@break
        @case('gauge')<path d="M4 16a8 8 0 1 1 16 0"/><path d="M12 16l4-5"/><circle cx="12" cy="16" r="1"/>@break
        @case('user')<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.7-3.6 3.4-5.5 7-5.5s6.3 1.9 7 5.5"/>@break
        @case('shield')<path d="M12 3l7 3v5.5c0 4.4-3 7.6-7 9.5-4-1.9-7-5.1-7-9.5V6l7-3Z"/><path d="M9 12l2.2 2.2L15.5 10"/>@break
        @case('calendar')<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>@break
        @case('close')<path d="M6 6l12 12M18 6L6 18"/>@break
        @case('check')<path d="M5 12.5l4.5 4.5L19 7.5"/>@break
        @case('external')<path d="M8 16L17 7M9 7h8v8"/>@break
        @case('car')<path d="M5 16V12l1.6-4.2A2 2 0 0 1 8.5 6.5h7a2 2 0 0 1 1.9 1.3L19 12v4"/><path d="M4 16h16v2.5a.5.5 0 0 1-.5.5H17a.5.5 0 0 1-.5-.5V17h-9v1.5a.5.5 0 0 1-.5.5H4.5a.5.5 0 0 1-.5-.5V16Z"/><circle cx="7.8" cy="13.2" r=".7" fill="currentColor"/><circle cx="16.2" cy="13.2" r=".7" fill="currentColor"/>@break
    @endswitch
</svg>

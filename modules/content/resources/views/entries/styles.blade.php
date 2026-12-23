@once
    <style>
        .entry-fields { margin: 24px 0; }
        .entry-field { padding: 12px 0; border-top: 1px solid color-mix(in srgb, currentColor 16%, transparent); }
        .entry-field dt { margin-bottom: 2px; font-size: .9em; opacity: .75; }
        .entry-field dd { margin: 0; overflow-wrap: anywhere; }
        .entry-field dd > :first-child { margin-top: 0; }
        .entry-field dd > :last-child { margin-bottom: 0; }
        @media (min-width: 640px) {
            .entry-field { display: grid; grid-template-columns: minmax(140px, 1fr) 3fr; gap: 4px 24px; }
            .entry-field-html { display: block; }
        }
    </style>
@endonce

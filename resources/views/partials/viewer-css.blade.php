<style>
    #wm-image { display: block; max-width: 100%; height: auto; }
    .wm-surface { display: block; width: fit-content; max-width: 100%; margin: 0 auto; position: relative; line-height: 0; padding: 0; border: 0; outline: 1px solid #ddd; outline-offset: -1px; }
    .wm-traffic-glow { position: absolute; pointer-events: none; overflow: visible; }
    .wm-traffic-pulse { opacity: .25; animation: wm-traffic-pulse 2.5s ease-in-out infinite; }
    @keyframes wm-traffic-pulse { 0%, 100% { opacity: .2; } 50% { opacity: 1; } }
    .wm-glow-paused .wm-traffic-pulse { animation: none; opacity: .65; }
    @media (prefers-reduced-motion: reduce) { .wm-traffic-pulse { animation: none; opacity: .65; } }
    .wm-hover-anchor { position: absolute; width: 1px; height: 1px; pointer-events: none; }
    .wm-popover { max-width: 520px; pointer-events: none; }
    .wm-popover .popover-content { line-height: 1.4; }
    .wm-popover img { display: block; max-width: 100%; margin: 4px 0; }
    .wm-popover .wm-notes { white-space: pre-wrap; margin-top: 4px; }
</style>

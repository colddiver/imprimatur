<?php
/**
 * Minimal inline style for the placeholder pages. Removed with them in phase 2.
 *
 * @var \App\View\AppView $this
 */
?>
<style>
    :root { --fg: #1d2125; --bg: #fbfbfa; --muted: #5c6670; }
    @media (prefers-color-scheme: dark) { :root { --fg: #e8eaec; --bg: #16191c; --muted: #9aa4ad; } }
    body { margin: 0; background: var(--bg); color: var(--fg);
        font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .placeholder { max-width: 40rem; margin: 15vh auto; padding: 0 1rem; }
    .placeholder p { color: var(--muted); }
</style>

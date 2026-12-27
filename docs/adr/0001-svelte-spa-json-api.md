# Svelte SPA over a JSON API

The app began as server-rendered Twig + HTMX, but month navigation and filtering need client-side state, and each change cost a server round trip. The frontend is now a Svelte 5 SPA and the ReactPHP backend serves JSON only, at the cost of a second build pipeline. Livewire and Inertia were rejected because they assume Laravel and FPM, which do not fit the ReactPHP server. React and Vue were rejected as more verbose than Svelte 5.

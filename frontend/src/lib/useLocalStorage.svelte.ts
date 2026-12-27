/**
 * Reactive localStorage binding — Svelte 5 runes edition.
 *
 * Mirrors VueUse's useLocalStorage: a single `{ value }` object whose
 * `.value` property is backed by `$state` (so it's reactive in `.svelte`
 * components) and automatically persisted to localStorage on every change.
 *
 * ```svelte
 * <script lang="ts">
 *   let theme = useLocalStorage('arrcal:theme', 'dracula');
 *   // theme.value is reactive — use it directly in templates
 * </script>
 *
 * <div data-theme={theme.value}>…</div>
 * ```
 */
export function useLocalStorage<T>(
  key: string,
  defaultValue: T,
  normalize?: (raw: unknown, fallback: T) => T,
): { value: T } {
  function read(): T {
    try {
      if (typeof localStorage === 'undefined') return defaultValue;
      const raw = localStorage.getItem(key);
      if (raw === null) return defaultValue;
      const parsed: unknown = JSON.parse(raw);
      return normalize ? normalize(parsed, defaultValue) : (parsed as T);
    } catch {
      return defaultValue;
    }
  }

  let stored = $state<T>(read());

  $effect(() => {
    try {
      localStorage.setItem(key, JSON.stringify(stored));
    } catch {
      // Storage can be unavailable or full; the in-memory value still works.
    }
  });

  return {
    get value(): T {
      return stored;
    },
    set value(v: T) {
      stored = v;
    },
  };
}

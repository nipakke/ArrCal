/** Only assigning `.value` persists; changing a nested property does not. */
export function useLocalStorage<T>(
  key: string,
  defaultValue: T,
  normalize?: (raw: unknown) => T,
): { value: T } {
  function read(): T {
    try {
      if (typeof localStorage === 'undefined') return defaultValue;
      const raw = localStorage.getItem(key);
      if (raw === null) return defaultValue;
      const parsed: unknown = JSON.parse(raw);
      return normalize ? normalize(parsed) : (parsed as T);
    } catch {
      return defaultValue;
    }
  }

  let stored = $state<T>(read());

  return {
    get value(): T {
      return stored;
    },
    set value(v: T) {
      stored = v;
      try {
        localStorage.setItem(key, JSON.stringify(v));
      } catch {
        // Storage can be unavailable or full; the in-memory value still works.
      }
    },
  };
}

import { formatLocalDate, msUntilLocalMidnight } from './calendar.js';

export function useToday(): { readonly value: string } {
  let today = $state(formatLocalDate(new Date()));

  $effect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;

    function schedule() {
      clearTimeout(timer);
      timer = setTimeout(tick, msUntilLocalMidnight(new Date()));
    }

    function tick() {
      today = formatLocalDate(new Date());
      schedule();
    }

    function handleVisibilityChange() {
      if (document.visibilityState === 'visible') {
        today = formatLocalDate(new Date());
        schedule();
      }
    }

    schedule();
    document.addEventListener('visibilitychange', handleVisibilityChange);

    return () => {
      clearTimeout(timer);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    };
  });

  return {
    get value(): string {
      return today;
    },
  };
}
